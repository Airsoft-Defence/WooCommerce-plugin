<?php

declare(strict_types=1);

namespace AirsoftDefence\WooCommerce;

const VERSION = '0.4.0';
const DAY_IN_SECONDS = 86400;

require __DIR__ . '/../airsoft-defence-for-woocommerce/src/UpdateNotice.php';

$events = $cache = $dismissals = $requests = [];
$user = 1;
$canManage = true;
$screen = 'woocommerce_page_adwc-settings';
$response = [];

final class Redirected extends \RuntimeException
{
}

function verify(bool $condition, string $message): void
{
    if (!$condition) {
        throw new \RuntimeException($message);
    }
}

function wp_parse_url(string $url, int $component): mixed { return parse_url($url, $component); }
function wp_next_scheduled(string $hook): bool { return isset($GLOBALS['events'][$hook]); }
function wp_schedule_event(int $when, string $interval, string $hook): void { $GLOBALS['events'][$hook][] = $interval; }
function wp_safe_remote_get(string $url, array $args): array
{
    $GLOBALS['requests'][] = [$url, $args];
    return $GLOBALS['response'];
}
function is_wp_error(array $response): bool { return isset($response['error']); }
function wp_remote_retrieve_response_code(array $response): int { return $response['status']; }
function wp_remote_retrieve_body(array $response): string { return $response['body']; }
function set_transient(string $key, array $release, int $ttl): void { $GLOBALS['cache'][$key] = $release; }
function get_transient(string $key): array|false { return $GLOBALS['cache'][$key] ?? false; }
function current_user_can(string $capability): bool { return $capability === 'manage_woocommerce' && $GLOBALS['canManage']; }
function get_current_screen(): object { return (object) ['id' => $GLOBALS['screen']]; }
function get_current_user_id(): int { return $GLOBALS['user']; }
function get_user_option(string $key): string|false { return $GLOBALS['dismissals'][get_current_user_id()][$key] ?? false; }
function update_user_option(int $user, string $key, string $value): void { $GLOBALS['dismissals'][$user][$key] = $value; }
function __(string $message, string $domain): string { return $message; }
function esc_html(string $message): string { return htmlspecialchars($message, ENT_QUOTES); }
function esc_attr(string $value): string { return esc_html($value); }
function esc_url(string $url): string { return esc_html($url); }
function esc_html_e(string $message, string $domain): void { echo esc_html($message); }
function esc_html__(string $message, string $domain): string { return esc_html($message); }
function admin_url(string $path): string { return 'https://store.example/wp-admin/' . $path; }
function wp_nonce_field(string $action): void { echo '<input name="_wpnonce">'; }
function check_admin_referer(string $action): void { verify($action === 'adwc_dismiss_release_notice', 'Wrong nonce action'); }
function sanitize_text_field(string $value): string { return trim(strip_tags($value)); }
function wp_unslash(string $value): string { return stripslashes($value); }
function wp_get_referer(): false { return false; }
function wp_safe_redirect(string $url): void
{
    if (empty($GLOBALS['allow_fixture_exit'])) throw new Redirected($url);
    verify(str_ends_with($url, 'admin.php?page=adwc-settings'), 'Unexpected dismissal redirect.');
}
function wp_die(string $message, string $title, array $options): never { throw new \LogicException((string) $options['response']); }

function renderNotice(UpdateNotice $notices): string
{
    ob_start();
    $notices->render();
    return (string) ob_get_clean();
}

function dismissNotice(UpdateNotice $notices, string $release): void
{
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $_POST['release'] = $release;
    try {
        $notices->dismiss();
    } catch (Redirected) {
        return;
    }
    throw new \RuntimeException('Expected dismissal redirect');
}

$notices = new UpdateNotice();
$notices->schedule();
$notices->check();
verify($events === [] && $requests === [], 'Unconfigured feeds must perform no work');

define('ADWC_UPDATE_FEED_URL', 'https://updates.example.com/latest.json');
$notices->schedule();
$notices->schedule();
verify($events === [UpdateNotice::CHECK_HOOK => ['daily']], 'Expected exactly one daily check');

$response = ['status' => 200, 'body' => '{"version":"0.4.0"}'];
$notices->check();
verify(renderNotice($notices) === '', 'Installed version must not show a notice');
verify($requests[0][0] === ADWC_UPDATE_FEED_URL && $requests[0][1]['redirection'] === 0, 'Unexpected feed request');

$response['body'] = '{"version":"0.4.1"}';
$notices->check();
verify(str_contains(renderNotice($notices), '0.4.1 is available.'), 'Missing ordinary notice');
foreach (['dashboard', 'plugins', 'woocommerce_page_wc-orders'] as $screen) {
    verify(renderNotice($notices) === '', 'Release notice leaked onto an unrelated admin screen');
}
$screen = 'woocommerce_page_adwc-settings';
dismissNotice($notices, '0.4.0');
verify(renderNotice($notices) !== '', 'A stale form must not dismiss a newer release');
dismissNotice($notices, '0.4.1');
verify(renderNotice($notices) === '', 'Dismissal must persist for this user');
$user = 2;
verify(renderNotice($notices) !== '', 'Another user must still see the notice');
$canManage = false;
verify(renderNotice($notices) === '', 'Unauthorised users must not see the notice');
try {
    dismissNotice($notices, '0.4.1');
    throw new \RuntimeException('Unauthorised dismissal must fail');
} catch (\LogicException $error) {
    verify($error->getMessage() === '403', 'Expected a 403 for unauthorised dismissal');
}
$canManage = true;
$user = 1;

$response['body'] = '{"version":"0.4.1","security":true}';
$notices->check();
verify(str_contains(renderNotice($notices), 'important security fix'), 'Security promotion must show a new notice');
foreach ([
    ['status' => 503, 'body' => 'Unavailable'],
    ['status' => 200, 'body' => '{"version":"99.0.0","security":"false"}'],
    ['status' => 200, 'body' => str_repeat(' ', 4096) . '{"version":"99.0.0"}'],
    ['error' => 'Timeout'],
] as $invalid) {
    $response = $invalid;
    $notices->check();
    verify(str_contains(renderNotice($notices), '0.4.1'), 'Invalid feeds must leave the previous notice intact');
}
dismissNotice($notices, '0.4.1-security');
verify(renderNotice($notices) === '', 'A security notice must also be dismissible');
$response = ['status' => 200, 'body' => '{"version":"0.4.2"}'];
$notices->check();
verify(str_contains(renderNotice($notices), '0.4.2'), 'A new release must show a fresh notice');

echo "Update feed and dismissal fixture checks passed.\n";

if (($argv[1] ?? '') === 'dismiss-exit') {
    $allow_fixture_exit = true;
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $_POST['release'] = '0.4.2';
    $notices->dismiss();
}
