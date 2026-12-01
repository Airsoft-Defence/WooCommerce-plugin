<?php

declare(strict_types=1);

use AirsoftDefence\WooCommerce\Admin;
use AirsoftDefence\WooCommerce\Connection;
use AirsoftDefence\WooCommerce\Orders;

define('ADWC_BROWSER_FIXTURE', true);
define('AirsoftDefence\\WooCommerce\\VERSION', 'fixture');
define('AirsoftDefence\\WooCommerce\\PLUGIN_FILE', __FILE__);
define('WC_VERSION', '8.9');
require __DIR__ . '/smoke.php';
require dirname(__DIR__) . '/airsoft-defence-for-woocommerce/src/Admin.php';

$manager = true;
$userId = 10;
$blockedOrder = null;
$hpos = false;
$placeholder = false;
$canEditOthers = true;
$nonceValid = true;
$capturedHooks = $assetCalls = [];
$checkoutPage = true;
$payPage = false;
$screen = 'shop_order';

function add_action(string $hook, callable $callback): void { $GLOBALS['capturedHooks'][$hook] = $callback; }
function add_filter(string $hook, callable $callback, int $priority = 10, int $acceptedArgs = 1): void
{
    $GLOBALS['capturedHooks'][$hook] = $callback;
}
function remove_filter(string $hook, callable $callback): void {}
function add_submenu_page(string $parent, string $page, string $label, string $capability, string $slug, callable $handler): void
{
    expect($parent === 'woocommerce' && $capability === 'manage_woocommerce' && $slug === 'adwc-settings', 'Incorrect settings menu placement.');
}
function current_user_can(string $capability, int $orderId = 0): bool
{
    if (!$GLOBALS['manager']) {
        return false;
    }
    return match ($capability) {
        'manage_woocommerce', 'edit_shop_orders' => true,
        'edit_shop_order' => !$GLOBALS['placeholder'] && $orderId > 0 && $orderId !== $GLOBALS['blockedOrder'],
        'edit_others_shop_orders' => $GLOBALS['canEditOthers'],
        default => false,
    };
}
function get_post_type(int $orderId): string { return $GLOBALS['placeholder'] ? 'shop_order_placehold' : 'shop_order'; }
final class FixtureOrderUtil
{
    public static function custom_orders_table_usage_is_enabled(): bool { return $GLOBALS['hpos']; }
}
class_alias(FixtureOrderUtil::class, 'Automattic\WooCommerce\Utilities\OrderUtil');
function get_current_user_id(): int { return $GLOBALS['userId']; }
function wp_get_session_token(): string { return 'initiating-wordpress-session'; }
function nocache_headers(): void {}
function wp_die(string $message, string $title = '', array $options = []): never { finishRequest('error', $options['response'], $message); }
function wp_safe_redirect(string $url, int $code): void { deliverRedirect($url, $code); }
function wp_redirect(string $url, int $code): void { deliverRedirect($url, $code); }
function deliverRedirect(string $url, int $code): void
{
    $prefix = $GLOBALS['expected_exit_redirect'] ?? null;
    if ($prefix === null) finishRequest('redirect', $code, $url);
    expect($code === 303 && str_starts_with($url, $prefix), 'Unexpected redirect destination.');
}
function wp_send_json_error(array $data, int $status): never { finishRequest('json_error', $status, $data); }
function wp_send_json_success(array $data): never { finishRequest('json_success', 200, $data); }
function finishRequest(string $kind, int $code, mixed $body): never
{
    // Suspend before the simulated WordPress exit, without throwing through application catch blocks.
    Fiber::suspend([$kind, $code, $body]);
    throw new LogicException('A simulated WordPress response should never resume.');
}
function wp_nonce_field(string $action): void { echo esc_attr($action); }
function wp_create_nonce(string $action): string { return $action; }
function check_admin_referer(string $action): void
{
    if (!check_ajax_referer($action, '_wpnonce', false)) wp_die('Invalid nonce', '', ['response' => 403]);
}
function check_ajax_referer(string $action, string $key, bool $die): bool
{
    return $GLOBALS['nonceValid'] && ($_POST[$key] ?? '') === $action;
}
function esc_html(string $value): string { return htmlspecialchars($value, ENT_QUOTES, 'UTF-8'); }
function esc_attr(string $value): string { return esc_html($value); }
function esc_url(string $value): string { return esc_html($value); }
function wp_date(string $format, int $timestamp): string { return gmdate($format, $timestamp); }
function selected(mixed $a, mixed $b): void { echo $a === $b ? 'selected' : ''; }
function checked(bool $value): void { echo $value ? 'checked' : ''; }
function submit_button(string $label, string $type = '', string $name = '', bool $wrap = true): void
{
    echo '<button>' . esc_html($label) . '</button>';
}
function get_current_screen(): object { return (object) ['id' => $GLOBALS['screen']]; }
function wc_get_page_screen_id(string $page): string { return 'woocommerce_page_wc-orders'; }
function add_meta_box(string $id, string $title, callable $callback, string $screen, string $context, string $priority): void
{
    $GLOBALS['orderBoxes'][$screen] = [$id, $title, $callback, $context];
}
class WP_Post
{
    public function __construct(public readonly int $ID) {}
}
function plugins_url(string $path, string $file): string { return 'https://shop.example/' . $path; }
function wp_enqueue_style(string $handle, string $url, array $dependencies = [], string $version = ''): void { $GLOBALS['assetCalls'][] = $handle; }
function wp_enqueue_script(string $handle, string $url, array $dependencies = [], string $version = '', bool $footer = false): void
{
    $GLOBALS['assetCalls'][] = $handle;
}
function wp_add_inline_script(string $handle, string $text, string $position): void { $GLOBALS['scannerSettings'] = $text; }
function absint(mixed $input): int { return abs((int) $input); }
function is_checkout(): bool { return $GLOBALS['checkoutPage']; }
function is_order_received_page(): bool { return false; }
function is_checkout_pay_page(): bool { return $GLOBALS['payPage']; }
function __(string $text, string $domain): string { return $text; }
function woocommerce_register_additional_checkout_field(array $field): void { $GLOBALS['blockField'] = $field; }
function woocommerce_form_field(string $key, array $config, mixed $value): void { $GLOBALS['classicField'] = [$key, $config, $value]; }

class AdminOrder extends WC_Order
{
    public function __construct(private readonly int $id) {}
    public function get_id(): int { return $this->id; }
    public function get_type(): string { return 'shop_order'; }
    public function get_status(): string { return $this->status; }
    public function save_meta_data(): void
    {
        if (!empty($GLOBALS['delete_order_on_save'])) unset($GLOBALS['orders'][$this->id]);
    }
}

class WC_Checkout
{
    public function get_value(string $key): string { return $key === Orders::FIELD ? 'PRESET' : ''; }
}

function response(callable $action, string $kind, int $status): mixed
{
    $request = new Fiber($action);
    $result = $request->start();
    expect(is_array($result) && $result[0] === $kind && $result[1] === $status,
        'Unexpected WordPress response: ' . json_encode($result));
    return $result[2];
}

function page(callable $render): string
{
    ob_start();
    try {
        $render();
        return ob_get_contents();
    } finally {
        ob_end_clean();
    }
}

function submit(callable $handler, string $nonce, array $fields = []): string
{
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $_POST = ['_wpnonce' => $nonce] + $fields;
    return response($handler, 'redirect', 303);
}

$connection = new Connection();
$service = new Orders($connection);
$admin = new Admin($connection, $service);
$admin->register();
$service->register();
$admin->menu();
expect(isset($capturedHooks['admin_post_nopriv_adwc_oauth_callback'], $capturedHooks['wp_ajax_adwc_recheck']), 'Required admin routes are missing.');
$admin->enqueueStyles();
expect($assetCalls === ['adwc-brand', 'adwc-admin'], 'Order screen did not load its styles.');
$screen = 'profile';
$admin->enqueueStyles();
expect(count($assetCalls) === 2, 'Styles loaded on an unrelated screen.');

$manager = false;
response($admin->settingsPage(...), 'error', 403);
expect(page(static fn () => $admin->orderPanel(new AdminOrder(1))) === '', 'Unauthorised staff saw order details.');
$manager = true;
$_SERVER['REQUEST_METHOD'] = 'GET';
response($admin->saveSettings(...), 'error', 405);
$_SERVER['REQUEST_METHOD'] = 'POST';
$_POST = ['environment' => ['demo']];
response($admin->activate(...), 'error', 400);
$_POST = ['environment' => 'demo', '_wpnonce' => 'adwc_activate_production'];
response($admin->activate(...), 'error', 403);

$settings = page($admin->settingsPage(...));
expect(str_contains($settings, 'Production is active') && str_contains($settings, 'Not connected'), 'Missing default settings state.');
$connection->saveSettings(false);
$assetCalls = [];
$service->registerBlockField();
expect($blockField['id'] === Orders::BLOCK_FIELD && !$blockField['required'], 'Incorrect Checkout Block field.');
$service->renderClassicField(new WC_Checkout());
expect($classicField[0] === Orders::FIELD && $classicField[2] === 'PRESET', 'Incorrect classic checkout field.');
$service->enqueueCheckoutAssets();
expect(!in_array('adwc-scanner', array_slice($assetCalls, 0, 1), true)
    && str_contains($scannerSettings, '"qr":false') && !str_contains($scannerSettings, 'decoder'),
    'Disabled QR should load branding without scanner configuration.');
$payPage = true;
$assetCalls = [];
$service->enqueueCheckoutAssets();
expect($assetCalls === [], 'The order payment page should not load checkout assets.');
$payPage = false;

submit($admin->saveSettings(...), 'adwc_settings', ['qr' => '1']);
expect($connection->settings()['qr'], 'QR setting was not saved.');
$service->enqueueCheckoutAssets();
expect(str_contains($scannerSettings, '"qr":true') && str_contains($scannerSettings, 'zxing_reader.wasm'), 'QR enablement was not passed to checkout.');
expect(str_contains(page($admin->settingsPage(...)), 'Checkout settings saved.'), 'Missing saved settings feedback.');
expect(get_transient('adwc_notice_10') === false, 'The settings notice was not consumed.');

$oauth = submit($admin->connect(...), 'adwc_connect_demo', ['environment' => 'demo', 'setup_token' => 'fixture-setup']);
expect(str_starts_with($oauth, 'https://demo.airsoft-defence.co.uk/oauth/authorize?'), 'Manual consent must stay on Demo.');
parse_str(parse_url($oauth, PHP_URL_QUERY), $query);
$_SERVER['REQUEST_METHOD'] = 'GET';
$_GET = ['state' => $query['state'], 'code' => 'fixture-code'];
response($admin->callback(...), 'redirect', 303);
expect(str_contains(page($admin->settingsPage(...)), 'Select a store'), 'Multiple approved stores must require a selection.');
submit($admin->selectStore(...), 'adwc_store_demo', ['environment' => 'demo', 'store_id' => STORE]);
submit($admin->testConnection(...), 'adwc_test_connection_demo', ['environment' => 'demo']);
expect(str_contains(page($admin->settingsPage(...)), 'Demo connection verified.'), 'Valid connection test did not register success.');
$orders[80] = new AdminOrder(80);
$_POST = [Orders::FIELD => '00AB12CD34EF5'];
$service->saveClassicField($orders[80]);
submit($admin->activate(...), 'adwc_activate_demo', ['environment' => 'demo']);
expect($connection->settings()['environment'] === 'demo', 'The authorised activation did not change checkout routing.');

// Reproduce a Production order shown after the retailer connects and switches to Demo.
$_SERVER['REQUEST_METHOD'] = 'POST';
$_POST = ['order_id' => '80', 'nonce' => 'adwc_recheck_80', 'member_id' => '00AB12CD34EF5'];
$disconnected = response($admin->ajaxRecheck(...), 'json_success', 200);
expect($disconnected['check_failed'] && $disconnected['environment'] === 'production'
    && str_contains($disconnected['html'], 'Production is disconnected')
    && str_contains($disconnected['html'], 'New orders now use Demo.')
    && str_contains($disconnected['html'], '#adwc-connection-production'),
    'A successful Demo connection must not mask a disconnected Production order.');
expect(str_contains($disconnected['html'], 'No automatic checkout check is recorded yet.'), 'The panel must explain an absent automatic check without implying payment is required.');

$orderPanelHook = $capturedHooks['add_meta_boxes'];
$orderPanelHook('shop_order', new WP_Post(80));
$orderPanelHook('woocommerce_page_wc-orders', $orders[80]);
$orderPanelHook('post', new WP_Post(80));
expect(!isset($capturedHooks['woocommerce_admin_order_data_after_order_details']) && count($orderBoxes) === 2,
    'The order panel must be registered outside the order-details columns.');
foreach ($orderBoxes as [$boxId, $title, $callback, $context]) {
    expect($boxId === 'adwc-order-verification' && $title === 'Airsoft Defence' && $context === 'normal',
        'Both storage modes must use a standalone Airsoft Defence box.');
}
expect(str_contains(page(static fn () => $orderBoxes['shop_order'][2](new WP_Post(80))), 'Production')
    && str_contains(page(static fn () => $orderBoxes['woocommerce_page_wc-orders'][2]($orders[80])), 'Production'),
    'Both order editors must render the stored environment.');

$orders[81] = new AdminOrder(81);
$orders[81]->paid = true;
$_POST = [];
$service->saveClassicField($orders[81]);
$service->initialCheck(81);
$_SERVER['REQUEST_METHOD'] = 'POST';
$beforeRejected = count($fixture_calls);
foreach ([
    [[], 403],
    [['nonce' => 'bad'], 403],
    [['nonce' => 'adwc_recheck_80'], 403],
    [['nonce' => ['adwc_recheck_81']], 403],
    [['order_id' => '-81', 'nonce' => 'adwc_recheck_81'], 400],
    [['order_id' => ['81'], 'nonce' => 'adwc_recheck_81'], 400],
    [['order_id' => '81-other', 'nonce' => 'adwc_recheck_81'], 400],
    [['order_id' => '99999', 'nonce' => 'adwc_recheck_99999'], 404],
] as [$fields, $expectedStatus]) {
    $_POST = $fields + ['order_id' => '81'];
    response($admin->ajaxRecheck(...), 'json_error', $expectedStatus);
}
$_POST = ['order_id' => '81', 'nonce' => 'adwc_recheck_81'];
$blockedOrder = 81;
response($admin->ajaxRecheck(...), 'json_error', 403);
expect(page(static fn () => $admin->orderPanel($orders[81])) === '', 'An order-specific capability denial disclosed defence details.');
$blockedOrder = null;
expect(count($fixture_calls) === $beforeRejected && !$orders[81]->meta_exists(Orders::RECHECK),
    'Rejected requests contacted Airsoft Defence or wrote an order result.');
$_POST = ['order_id' => '81', 'nonce' => 'adwc_recheck_81', 'member_id' => ['invalid']];
response($admin->ajaxRecheck(...), 'json_error', 409);
$fixture_result = 'valid';
$_POST = ['order_id' => '81', 'nonce' => 'adwc_recheck_81', 'member_id' => 'MEMBER123'];
$check = response($admin->ajaxRecheck(...), 'json_success', 200);
expect(!$check['check_failed'] && $check['reference'] === 'MEMBER123' && $check['environment'] === 'demo'
    && str_contains($check['html'], 'Defence valid') && str_contains($check['html'], 'No member ID was provided at checkout.'),
    'The staff result must distinguish a missing checkout ID.');
$_POST['member_id'] = 'UNKNOWN';
$hpos = $placeholder = true;
$canEditOthers = false;
response($admin->ajaxRecheck(...), 'json_error', 403);
$canEditOthers = true;
response($admin->ajaxRecheck(...), 'json_success', 200);
$hpos = $placeholder = false;
$html = page(static fn () => $admin->orderPanel($orders[81]));
expect(str_contains($html, 'Earlier rechecks') && str_contains($html, 'Member not verified'), 'Earlier results were missing in the order panel.');
expect(str_contains(page(static fn () => $admin->orderPanel(new AdminOrder(82))), 'Choose an environment'), 'An older order must request its environment.');

// An existing QR order can use its saved lookup result without rewriting the checkout input.
$qrOrder = new AdminOrder(83);
$_POST = [Orders::FIELD => PLAYER];
$service->saveClassicField($qrOrder);
$qrOrder->add_meta_data(Orders::INITIAL, ['member' => '00ab12cd34ef5', 'status' => 'valid', 'environment' => 'demo'], true);
$formatFields = $capturedHooks['woocommerce_admin_shipping_fields'];
$nativeFields = [
    Orders::BLOCK_FIELD => ['value' => strtoupper(PLAYER)],
    'another-plugin/field' => ['value' => PLAYER],
];
$displayFields = $formatFields($nativeFields, $qrOrder);
expect($displayFields[Orders::BLOCK_FIELD]['value'] === '00ab12cd34ef5'
    && $displayFields['another-plugin/field']['value'] === PLAYER,
    'WooCommerce should display the resolved ID for this plugin’s exact checkout card only.');
$html = page(static fn () => $admin->orderPanel($qrOrder));
expect(str_contains($html, 'Checkout member ID: <strong>00ab12cd34ef5</strong>')
    && str_contains($html, 'value="00ab12cd34ef5"') && !str_contains($html, PLAYER),
    'The checkout label and recheck field must use the readable ID.');
expect($qrOrder->get_meta(Orders::REFERENCE) === PLAYER, 'The submitted QR must remain available for the audit.');
$nativeFields[Orders::BLOCK_FIELD]['value'] = 'manual-edit';
expect($formatFields($nativeFields, $qrOrder) === $nativeFields, 'A different native checkout value must stay intact.');
$unresolved = new AdminOrder(84);
$service->saveClassicField($unresolved);
expect(Orders::currentReference($unresolved) === PLAYER, 'An unresolved card must remain available for retry.');

$approval = submit($admin->startHosted(...), 'adwc_start_hosted_production', ['environment' => 'production']);
expect(str_starts_with($approval, 'https://airsoft-defence.co.uk/'), 'Hosted Production redirected to the wrong environment.');
$_POST = ['attempt_id' => 'unknown', 'approval_proof' => PROOF];
response($admin->callback(...), 'error', 400);
$_POST = ['attempt_id' => PRODUCTION_ATTEMPT, 'approval_proof' => PROOF];
response($admin->callback(...), 'redirect', 303);
expect(str_contains(page($admin->settingsPage(...)), 'Finish connection'), 'Hosted callback did not offer completion.');
submit($admin->finishHosted(...), 'adwc_finish_hosted_production', ['environment' => 'production']);
expect($connection->summary('production')['store']['id'] === LIVE_STORE, 'The hosted approval did not select its own store.');
submit($admin->disconnect(...), 'adwc_disconnect_production', ['environment' => 'production', 'reset_installation' => '1']);
expect(!$connection->summary('production')['connected'] && $connection->summary('demo')['connected'], 'Disconnect crossed environment boundaries.');

$options['adwc_connection_production'] = 'corrupt-value';
expect(str_contains(page($admin->settingsPage(...)), 'Credentials unavailable'), 'Corrupted credentials did not show the recovery message.');

echo "WooCommerce admin and checkout fixture checks passed.\n";

$transients['adwc_hosted_attempt_demo'] = 'corrupt';
expect(str_contains(page($admin->settingsPage(...)), 'A saved approval cannot be read'), 'A damaged pending approval should be recoverable.');
unset($transients['adwc_hosted_attempt_demo']);

$calls = count($fixture_calls);
$manager = false;
$_POST = ['order_id' => '81', 'nonce' => 'adwc_recheck_81', 'member_id' => 'MEMBER123'];
response($admin->ajaxRecheck(...), 'json_error', 403);
expect(count($fixture_calls) === $calls, 'An unauthorised recheck contacted the API.');
$userId = 0;
$fixture_result = 'valid';
foreach (['classic' => 85, 'block' => 86] as $checkout => $id) {
    $order = $orders[$id] = new AdminOrder($id);
    $order->status = 'on-hold';
    if ($checkout === 'classic') {
        $_POST = [Orders::FIELD => 'MEMBER123'];
        $capturedHooks['woocommerce_checkout_create_order']($order);
        $capturedHooks['woocommerce_checkout_order_processed']($id);
    } else {
        $_POST = [];
        $order->update_meta_data('_wc_other/' . Orders::BLOCK_FIELD, 'MEMBER123');
        $capturedHooks['woocommerce_store_api_checkout_order_processed']($order);
    }
    expect($order->get_meta(Orders::INITIAL)['status'] === 'valid' && !$order->paid && $order->status === 'on-hold',
        'Guest ' . $checkout . ' checkout did not record verification while preserving offline payment.');
}
$userId = 10;
$manager = true;
$_POST = ['order_id' => '81', 'nonce' => 'adwc_recheck_81', 'member_id' => 'MEMBER123'];
$fixture_result = 'invalid';
$invalid = response($admin->ajaxRecheck(...), 'json_success', 200);
expect(str_contains($invalid['html'], 'Defence invalid'), 'An invalid defence did not render correctly.');
$api_fixture_overrides['/api/players/' . PLAYER . '/status'] = [429, '{}'];
$failed = response($admin->ajaxRecheck(...), 'json_success', 200);
expect(str_contains($failed['html'], 'Defence check failed'), 'An API failure must render separately from an invalid defence.');
unset($api_fixture_overrides['/api/players/' . PLAYER . '/status']);
$delete_order_on_save = true;
response($admin->ajaxRecheck(...), 'json_error', 409);
$delete_order_on_save = false;

unset($options['adwc_connection_production']);
submit($admin->activate(...), 'adwc_activate_production', ['environment' => 'production']);
expect(get_transient('adwc_notice_10')['error'], 'Activation failure must set an error notice.');

$reject_fixture_authorize_url = true;
$redirect = submit($admin->connect(...), 'adwc_connect_demo', ['environment' => 'demo']);
expect(str_contains($redirect, 'fixture.example.test/wp-admin/') && get_transient('adwc_notice_10')['error'],
    'An unsafe consent target must remain on the local settings page.');
$reject_fixture_authorize_url = false;

$scenario = $argv[1] ?? null;
if ($scenario !== null) {
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $environment = ['environment' => 'production'];
    switch ($scenario) {
        case 'manual-exit':
            $_POST = ['environment' => 'demo', '_wpnonce' => 'adwc_connect_demo'];
            $expected_exit_redirect = 'https://demo.airsoft-defence.co.uk/oauth/authorize?';
            $admin->connect();
        case 'hosted-exit':
            $_POST = $environment + ['_wpnonce' => 'adwc_start_hosted_production'];
            $expected_exit_redirect = 'https://airsoft-defence.co.uk/integrations/store/connect/';
            $admin->startHosted();
        case 'callback-exit':
            $connection->startHosted(10, wp_get_session_token(), 'production');
            $_POST = ['attempt_id' => PRODUCTION_ATTEMPT, 'approval_proof' => PROOF];
            $expected_exit_redirect = 'https://fixture.example.test/wp-admin/admin.php?page=adwc-settings';
            $admin->callback();
        case 'settings-exit':
            $_POST = ['_wpnonce' => 'adwc_settings'];
            $expected_exit_redirect = 'https://fixture.example.test/wp-admin/admin.php?page=adwc-settings';
            $admin->saveSettings();
    }
    throw new RuntimeException('Unknown fixture scenario: ' . $scenario);
}
