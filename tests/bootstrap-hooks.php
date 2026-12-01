<?php

declare(strict_types=1);

namespace Automattic\WooCommerce\Utilities {
    final class FeaturesUtil
    {
        public static array $features = [];

        public static function declare_compatibility(string $feature, string $file, bool $compatible): void
        {
            self::$features[$feature] = [$file, $compatible];
        }
    }
}

namespace {
    use Automattic\WooCommerce\Utilities\FeaturesUtil;

    define('ABSPATH', __DIR__);
    $registered = [];
    $removedCron = [];
    $deactivate = null;
    $screen = 'dashboard';
    $canActivate = true;

    function add_action(string $hook, callable $callback, int $priority = 10): void { $GLOBALS['registered'][$hook][] = $callback; }
    function add_filter(string $hook, callable $callback, int $priority = 10, int $acceptedArgs = 1): void
    {
        $GLOBALS['registered'][$hook][] = $callback;
    }
    function register_deactivation_hook(string $file, callable $callback): void { $GLOBALS['deactivate'] = $callback; }
    function get_current_screen(): object { return (object) ['id' => $GLOBALS['screen']]; }
    function current_user_can(string $capability): bool { return $capability === 'activate_plugins' && $GLOBALS['canActivate']; }
    function wp_clear_scheduled_hook(string $hook): void { $GLOBALS['removedCron'][] = $hook; }
    function esc_html__(string $message, string $domain): string { return htmlspecialchars($message, ENT_QUOTES); }
    function requireHook(bool $ok, string $message): void {
        if (!$ok) throw new \RuntimeException($message);
    }

    require dirname(__DIR__) . '/airsoft-defence-for-woocommerce/airsoft-defence-for-woocommerce.php';
    $registered['before_woocommerce_init'][0]();
    requireHook(FeaturesUtil::$features['custom_order_tables'][1] ?? false, 'HPOS support was not declared.');
    requireHook(FeaturesUtil::$features['cart_checkout_blocks'][1] ?? false, 'Checkout Block support was not declared.');

    $registered['plugins_loaded'][0]();
    foreach (['dashboard' => true, 'edit-post' => true, 'plugins' => false] as $screen => $canActivate) {
        ob_start();
        $registered['admin_notices'][0]();
        requireHook(ob_get_clean() === '', 'A dependency notice reached an unrelated screen or user.');
    }
    $screen = 'plugins';
    $canActivate = true;
    ob_start();
    $registered['admin_notices'][0]();
    requireHook(str_contains(ob_get_clean(), 'WooCommerce 7.9'), 'A missing dependency needed a clear admin notice.');
    requireHook(!isset($registered['woocommerce_init']), 'The plugin started with WooCommerce unavailable.');

    if (true) {
        class WooCommerce {}
    }
    define('WC_VERSION', '8.9');
    $registered['plugins_loaded'][0]();
    foreach (['woocommerce_init', 'woocommerce_after_checkout_billing_form', 'woocommerce_store_api_checkout_order_processed',
        'woocommerce_checkout_order_processed', 'woocommerce_payment_complete', 'admin_menu', 'wp_ajax_adwc_recheck', 'adwc_check_release_feed'] as $hook) {
        requireHook(isset($registered[$hook]), 'Plugin did not register ' . $hook);
    }
    $deactivate();
    requireHook($removedCron === ['adwc_check_release_feed'], 'Deactivation must clear the release checker.');
    echo "WooCommerce bootstrap hooks passed.\n";
}
