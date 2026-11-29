<?php

declare(strict_types=1);

/**
 * Cross-site browser test for the real Admin handlers.
 * Simulates WordPress and Airsoft Defence persistence, not a staging deployment.
 */

define('ADWC_BROWSER_FIXTURE', true);
require __DIR__ . '/smoke.php';
require dirname(__DIR__) . '/airsoft-defence-for-woocommerce/src/Admin.php';

use AirsoftDefence\WooCommerce\Admin;
use AirsoftDefence\WooCommerce\Connection;
use AirsoftDefence\WooCommerce\Orders;

$statePath = getenv('ADWC_BROWSER_FIXTURE_STATE');
$port = getenv('ADWC_BROWSER_FIXTURE_PORT');
$scenario = trim(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH), '/');
$stored = is_file($statePath) ? json_decode(file_get_contents($statePath), true, flags: JSON_THROW_ON_ERROR) : [];
$options = $stored['options'] ?? [];
$transients = $stored['transients'] ?? [];
$hosted_starts = $stored['hosted_starts'] ?? [];
$events = $stored['events'] ?? [];
$actions = [];

register_shutdown_function(static function () use ($statePath): void {
    global $options, $transients, $hosted_starts, $events;
    file_put_contents($statePath, json_encode(compact('options', 'transients', 'hosted_starts', 'events'), JSON_THROW_ON_ERROR));
});

function add_action(string $hook, callable $handler): void { $GLOBALS['actions'][$hook] = $handler; }
function get_current_user_id(): int { return wp_get_session_token() === '' ? 0 : 10; }
function add_filter(string $hook, callable $callback, int $priority = 10, int $acceptedArgs = 1): void
{
    if ($hook === 'allowed_redirect_hosts') {
        $GLOBALS['fixture_redirect_filter'] = $callback;
    }
}

function remove_filter(string $hook, callable $callback): void
{
    if ($hook === 'allowed_redirect_hosts') {
        unset($GLOBALS['fixture_redirect_filter']);
    }
}
function wp_get_session_token(): string { return $_COOKIE['fixture_wp_session'] ?? ''; }
function current_user_can(string $capability): bool { return get_current_user_id() === 10; }
function nocache_headers(): void { header('Cache-Control: no-store'); }

function wp_die(string $message, string $title = '', array $options = []): never
{
    http_response_code($options['response'] ?? 500);
    exit(esc_html($message));
}

function wp_safe_redirect(string $url, int $status): void
{
    if ($GLOBALS['scenario'] === 'start') {
        $allow = $GLOBALS['fixture_redirect_filter'] ?? null;
        expect($status === 303 && $allow !== null
            && in_array(parse_url($url, PHP_URL_HOST), $allow(['fixture.example.test']), true)
            && parse_url($url, PHP_URL_HOST) === 'demo.airsoft-defence.co.uk',
            'The hosted redirect did not allow the expected Airsoft Defence host.');
        header('Location: http://localhost:' . $GLOBALS['port'] . '/consent', true, $status);
        return;
    }
    expect($status === 303 && $url === admin_url('admin.php') . '?page=adwc-settings', 'Unexpected local redirect.');
    expect(!str_contains($url, PROOF) && !str_contains($url, ATTEMPT), 'Callback contained sensitive material.');
    $next = $GLOBALS['scenario'] === 'callback' ? 'return' : 'done';
    header('Location: http://127.0.0.1:' . $GLOBALS['port'] . '/' . $next, true, $status);
}

function wp_nonce_field(string $action): void
{
    echo '<input type="hidden" name="_wpnonce" value="' . esc_attr('fixture-' . $action) . '">';
}

function check_admin_referer(string $action): void
{
    if (!current_user_can('manage_woocommerce') || ($_POST['_wpnonce'] ?? '') !== 'fixture-' . $action) {
        wp_die('Invalid nonce', '', ['response' => 403]);
    }
}

function selected(mixed $a, mixed $b): void { echo $a === $b ? 'selected' : ''; }
function checked(bool $value): void { echo $value ? 'checked' : ''; }
function esc_attr(string $value): string { return htmlspecialchars($value, ENT_QUOTES, 'UTF-8'); }
function esc_html(string $value): string { return esc_attr($value); }
function esc_url(string $value): string { return esc_attr($value); }
function submit_button(string $label, string $class = ''): void { echo '<button>' . esc_html($label) . '</button>'; }

/** Return an HTML form submitted by the real browser. */
function redirectForm(string $destination, array $fields): void
{
    echo '<form method="post" action="' . esc_attr($destination) . '">';
    foreach ($fields as $name => $value) {
        echo '<input type="hidden" name="' . esc_attr($name) . '" value="' . esc_attr($value) . '">';
    }
    echo '<button>Continue</button></form><script>document.forms[0].requestSubmit();</script>';
}

$connection = new Connection();
$admin = new Admin($connection, new Orders($connection));
$admin->register();
$wordpress = 'http://127.0.0.1:' . $port;

try {
    switch ($scenario) {
        case '':
            $connection->saveSettings(false);
            setcookie('fixture_wp_session', 'initiating-admin', [
                'path' => '/', 'httponly' => true, 'samesite' => 'Lax',
            ]);
            redirectForm($wordpress . '/start', ['_wpnonce' => 'fixture-adwc_start_hosted_demo', 'environment' => 'demo']);
            break;
        case 'start':
            $events[] = 'authenticated start';
            $actions['admin_post_adwc_start_hosted']();
            break;
        case 'consent':
            expect($_SERVER['HTTP_HOST'] === 'localhost:' . $port, 'The browser did not visit the second origin.');
            $events[] = 'cross-site consent';
            redirectForm($wordpress . '/callback?action=adwc_oauth_callback', ['attempt_id' => ATTEMPT, 'approval_proof' => PROOF]);
            break;
        case 'callback':
            expect(wp_get_session_token() === '', 'A SameSite=Lax cookie was sent on the cross-site POST.');
            $events[] = 'callback without cookies';
            $actions['admin_post_nopriv_adwc_oauth_callback']();
            break;
        case 'return':
            expect(wp_get_session_token() === 'initiating-admin', 'The initiating WordPress session was not restored.');
            ob_start();
            $admin->settingsPage();
            $html = ob_get_clean();
            expect(!str_contains($html, PROOF) && !str_contains($html, ATTEMPT), 'Admin page exposed the proof or attempt ID.');
            expect(str_contains($html, 'Finish connection'), 'The initiating session did not display the finish form.');
            $events[] = 'authenticated return';
            echo $html;
            echo '<script>const form = document.querySelector('
                . json_encode('input[value="adwc_finish_hosted"]', JSON_THROW_ON_ERROR)
                . ').form; form.action = "/finish"; form.requestSubmit();</script>';
            break;
        case 'finish':
            $events[] = 'nonce-protected finish';
            $actions['admin_post_adwc_finish_hosted']();
            break;
        case 'done':
            expect($connection->summary('demo')['store']['name'] === 'Hosted Store', 'The plugin did not save the selected store.');
            expect($connection->settings()['environment'] === 'production', 'Connecting Demo switched live checkout.');
            expect($events === [
                'authenticated start', 'cross-site consent', 'callback without cookies',
                'authenticated return', 'nonce-protected finish',
            ], 'Unexpected browser sequence.');
            echo '<main id="adwc-test-passed">Browser handoff passed.</main>';
            break;
        default:
            http_response_code(404);
    }
} catch (\Throwable $error) {
    http_response_code(500);
    echo '<main id="adwc-test-failed">' . esc_html($error->getMessage()) . '</main>';
}
