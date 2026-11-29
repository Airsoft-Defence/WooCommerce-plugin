$ErrorActionPreference = 'Stop'
$project = Split-Path -Parent $PSScriptRoot
$plugin = Join-Path $project 'airsoft-defence-for-woocommerce'

# Package the checked-in WordPress-adapted Connector and local scanner assets.
$archive = Join-Path $project 'airsoft-defence-for-woocommerce.zip'
Compress-Archive -LiteralPath $plugin -DestinationPath $archive -Force
Get-Item -LiteralPath $archive
