<?php

declare(strict_types=1);

foreach (require __DIR__ . '/suites.php' as $suite) {
    $script = $suite[0];
    $args = array_slice($suite, 1);
    $process = proc_open([PHP_BINARY, __DIR__ . '/' . $script, ...$args], [STDIN, STDOUT, STDERR], $pipes, __DIR__);
    if (!is_resource($process) || proc_close($process) !== 0) {
        fwrite(STDERR, 'WooCommerce PHP fixture failed: ' . implode(' ', [$script, ...$args]) . PHP_EOL);
        exit(1);
    }
}

echo "All WooCommerce PHP fixtures passed.\n";
