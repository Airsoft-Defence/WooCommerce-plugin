<?php

declare(strict_types=1);

/** Run each WordPress fixture in its own process and merge first-party PHP lines. */
function runCoverage(string $suite, string ...$arguments): array
{
    $target = tempnam(sys_get_temp_dir(), 'adwc-cov-');
    if ($target === false) {
        throw new RuntimeException('Could not allocate a temporary coverage file.');
    }

    try {
        $environment = getenv();
        $environment['XDEBUG_MODE'] = 'coverage';
        $environment['ADWC_COVERAGE_FILE'] = $target;
        $process = proc_open([
            PHP_BINARY, '-d', 'xdebug.log=', '-d', 'auto_prepend_file=' . __DIR__ . '/coverage-prepend.php', __DIR__ . '/' . $suite, ...$arguments,
        ], [0 => STDIN, 1 => STDOUT, 2 => STDERR], $pipes, __DIR__, $environment);
        if (!is_resource($process) || proc_close($process) !== 0) {
            throw new RuntimeException('Coverage suite failed: ' . $suite);
        }

        $coverage = json_decode(file_get_contents($target), true, 512, JSON_THROW_ON_ERROR);
        if (!$coverage) {
            throw new RuntimeException('Xdebug recorded no PHP coverage for ' . $suite);
        }
        return $coverage;
    } finally {
        unlink($target);
    }
}

$catalogue = runCoverage('coverage-catalogue.php');
$hits = [];
foreach (require __DIR__ . '/suites.php' as $suite) {
    foreach (runCoverage(...$suite) as $file => $lines) {
        foreach ($lines as $line => $state) {
            if ($state === 1) {
                $hits[$file][$line] = true;
            }
        }
    }
}

$coveredTotal = 0;
$total = 0;
foreach ($catalogue as $file => $lines) {
    $relative = str_replace(chr(92), '/', $file);
    if (!str_contains($relative, '/airsoft-defence-for-woocommerce/')) {
        continue;
    }
    $executable = array_filter($lines, static fn (int $state): bool => $state !== -2);
    $missing = array_diff_key($executable, $hits[$file] ?? []);
    $covered = count($executable) - count($missing);
    $coveredTotal += $covered;
    $total += count($executable);
    printf("%-40s %4d / %4d\n", basename($file), $covered, count($executable));
    if (in_array('--details', $argv, true) && $missing) {
        echo '   Uncovered: ', implode(', ', array_keys($missing)), PHP_EOL;
    }
}
printf("WooCommerce PHP line coverage: %.2f%% (%d/%d executable lines)\n", $coveredTotal * 100 / $total, $coveredTotal, $total);
