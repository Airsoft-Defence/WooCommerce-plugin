<?php

declare(strict_types=1);

use AirsoftDefence\WooCommerce\Connection;
use AirsoftDefence\WooCommerce\Connector\Client;
use AirsoftDefence\WooCommerce\Connector\Exception\ApiException;
use AirsoftDefence\WooCommerce\Connector\Exception\TransportException;
use AirsoftDefence\WooCommerce\IntegrationError;
use AirsoftDefence\WooCommerce\Orders;

define('ADWC_BROWSER_FIXTURE', true);
define('WC_VERSION', '8.8');
define('ADWC_FIXTURE_WITHOUT_ACTION_SCHEDULER', true);
require __DIR__ . '/smoke.php';

function reject(callable $action, string $text, string $class = IntegrationError::class): void
{
    try {
        $action();
    } catch (Throwable $error) {
        expect($error instanceof $class && str_contains($error->getMessage(), $text),
            'Unexpected failure: ' . $error->getMessage());
        return;
    }
    throw new RuntimeException('Expected failure containing ' . $text);
}

function wp_next_scheduled(string $hook, array $args): int|false
{
    return $GLOBALS['retry_jobs'][$hook . ':' . $args[0]] ?? false;
}

function wp_schedule_single_event(int $time, string $hook, array $args): void
{
    $GLOBALS['retry_jobs'][$hook . ':' . $args[0]] = $time;
}

$connection = new Connection();
$service = new Orders($connection);
$service->registerBlockField();

$deny_fixture_lock = true;
reject(static fn () => $connection->saveSettings(true), 'Another request is in progress');
$orders[99] = new WC_Order();
$orders[99]->paid = true;
$service->initialCheck(99);
expect(isset($retry_jobs['adwc_initial_defence_check:99']), 'A busy order should be rescheduled.');
$retry = $retry_jobs;
$service->initialCheck(99);
expect($retry_jobs === $retry, 'The initial retry should be scheduled only once.');
$deny_fixture_lock = false;
$orders[98] = new WC_Order();
$_POST = [Orders::FIELD => 'MEMBER123'];
$service->saveClassicField($orders[98]);
$orders[98]->paid = true;
$service->queuePaidOrder(98);
expect(isset($retry_jobs['adwc_initial_defence_check:98']), 'WP-Cron should be the fallback when Action Scheduler is unavailable.');
$retry = $retry_jobs;
$service->queuePaidOrder(98);
expect($retry_jobs === $retry, 'The WP-Cron fallback should queue the order only once.');

reject(static fn () => $connection->summary('staging'), 'Choose Production or Demo');
reject(static fn () => $connection->testConnection('demo'), 'Select a retailer store');
reject(static fn () => $connection->forStore([]), 'no recorded Airsoft Defence environment');
reject(static fn () => $connection->forStore(['environment' => 'demo']), 'is disconnected');
reject(static fn () => $connection->complete(10, 'invalid', 'code'), 'attempt is invalid');

$fixture_scheme = 'http';
reject(static fn () => $connection->startHosted(10, 'session', 'demo'), 'Use HTTPS');
reject(static fn () => $connection->start(10, '', HOSTED_CLIENT, 'manual-secret', 'user:limited', 'demo'),
    'Use HTTPS');
$fixture_scheme = 'https';

$newAttempt = '/api/integrations/store/connections';
$redeem = $newAttempt . '/' . ATTEMPT . '/redeem';
foreach ([404 => 'unavailable in this environment', 422 => 'public HTTPS', 503 => 'HTTP 503'] as $status => $message) {
    $api_fixture_overrides[$newAttempt] = [$status, '{}'];
    reject(static fn () => $connection->startHosted(10, 'session', 'demo'), $message,
        $status === 503 ? ApiException::class : IntegrationError::class);
}
$api_fixture_overrides[$newAttempt] = [201, json_encode([
    'attempt_id' => ATTEMPT, 'approval_url' => 'https://airsoft-defence.co.uk/integrations/store/connect/' . ATTEMPT,
    'expires_at' => gmdate('c', time() + 600),
])];
reject(static fn () => $connection->startHosted(10, 'session', 'demo'), 'invalid connection request');
unset($api_fixture_overrides[$newAttempt]);

$connection->disconnect(true, 'demo');
$fail_option = 'adwc_installations';
reject(static fn () => $connection->startHosted(10, 'session', 'demo'), 'save this installation reference');
$fail_option = null;
$fail_transient = true;
reject(static fn () => $connection->startHosted(10, 'session', 'demo'), 'save this connection attempt');
$fail_transient = false;
reject(static fn () => $connection->startHosted(10, '', 'demo'), 'Sign in to WordPress again');

foreach ([409 => 'approval is pending', 410 => 'can no longer be used', 503 => 'HTTP 503', 200 => 'incomplete connection details'] as $status => $message) {
    $connection->startHosted(10, 'session', 'demo');
    $connection->stageHostedProof(ATTEMPT, PROOF);
    $api_fixture_overrides[$redeem] = [$status, '{}'];
    reject(static fn () => $connection->finishHosted(10, 'session', 'demo'), $message,
        $status === 503 ? ApiException::class : IntegrationError::class);
}
unset($api_fixture_overrides[$redeem]);
$connection->startHosted(10, 'session', 'demo');
$connection->stageHostedProof(ATTEMPT, PROOF);
$connection->finishHosted(10, 'session', 'demo');
reject(static fn () => $connection->selectStore(STORE, 'demo'), 'Reconnect on Airsoft Defence');
reject(static fn () => $connection->start(10, '', HOSTED_CLIENT, 'manual-secret', 'user:limited', 'demo'),
    'Use the hosted Connect button');

$api_fixture_overrides['/api/oauth/token'] = [429, '{}'];
reject(static fn () => $connection->testConnection('demo'), 'HTTP 429', ApiException::class);
$api_fixture_overrides['/api/oauth/token'] = [200, '{"access_token":"token","expires_in":600}'];
reject(static fn () => $connection->testConnection('demo'), 'rotating refresh token');
$api_fixture_overrides['/api/oauth/token'] = [200, '{}'];
reject(static fn () => $connection->testConnection('demo'), 'incomplete OAuth token response');
unset($api_fixture_overrides['/api/oauth/token']);
$fail_option = 'adwc_settings';
reject(static fn () => $connection->activate('demo'), 'could not change the active environment');
$fail_option = null;
$connection->activate('demo');
reject(static fn () => $connection->forStore(['environment' => 'demo', 'store' => ['id' => STORE]]),
    'different retailer store');

$orders[50] = new WC_Order();
$orders[50]->paid = true;
$_POST = [Orders::FIELD => 'MEMBER123'];
$service->saveClassicField($orders[50]);
$service->initialCheck(50);
$initial = $orders[50]->get_meta(Orders::INITIAL);
$_POST = [Orders::FIELD => 'UNKNOWN'];
$service->saveClassicField($orders[50]);
expect($orders[50]->get_meta(Orders::REFERENCE) === 'MEMBER123', 'Late checkout updates must preserve the saved reference.');

$statusPath = '/api/players/' . PLAYER . '/status';
foreach ([
    [200, '{"valid":false,"code":"anv"}', 'invalid', 'verification is incomplete'],
    [200, '{"valid":false,"code":"u18"}', 'invalid', 'minimum age'],
    [200, '{"valid":false,"code":"ph"}', 'invalid', 'on hold'],
    [200, '{"valid":false,"code":"ngy"}', 'invalid', 'activity requirements'],
    [200, '{"valid":false,"code":"12p"}', 'invalid', 'eligibility requirements'],
    [200, '{"valid":"yes"}', 'failed', 'definitive defence result'],
    [404, '{}', 'unknown', 'could not be checked'],
    [429, '{}', 'failed', 'rate limiting'],
    [200, false, 'failed', 'Could not reach Airsoft Defence'],
] as [$http, $body, $state, $text]) {
    $api_fixture_overrides[$statusPath] = [$http, $body];
    $service->recheck(50, 10);
    $checks = $orders[50]->get_meta(Orders::RECHECK, false);
    $last = end($checks)->value;
    expect($last['status'] === $state && str_contains($last['detail'], $text), 'Wrong diagnostic for the upstream response.');
    expect($orders[50]->get_meta(Orders::INITIAL) === $initial, 'Recheck overwrote the original snapshot.');
}
unset($api_fixture_overrides[$statusPath]);

$api_fixture_overrides['/api/players/search-list'] = [200, '{"members":null}'];
$service->recheck(50, 10);
$checks = $orders[50]->get_meta(Orders::RECHECK, false);
expect(end($checks)->value['status'] === 'failed', 'Unexpected lookup payload must fail.');
unset($api_fixture_overrides['/api/players/search-list']);

$orders[51] = new WC_Order();
$orders[51]->paid = true;
$service->saveClassicField($orders[51]);
$orders[51]->update_meta_data(Orders::REFERENCE, '<invalid>');
$service->initialCheck(51);
expect($orders[51]->get_meta(Orders::INITIAL)['status'] === 'unknown', 'An invalid reference should not be sent to the API.');
reject(static fn () => $service->recheck(900, 10, 'MEMBER123'), 'order is unavailable');
$orders[52] = new WC_Order();
reject(static fn () => $service->recheck(52, 10), 'Enter a member ID');
reject(static fn () => $service->recheck(52, 10, 'MEMBER123'), 'Choose the Airsoft Defence environment');
reject(static fn () => $service->recheck(52, 10, 'MEMBER123', 'production'), 'Connect a retailer store');

$api_fixture_overrides[$statusPath] = static function (): array {
    $GLOBALS['deny_fixture_lock'] = true;
    return [403, '{}'];
};
$service->recheck(50, 10);
$deny_fixture_lock = false;
unset($api_fixture_overrides[$statusPath]);
$checks = $orders[50]->get_meta(Orders::RECHECK, false);
expect(str_contains(end($checks)->value['detail'], 'no longer authorises'), 'An occupied lock must not hide an invalid-token diagnostic.');

$api_fixture_overrides['/api/oauth/token'] = [401, '{}'];
reject(static fn () => $connection->testConnection('demo'), 'expired or were revoked');
expect(!$connection->summary('demo')['connected'], 'Revoked credentials stayed connected.');
unset($api_fixture_overrides['/api/oauth/token']);

$connection->disconnect(true, 'production');
reject(static fn () => $connection->start(10, '', 'not-a-client-id', '', 'wrong', 'production'), 'Provide a retailer client');
$fail_option = 'adwc_connection_production';
reject(static fn () => $connection->start(10, '', HOSTED_CLIENT, 'manual-secret', 'user:limited', 'production'), 'could not save');
$fail_option = null;
$fail_json = true;
reject(static fn () => $connection->start(10, '', HOSTED_CLIENT, 'manual-secret', 'user:limited', 'production'), 'could not protect');
$fail_json = false;
$fail_transient = true;
reject(static fn () => $connection->start(10, '', HOSTED_CLIENT, 'manual-secret', 'user:limited', 'production'), 'save the OAuth sign-in attempt');
$fail_transient = false;
$url = $connection->start(10, '', '', '', '', 'production');
parse_str(parse_url($url, PHP_URL_QUERY), $query);
reject(static fn () => $connection->complete(10, $query['state'], ''), 'access was declined');
$url = $connection->start(10, '', '', '', '', 'production');
parse_str(parse_url($url, PHP_URL_QUERY), $query);
$connection->disconnect(false, 'production');
reject(static fn () => $connection->complete(10, $query['state'], 'fixture-code'), 'attempt expired');
$options['adwc_connection_production'] = base64_encode(str_repeat('x', 48));
reject(static fn () => $connection->summary('production'), 'Saved credentials cannot be opened');

foreach ([400 => 'did not accept', 403 => 'lacks', 423 => 'on hold', 429 => 'rate limiting'] as $http => $message) {
    expect(str_contains(Connection::diagnostic(new ApiException($http, null, null)), $message), 'Wrong HTTP diagnostic.');
}
expect(str_contains(Connection::diagnostic(new TransportException('opaque')), 'Could not reach'), 'Wrong transport diagnostic.');
expect(str_contains(Connection::diagnostic(new RuntimeException('private')), 'could not complete'), 'Unexpected errors must use generic feedback.');

$connection->disconnect(true, 'demo');
$connection->startHosted(10, 'session', 'demo');
$transients['adwc_hosted_attempt_production'] = 'corrupt';
$connection->stageHostedProof(ATTEMPT, PROOF);
$connection->finishHosted(10, 'session', 'demo');
$connection->startHosted(10, 'session', 'demo');
$connection->stageHostedProof(ATTEMPT, PROOF);
$api_fixture_overrides['/api/oauth/token'] = [503, '{}'];
reject(static fn () => $connection->finishHosted(10, 'session', 'demo'), 'approval was used');
expect(!$connection->summary('demo')['connected'], 'A failed replacement should invalidate the retired tokens.');
unset($api_fixture_overrides['/api/oauth/token']);

$connection->startHosted(10, 'session', 'demo');
$fixture_scheme = 'http';
expect(!$connection->hostedReady(10, 'session', 'demo'), 'An attempt for an old callback URL stayed active.');
$fixture_scheme = 'https';

$connection->disconnect(true, 'demo');
$url = $connection->start(10, 'fixture-setup', '', '', '', 'demo');
parse_str(parse_url($url, PHP_URL_QUERY), $query);
$api_fixture_overrides['/api/users/details'] = [200, '{"user":{"stores":[{"id":"not-uuid","approved":true}]}}'];
reject(static fn () => $connection->complete(10, $query['state'], 'fixture-code'), 'no approved retailer stores');
$url = $connection->start(10, '', '', '', '', 'demo');
parse_str(parse_url($url, PHP_URL_QUERY), $query);
unset($api_fixture_overrides['/api/users/details']);
$connection->complete(10, $query['state'], 'fixture-code');
reject(static fn () => $connection->forStore(['environment' => 'demo']), 'Select the retailer store');
reject(static fn () => $connection->selectStore(LIVE_STORE, 'demo'), 'store is not available');
$connection->selectStore(STORE, 'demo');
$api_fixture_overrides['/api/users/details'] = [200, '{"user":{"stores":[]}}'];
reject(static fn () => $connection->requireStore(new Client('fixture-access', environment: 'demo'), ['id' => STORE]),
    'selected store is no longer authorised');
$api_fixture_overrides['/api/users/details'] = [200, '{"user":{"stores":null}}'];
reject(static fn () => $connection->requireStore(new Client('fixture-access', environment: 'demo'), ['id' => STORE]),
    'did not return the account');
unset($api_fixture_overrides['/api/users/details']);

$orders[53] = new WC_Order();
$orders[53]->update_meta_data('_adwc_checkout_target', ['environment' => 'demo', 'store' => []]);
$service->recheck(53, 10, 'MEMBER123');
expect($orders[53]->get_meta('_adwc_checkout_target')['store']['id'] === STORE, 'A known environment must bind the selected store.');
$url = $connection->start(10, '', '', '', '', 'demo');
parse_str(parse_url($url, PHP_URL_QUERY), $query);
$api_fixture_overrides['/api/oauth/token'] = [200, '{"access_token":"fixture-access","expires_in":10}'];
$connection->complete(10, $query['state'], 'fixture-code');
unset($api_fixture_overrides['/api/oauth/token']);
reject(static fn () => $connection->forStore(['environment' => 'demo']), 'Credentials expired');
$options['adwc_connection_demo'] = 'corrupt';
$orders[54] = new WC_Order();
$_POST = [Orders::FIELD => 'MEMBER123'];
$service->saveClassicField($orders[54]);
expect(Orders::environmentFor($orders[54]) === 'demo', 'A credential failure must not block checkout.');

$options['adwc_connection'] = $options['adwc_connection_demo'];
unset($options['adwc_connection_demo']);
$fail_option = 'adwc_connection_demo';
reject(static fn () => $connection->disconnect(false, 'production'), 'could not move the previous connection');
$fail_option = null;
$fail_delete_option = 'adwc_connection';
reject(static fn () => $connection->disconnect(false, 'production'), 'could not finish migrating');
expect(isset($options['adwc_connection_demo']), 'A partial migration lost the new slot.');
$fail_delete_option = null;
$connection->disconnect(false, 'production');
expect(!isset($options['adwc_connection']), 'A retried migration did not remove the legacy slot.');

echo "WooCommerce connection and payment failure fixtures passed.\n";
