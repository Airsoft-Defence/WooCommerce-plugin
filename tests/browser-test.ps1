param([string] $Chrome = 'C:/Program Files/Google/Chrome/Application/chrome.exe')

$ErrorActionPreference = 'Stop'
$listener = [Net.Sockets.TcpListener]::new([Net.IPAddress]::Loopback, 0)
$listener.Start()
$port = $listener.LocalEndpoint.Port
$listener.Stop()
$run = Join-Path ([IO.Path]::GetTempPath()) ('browser-run-' + [guid]::NewGuid().ToString('n'))
[IO.Directory]::CreateDirectory($run) | Out-Null
$env:ADWC_BROWSER_FIXTURE_PORT = [string] $port
$env:ADWC_BROWSER_FIXTURE_STATE = Join-Path $run 'state.json'
$router = (Resolve-Path -LiteralPath (Join-Path $PSScriptRoot 'browser-fixture.php')).ProviderPath
$browserOutput = Join-Path $run 'dom.html'
$server = $null
try {
    $server = Start-Process -FilePath (Get-Command php).Source -ArgumentList @('-S', "127.0.0.1:$port", ('"' + $router + '"')) -WindowStyle Hidden -PassThru
    $ready = $false
    for ($attempt = 0; $attempt -lt 20; $attempt++) {
        $connection = [Net.Sockets.TcpClient]::new()
        try { $connection.Connect('127.0.0.1', $port); $ready = $true; break } catch { Start-Sleep -Milliseconds 100 } finally { $connection.Dispose() }
    }
    if (!$ready) { throw 'Browser fixture server did not start.' }
    $profileArg = '--user-data-dir="' + (Join-Path $run 'chrome-profile') + '"'
    $args = @('--headless=new','--no-first-run','--no-default-browser-check','--disable-background-networking','--no-proxy-server','--dump-dom','--virtual-time-budget=15000',$profileArg,"http://127.0.0.1:$port/")
    $browser = Start-Process -FilePath $Chrome -ArgumentList $args -WindowStyle Hidden -RedirectStandardOutput $browserOutput -RedirectStandardError (Join-Path $run 'browser-error.log') -PassThru
    if (!$browser.WaitForExit(30000)) { Stop-Process -InputObject $browser; throw 'Browser fixture timed out.' }
    $dom = Get-Content -LiteralPath $browserOutput -Raw
    if ($dom -notmatch 'id="adwc-test-passed"') {
        if ($dom -match '(?s)id="adwc-test-failed">([^<]*)') { throw $Matches[1] }
        if (Test-Path -LiteralPath $env:ADWC_BROWSER_FIXTURE_STATE) {
            $result = Get-Content -LiteralPath $env:ADWC_BROWSER_FIXTURE_STATE -Raw | ConvertFrom-Json
            $result.events | Write-Output
        }
        throw 'Browser did not reach the completed connection page.'
    }
    Write-Output 'Chrome passed the cross-site POST, SameSite cookie return, nonce confirmation and saved-store checks.'
} finally {
    if ($server -and !$server.HasExited) { Stop-Process -InputObject $server }
}
