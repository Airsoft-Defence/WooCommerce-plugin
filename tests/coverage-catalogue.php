<?php

declare(strict_types=1);

// Load every first-party PHP file, even if a test never calls it.
define('ABSPATH', __DIR__);
function add_action(string $hook, callable $callback, int $priority = 10): void {}
function add_filter(string $hook, callable $callback, int $priority = 10, int $acceptedArgs = 1): void {}
function register_deactivation_hook(string $file, callable $callback): void {}

$plugin = dirname(__DIR__) . '/airsoft-defence-for-woocommerce';
require $plugin . '/airsoft-defence-for-woocommerce.php';
foreach (['Connection', 'Orders', 'Admin'] as $file) {
    require $plugin . '/src/' . $file . '.php';
}
