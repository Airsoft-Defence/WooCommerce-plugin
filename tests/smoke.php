<?php

declare(strict_types=1);

namespace AirsoftDefence\WooCommerce\Connector {
    /** Mock the WordPress HTTP API while retaining the SDK's request and response handling. */
    function wp_safe_remote_request(string $url, array $request): array|false
    {
        \expect($request['redirection'] === 0 && $request['timeout'] > 0, 'Credentials must stay on the original host.');
        $body = fixture_response($url, $request);
        return $body === false ? false : ['status' => $GLOBALS['fixture_status'], 'body' => $body];
    }

    function is_wp_error(mixed $response): bool
    {
        return $response === false;
    }

    function wp_remote_retrieve_body(array $response): string
    {
        return $response['body'];
    }

    function wp_remote_retrieve_response_code(array $response): int
    {
        return $response['status'];
    }

    function wp_remote_retrieve_header(array $response, string $name): string
    {
        return '';
    }

    function fixture_response(string $url, array $request): string|false
    {
        $path = parse_url($url, PHP_URL_PATH);
        $host = parse_url($url, PHP_URL_HOST);
        $demo = $host === 'demo.airsoft-defence.co.uk';
        $attemptId = $demo ? \ATTEMPT : \PRODUCTION_ATTEMPT;
        $hostedClient = $demo ? \HOSTED_CLIENT : \PRODUCTION_CLIENT;
        $prefix = $demo ? 'hosted' : 'live';
        $body = $request['body'] ?? '';
        $GLOBALS['fixture_calls'][] = [$path, $body, $request['headers'], $host];
        $GLOBALS['fixture_status'] = 200;
        if (isset($GLOBALS['api_fixture_overrides'][$path])) {
            $override = $GLOBALS['api_fixture_overrides'][$path];
            [$GLOBALS['fixture_status'], $response] = is_callable($override) ? $override() : $override;
            return $response;
        }
        if ($path === '/api/integrations/store/connections') {
            \expect(!isset($request['headers']['Authorization']),
                'Hosted bootstrap must omit Authorization.');
            $input = json_decode($body, true);
            \expect(strlen($input['code_challenge']) === 43, 'Hosted bootstrap must send an S256 challenge.');
            $GLOBALS['hosted_starts'][] = $input + ['host' => $host];
            return json_encode([
                'attempt_id' => $attemptId,
                'approval_url' => 'https://' . $host . '/integrations/store/connect/' . $attemptId,
                'expires_at' => gmdate('c', time() + 600),
            ]);
        }
        if ($path === '/api/integrations/store/connections/' . $attemptId . '/redeem') {
            \expect(!isset($request['headers']['Authorization']),
                'Hosted redemption must omit Authorization.');
            $input = json_decode($body, true);
            if ($input['approval_proof'] !== \PROOF) {
                $GLOBALS['fixture_status'] = 403;
                return '{"message":"Invalid approval proof."}';
            }
            $starts = array_filter($GLOBALS['hosted_starts'], static fn (array $start): bool => $start['host'] === $host);
            $start = end($starts);
            $s256 = rtrim(strtr(base64_encode(hash('sha256', $input['code_verifier'], true)), '+/', '-_'), '=');
            \expect($start['code_challenge'] === $s256, 'Redemption must use the original PKCE verifier.');
            $GLOBALS['hosted_verifier'] = $input['code_verifier'];
            return json_encode([
                'client_id' => $hostedClient,
                'client_secret' => $prefix . '-secret',
                'authorization_code' => $prefix . '-code',
                'redirect_uri' => $start['redirect_uri'],
                'scope' => 'user:limited',
                'store' => ['id' => $demo ? \SECOND_STORE : \LIVE_STORE,
                    'name' => $demo ? 'Hosted Store' : 'Live Store'],
            ]);
        }
        if ($path === '/api/oauth/clients') {
            \expect(($request['headers']['Authorization'] ?? '') === 'Bearer fixture-setup',
                'Registration must receive the setup token.');
            return json_encode(['data' => [
                'client_id' => '0ed1d838-100b-4a79-9461-03f64c31e1c0',
                'client_secret' => 'fixture-secret',
                'scopes' => ['user:limited'],
            ]]);
        }
        if ($path === '/api/oauth/token') {
            parse_str($body, $grant);
            \expect(!isset($request['headers']['Authorization']),
                'OAuth grants omit bearer tokens.');
            if ($grant['client_id'] === $hostedClient) {
                \expect($grant['client_secret'] === $prefix . '-secret', 'OAuth credentials crossed the environment boundary.');
                if ($grant['grant_type'] === 'authorization_code') {
                    \expect($grant['code'] === $prefix . '-code' && $grant['code_verifier'] === $GLOBALS['hosted_verifier'],
                        'Passport code exchange must use the hosted redemption code and verifier.');
                    return json_encode(['access_token' => $prefix . '-access', 'refresh_token' => $prefix . '-refresh', 'expires_in' => 10]);
                }
                \expect(in_array($grant['refresh_token'], [$prefix . '-refresh', $prefix . '-refresh-new'], true),
                    'Hosted refresh must use the current environment’s refresh token.');
                return json_encode([
                    'access_token' => $prefix . '-access-new',
                    'refresh_token' => $prefix . '-refresh-new',
                    'expires_in' => 3600,
                ]);
            }
            if ($grant['grant_type'] === 'authorization_code') {
                \expect(strlen($grant['code_verifier'] ?? '') >= 43, 'Code exchange must use PKCE.');
            } else {
                \expect($grant['grant_type'] === 'refresh_token' && $grant['refresh_token'] === 'fixture-refresh',
                    'Refresh must use the saved OAuth token.');
            }
            return json_encode(['access_token' => 'fixture-access', 'refresh_token' => 'fixture-refresh',
                'expires_in' => $grant['grant_type'] === 'authorization_code' ? 10 : 3600]);
        }
        \expect(($demo && ($request['headers']['Authorization'] ?? '') === 'Bearer fixture-access')
            || ($request['headers']['Authorization'] ?? '') === 'Bearer ' . $prefix . '-access-new',
            'Defence calls must use the OAuth access token.');
        if ($path === '/api/users/details') {
            return json_encode(['user' => ['stores' => [
                ['id' => \STORE, 'name' => 'Example Store', 'approved' => true],
                ['id' => \SECOND_STORE, 'name' => 'Second Store', 'approved' => 1],
            ]]]);
        }
        if ($path === '/api/players/search-list') {
            $filter = json_decode($body, true);
            if (($filter['member_id'] ?? '') === 'UNKNOWN') {
                return '{"members":[]}';
            }
            \expect($filter === ['member_id' => 'MEMBER123'] || $filter === ['id' => \PLAYER], 'Unexpected lookup.');
            return json_encode(['members' => [['id' => \PLAYER, 'member_id' => 'MEMBER123', 'name' => 'Discard me']]]);
        }
        \expect($path === '/api/players/' . \PLAYER . '/status', 'SDK must handle the player UUID.');
        if ($GLOBALS['fixture_result'] === 'revoked') {
            $GLOBALS['fixture_status'] = 403;
            return '';
        }
        if ($GLOBALS['fixture_result'] === 'outage') {
            $GLOBALS['fixture_status'] = 503;
            return '';
        }
        return $GLOBALS['fixture_result'] === 'valid' ? '{"valid":true}' : '{"valid":false,"code":"pay"}';
    }
}

namespace {
    use AirsoftDefence\WooCommerce\Connection;
    use AirsoftDefence\WooCommerce\IntegrationError;
    use AirsoftDefence\WooCommerce\Orders;

    define('ABSPATH', __DIR__);
    define('DB_NAME', 'fixture_db');
    const STORE = 'ff6df15d-938e-45a4-aaf1-a21308489604';
    const SECOND_STORE = '6db1d24f-08a8-4f1c-b18b-512d618dc56a';
    const PLAYER = '3ac1ada4-2614-4198-a163-01cb9cc0deb6';
    const ATTEMPT = '5c025a50-cf56-4d7e-9b21-ab62cd487465';
    const HOSTED_CLIENT = '23d514e8-5b97-48c1-8f09-1c27a807dcbb';
    const LIVE_STORE = '826fb5c1-becf-4386-9e15-ab6ea6b93763';
    const PRODUCTION_CLIENT = '18104e09-db43-4089-8fc5-024654ccbd38';
    const PRODUCTION_ATTEMPT = '63b6091a-b1f0-4639-8a9e-a8743ab1cca3';
    const PROOF = '0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ00';

    $wpdb = new class {
        public string $prefix = 'fixture_';
        public function prepare(string $query, string $value): string { return $query; }
        public function get_var(string $query): string {
            return str_contains($query, 'GET_LOCK') && !empty($GLOBALS['deny_fixture_lock']) ? '0' : '1';
        }
    };
    $options = $transients = $orders = $queue = $fixture_calls = $hosted_starts = [];
    $fixture_result = 'invalid';

    function expect(bool $value, string $message): void
    {
        if (!$value) {
            throw new \RuntimeException($message);
        }
    }

    function get_option(string $name, mixed $default = false): mixed { return $GLOBALS['options'][$name] ?? $default; }
    function update_option(string $name, mixed $value, bool $autoload = false): bool {
        if (($GLOBALS['fail_option'] ?? null) === $name) return false;
        $GLOBALS['options'][$name] = $value;
        return true;
    }
    function set_transient(string $name, mixed $value, int $ttl): bool {
        if (!empty($GLOBALS['fail_transient'])) return false;
        $GLOBALS['transients'][$name] = $value;
        return true;
    }
    function get_transient(string $name): mixed { return $GLOBALS['transients'][$name] ?? false; }
    function delete_transient(string $name): bool {
        unset($GLOBALS['transients'][$name]);
        return true;
    }
    function add_query_arg(string $key, string $value, string $url): string { return $url . '?' . http_build_query([$key => $value]); }
    function admin_url(string $path): string { return ($GLOBALS['fixture_scheme'] ?? 'https') . '://fixture.example.test/wp-admin/' . $path; }
    function home_url(): string { return 'https://fixture.example.test'; }
    function wp_parse_url(string $url, int $component = -1): array|string|false {
        if ($component === -1 && !empty($GLOBALS['reject_fixture_authorize_url'])
            && parse_url($url, PHP_URL_PATH) === '/oauth/authorize') {
            return ['scheme' => 'http', 'host' => 'fixture.example.test', 'path' => '/oauth/authorize'];
        }
        return parse_url($url, $component);
    }
    function wp_salt(string $scheme): string { return 'fixture-salt'; }
    function wp_json_encode(mixed $value): string|false {
        return !empty($GLOBALS['fail_json']) ? false : json_encode($value, JSON_THROW_ON_ERROR);
    }
    function wp_unslash(string $value): string { return stripslashes($value); }
    function sanitize_text_field(string $value): string { return trim(strip_tags($value)); }
    function wp_generate_uuid4(): string {
        $hex = bin2hex(random_bytes(16));
        return substr($hex, 0, 8) . '-' . substr($hex, 8, 4) . '-4' . substr($hex, 13, 3)
            . '-8' . substr($hex, 17, 3) . '-' . substr($hex, 20, 12);
    }
    function delete_option(string $name): bool {
        if (($GLOBALS['fail_delete_option'] ?? null) === $name) return false;
        unset($GLOBALS['options'][$name]);
        return true;
    }
    function wc_get_order(int $id): WC_Order|false { return $GLOBALS['orders'][$id] ?? false; }
    if (!defined('ADWC_FIXTURE_WITHOUT_ACTION_SCHEDULER')) {
        function as_enqueue_async_action(string $hook, array $args, string $group, bool $unique): void {
            expect($unique, 'Initial jobs must use the scheduler uniqueness flag.');
            $GLOBALS['queue'][$hook . ':' . $args[0]] = $args[0];
        }
    }

    /** Minimal order CRUD fixture, independent of WordPress postmeta. */
    class WC_Order
    {
        public bool $paid = false;
        public int $orderId = 0;
        public string $status = 'pending';
        private array $meta = [];
        public function get_id(): int { return $this->orderId; }
        public function has_status(array $statuses): bool { return in_array($this->status, $statuses, true); }
        public function get_date_paid(): ?object { return $this->paid ? (object) [] : null; }
        public function meta_exists(string $key): bool { return isset($this->meta[$key]); }
        public function get_meta(string $key, bool $single = true): mixed {
            $entries = $this->meta[$key] ?? [];
            return $single ? ($entries[0]->value ?? '') : $entries;
        }
        public function update_meta_data(string $key, mixed $value): void { $this->meta[$key] = [(object) ['value' => $value]]; }
        public function add_meta_data(string $key, mixed $value, bool $unique = false): void {
            if ($unique) {
                expect(!$this->meta_exists($key), 'Attempted to overwrite the original snapshot.');
            }
            $this->meta[$key][] = (object) ['value' => $value];
        }
        public function read_meta_data(bool $force = false): void {}
        public function save_meta_data(): void {}
    }

    $plugin = dirname(__DIR__) . '/airsoft-defence-for-woocommerce';
    require $plugin . '/lib/connector/src/Exception/ApiException.php';
    require $plugin . '/lib/connector/src/Exception/TransportException.php';
    require $plugin . '/lib/connector/src/Client.php';
    require $plugin . '/src/Connection.php';
    require $plugin . '/src/Orders.php';

    if (defined('ADWC_BROWSER_FIXTURE')) {
        return;
    }

    $connection = new Connection();
    // An existing installation may already have Demo as its active checkout environment.
    update_option('adwc_settings', ['environment' => 'demo', 'qr' => true]);
    $authorizationUrl = $connection->start(10, 'fixture-setup', '', '', '');
    expect(parse_url($authorizationUrl, PHP_URL_HOST) === 'demo.airsoft-defence.co.uk', 'Incorrect authorization host.');
    parse_str(parse_url($authorizationUrl, PHP_URL_QUERY), $auth);
    expect(($auth['code_challenge_method'] ?? '') === 'S256', 'PKCE is required.');
    try {
        $connection->complete(11, $auth['state'], 'fixture-code');
        throw new \RuntimeException('Callback accepted the wrong WordPress user.');
    } catch (IntegrationError) {
    }
    $connection->complete(10, $auth['state'], 'fixture-code');
    try {
        $connection->complete(10, $auth['state'], 'fixture-code');
        throw new \RuntimeException('Callback accepted reused state.');
    } catch (IntegrationError) {
    }
    expect($connection->summary()['store'] === [], 'Multiple stores must require selection.');
    $connection->selectStore(STORE);
    expect($connection->summary()['store']['id'] === STORE, 'Store selection was not saved.');
    expect(!str_contains($options['adwc_connection_demo'], 'fixture-secret'), 'Credentials were not encrypted.');
    // Simulate upgrading from the single encrypted v0.2 credential option.
    $options['adwc_connection'] = $options['adwc_connection_demo'];
    unset($options['adwc_connection_demo']);
    expect($connection->summary('demo')['store']['id'] === STORE && !$connection->summary('production')['connected'],
        'Upgrade must associate the original credentials with their original environment.');
    try {
        $connection->activate('production');
        throw new \RuntimeException('An unconfigured environment was activated.');
    } catch (IntegrationError) {
    }

    $integration = new Orders($connection);
    $orders[42] = new WC_Order();
    $_POST[Orders::FIELD] = 'MEMBER123';
    $integration->saveClassicField($orders[42]);
    expect($queue === [], 'Classic checkout field capture must wait for order submission.');
    $integration->initialCheck(42);
    expect($queue === [] && $orders[42]->meta_exists(Orders::INITIAL) && !$orders[42]->paid,
        'Classic submission must store the result before payment, without relying on a background job.');
    $orders[42]->status = 'on-hold';
    $integration->queuePaidOrder(42);
    expect(!$orders[42]->paid && $orders[42]->status === 'on-hold', 'The check must leave offline payment on hold.');
    $orders[42]->paid = true;
    $integration->queuePaidOrder(42);
    expect($queue === [], 'Payment after the initial check must not enqueue another lookup.');
    $initial = $orders[42]->get_meta(Orders::INITIAL);
    expect($initial['status'] === 'invalid' && $initial['store']['id'] === STORE, 'Invalid outcome was not stored.');
    expect(!str_contains(json_encode($initial), 'Discard me'), 'Unexpected player details were persisted.');
    $lookups = count($fixture_calls);
    $integration->initialCheck(42);
    expect(count($fixture_calls) === $lookups, 'Duplicate worker performed another lookup.');
    $fixture_result = 'valid';
    $integration->recheck(42, 10);
    $fixture_result = 'outage';
    $integration->recheck(42, 10);
    $history = $orders[42]->get_meta(Orders::RECHECK, false);
    expect($orders[42]->get_meta(Orders::INITIAL) === $initial, 'Recheck changed the initial snapshot.');
    expect($history[0]->value['status'] === 'valid' && $history[1]->value['status'] === 'failed',
        'Valid and service failure outcomes must stay distinct.');

    $fixture_result = 'valid';
    $orders[43] = new WC_Order();
    $orders[43]->orderId = 43;
    $orders[43]->update_meta_data('_wc_other/' . Orders::BLOCK_FIELD, PLAYER);
    $integration->saveBlockField($orders[43]);
    expect($queue === [] && $orders[43]->meta_exists(Orders::INITIAL),
        'Checkout Block submission must store the result before returning, without running a worker.');
    $orders[43]->status = 'on-hold';
    expect(!$orders[43]->paid && $orders[43]->status === 'on-hold', 'Block verification must leave offline payment on hold.');
    expect($orders[43]->get_meta(Orders::INITIAL)['member'] === 'MEMBER123'
        && Orders::checkoutMemberId($orders[43]) === 'MEMBER123'
        && Orders::currentReference($orders[43]) === 'MEMBER123'
        && $orders[43]->get_meta(Orders::REFERENCE) === PLAYER,
        'Block QR must show the resolved member ID and preserve the submitted card.');

    $orders[44] = new WC_Order();
    $_POST[Orders::FIELD] = 'UNKNOWN';
    $integration->saveClassicField($orders[44]);
    $orders[44]->paid = true;
    $integration->initialCheck(44);
    expect($orders[44]->get_meta(Orders::INITIAL)['status'] === 'unknown', 'Unknown IDs must remain distinct.');

    $orders[45] = new WC_Order();
    $_POST[Orders::FIELD] = '';
    $integration->saveClassicField($orders[45]);
    $offset = count($fixture_calls);
    $integration->initialCheck(45);
    expect(!isset($queue['adwc_initial_defence_check:45']) && !$orders[45]->meta_exists(Orders::INITIAL),
        'A blank checkout ID must skip the automatic check.');

    $orders[49] = new WC_Order();
    $orders[49]->status = 'checkout-draft';
    $_POST[Orders::FIELD] = 'MEMBER123';
    $integration->saveClassicField($orders[49]);
    $integration->initialCheck(49);
    expect(!isset($queue['adwc_initial_defence_check:49']) && count($fixture_calls) === $offset,
        'Blank submissions and checkout drafts must not reach Airsoft Defence.');
    $authorizationUrl = $connection->startHosted(10, 'initiating-wordpress-session');
    expect(str_ends_with($authorizationUrl, ATTEMPT), 'Hosted connection must use the consent URL.');
    expect(!$connection->hostedReady(10, 'initiating-wordpress-session'), 'Approval is not ready before the return.');
    try {
        $connection->stageHostedProof(STORE, PROOF);
        throw new \RuntimeException('An unknown callback should not stage a proof.');
    } catch (IntegrationError) {
    }

    $connection->stageHostedProof(ATTEMPT, str_repeat('F', 64));
    try {
        $connection->finishHosted(10, 'initiating-wordpress-session');
        throw new \RuntimeException('An incorrect callback proof was accepted.');
    } catch (IntegrationError) {
    }
    expect(!$connection->hostedReady(10, 'initiating-wordpress-session'), 'A rejected callback proof remained active.');

    // The cross-site return works without WordPress cookies and does not exchange a token.
    $calls = count($fixture_calls);
    $connection->stageHostedProof(ATTEMPT, PROOF);
    expect(count($fixture_calls) === $calls, 'The callback made an unexpected outbound request.');
    expect(!str_contains($transients['adwc_hosted_attempt_demo'], PROOF), 'The approval proof was stored in plain text.');
    expect($connection->hostedReady(10, 'initiating-wordpress-session'), 'The initiating session cannot continue.');
    expect(!$connection->hostedReady(10, 'another-wordpress-session'), 'Another session can see the approval.');
    try {
        $connection->finishHosted(11, 'initiating-wordpress-session');
        throw new \RuntimeException('A different WordPress administrator completed setup.');
    } catch (IntegrationError) {
    }
    expect(count($fixture_calls) === $calls, 'Unauthorized completion called the API.');
    $connection->finishHosted(10, 'initiating-wordpress-session');
    expect(!$connection->hostedReady(10, 'initiating-wordpress-session'), 'Completed attempt was not consumed.');
    expect($connection->summary()['hosted'] && $connection->summary()['store']['id'] === SECOND_STORE,
        'The selected hosted store was not saved.');
    expect(!str_contains($options['adwc_connection_demo'], 'hosted-secret'), 'Hosted credentials were not encrypted.');
    expect(!isset($options['adwc_connection']), 'Upgrading must remove the single-credential option.');
    try {
        $connection->stageHostedProof(ATTEMPT, PROOF);
        throw new \RuntimeException('A completed callback was replayed.');
    } catch (IntegrationError) {
    }

    $fixture_result = 'valid';
    $orders[46] = new WC_Order();
    $_POST[Orders::FIELD] = 'MEMBER123';
    $integration->saveClassicField($orders[46]);
    $orders[46]->paid = true;
    $offset = count($fixture_calls);
    $integration->initialCheck(46);
    $endpoints = array_column(array_slice($fixture_calls, $offset), 0);
    expect($endpoints === ['/api/oauth/token', '/api/players/search-list', '/api/players/' . PLAYER . '/status'],
        'Hosted checks should refresh and verify without fetching the account profile.');
    expect($orders[46]->get_meta(Orders::INITIAL)['status'] === 'valid', 'Hosted store defence verification failed.');

    $connection->startHosted(10, 'initiating-wordpress-session');
    expect($hosted_starts[0]['installation_id'] === $hosted_starts[1]['installation_id'],
        'Reconnect changed the installation ID.');
    expect($hosted_starts[0]['code_challenge'] !== $hosted_starts[1]['code_challenge'],
        'Reconnect reused its PKCE verifier.');
    // Both environments can keep a pending OAuth attempt, then retain separate credentials.
    putenv('AIRSOFT_DEFENCE_ENV=demo');
    $productionUrl = $connection->startHosted(10, 'initiating-wordpress-session', 'production');
    expect(parse_url($productionUrl, PHP_URL_HOST) === 'airsoft-defence.co.uk', 'The SDK process environment overrode Production.');
    expect($hosted_starts[0]['installation_id'] !== $hosted_starts[2]['installation_id'],
        'Demo and Production reused the same installation ID.');
    $connection->stageHostedProof(PRODUCTION_ATTEMPT, PROOF);
    $connection->stageHostedProof(ATTEMPT, PROOF);
    expect($connection->hostedReady(10, 'initiating-wordpress-session', 'demo'), 'Production replaced the pending Demo attempt.');
    expect($connection->hostedReady(10, 'initiating-wordpress-session', 'production'), 'Demo replaced the pending Production attempt.');
    $connection->finishHosted(10, 'initiating-wordpress-session', 'production');
    expect($connection->summary('production')['store']['id'] === LIVE_STORE, 'Production saved the wrong store.');
    expect($connection->summary('demo')['store']['id'] === SECOND_STORE, 'Production replaced the Demo connection.');

    // A test connects to the chosen server without flipping checkout or generating a lookup.
    $offset = count($fixture_calls);
    $connection->testConnection('production');
    expect(count($fixture_calls) === $offset + 1 && $fixture_calls[$offset][0] === '/api/oauth/token'
        && $fixture_calls[$offset][3] === 'airsoft-defence.co.uk',
        'Test connection should refresh only the named hosted connection.');
    expect($connection->target()['environment'] === 'demo', 'Testing Production changed the active checkout environment.');

    $connection->activate('production');
    expect($connection->target()['store']['id'] === LIVE_STORE, 'Production checkout did not use its own store.');
    $orders[47] = new WC_Order();
    $integration->saveClassicField($orders[47]);
    $orders[47]->paid = true;
    $integration->initialCheck(47);
    expect($orders[47]->get_meta(Orders::INITIAL)['environment'] === 'production'
        && $orders[47]->get_meta(Orders::INITIAL)['store']['id'] === LIVE_STORE,
        'A new order must use the environment and store selected at checkout.');

    $orders[48] = new WC_Order();
    $_POST = [];
    $integration->saveClassicField($orders[48]);
    $fixture_result = 'valid';
    $integration->recheck(48, 10, ' MEMBER123 ');
    expect(!$orders[48]->meta_exists(Orders::INITIAL), 'A staff check must not replace the automatic snapshot.');
    expect(Orders::currentReference($orders[48]) === 'MEMBER123', 'Staff reference was not saved.');
    expect($orders[48]->get_meta(Orders::REFERENCE) === '', 'Staff edit overwrote the checkout reference.');
    expect($orders[48]->get_meta(Orders::RECHECK)['status'] === 'valid', 'Staff check did not verify the missing reference.');
    $orders[48]->paid = true;
    $integration->initialCheck(48);
    expect(!$orders[48]->meta_exists(Orders::INITIAL), 'A staff-supplied ID must not cause an automatic checkout snapshot.');
    $integration->recheck(48, 10, 'UNKNOWN');
    $integration->recheck(48, 11);
    $checks = $orders[48]->get_meta(Orders::RECHECK, false);
    expect($checks[0]->value['status'] === 'valid' && $checks[2]->value['member'] === 'UNKNOWN'
        && $checks[2]->value['staff_id'] === 11, 'Rechecking must preserve earlier results and reuse the corrected reference.');
    try {
        $integration->recheck(48, 10, '<invalid>');
        throw new \RuntimeException('Invalid staff reference was accepted.');
    } catch (IntegrationError) {
        expect(Orders::currentReference($orders[48]) === 'UNKNOWN', 'Invalid input changed the saved reference.');
    }
    $orders[49] = new WC_Order();
    $integration->recheck(49, 10, 'MEMBER123', 'demo');
    expect(Orders::environmentFor($orders[49]) === 'demo' && end($fixture_calls)[3] === 'demo.airsoft-defence.co.uk',
        'An old order must use the explicitly chosen environment.');

    $fixture_result = 'revoked';
    $integration->recheck(46, 10);
    expect(end($fixture_calls)[3] === 'demo.airsoft-defence.co.uk', 'A previous Demo order was rechecked in Production.');
    expect(!$connection->summary('demo')['connected'], 'An upstream revoked hosted token still shows as connected.');
    expect($connection->summary('production')['connected'], 'Revoking Demo disconnected Production.');
    $connection->disconnect(true, 'demo');
    expect($connection->summary('production')['connected'] && $connection->target()['environment'] === 'production',
        'Resetting Demo affected live checkout.');
    putenv('AIRSOFT_DEFENCE_ENV');
    expect($orders[46]->get_meta(Orders::INITIAL)['status'] === 'valid', 'Revocation altered history.');
    echo "WooCommerce and PHP Connector fixture checks passed.\n";
}
