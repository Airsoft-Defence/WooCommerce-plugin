<?php

declare(strict_types=1);

$coverageFile = getenv('ADWC_COVERAGE_FILE');
if ($coverageFile === false || !function_exists('xdebug_start_code_coverage')) {
    fwrite(STDERR, "WooCommerce PHP coverage requires Xdebug.\n");
    exit(1);
}

$plugin = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'airsoft-defence-for-woocommerce';
xdebug_set_filter(XDEBUG_FILTER_CODE_COVERAGE, XDEBUG_PATH_INCLUDE, [
    $plugin . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR,
    $plugin . DIRECTORY_SEPARATOR . 'airsoft-defence-for-woocommerce.php',
]);
xdebug_start_code_coverage(XDEBUG_CC_UNUSED | XDEBUG_CC_DEAD_CODE);
register_shutdown_function(static function () use ($coverageFile): void {
    file_put_contents($coverageFile, json_encode(xdebug_get_code_coverage(), JSON_THROW_ON_ERROR));
});
