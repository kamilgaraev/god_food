<?php
declare(strict_types=1);

namespace {
    define('THEOBROMA_MCP_DEV', true);
    $options = [];
    function get_option($key, $default = false) {
        if ($GLOBALS['simulateOptionsCache'] ?? false) {
            if (isset($GLOBALS['missingOptions'][$key])) { return $default; }
            if (array_key_exists($key, $GLOBALS['optionCache'] ?? [])) { return $GLOBALS['optionCache'][$key]; }
            if (!array_key_exists($key, $GLOBALS['options'])) { $GLOBALS['missingOptions'][$key] = true; return $default; }
            return $GLOBALS['optionCache'][$key] = $GLOBALS['options'][$key];
        }
        return $GLOBALS['options'][$key] ?? $default;
    }
    function update_option($key, $value, $autoload = false) {
        if (($GLOBALS['failWrites'] ?? false) || in_array($key, $GLOBALS['failWriteKeys'] ?? [], true)) { return false; }
        $GLOBALS['options'][$key] = $value;
        if ($GLOBALS['simulateOptionsCache'] ?? false) { $GLOBALS['optionCache'][$key] = $value; unset($GLOBALS['missingOptions'][$key]); }
        return true;
    }
    function add_option($key, $value, $deprecated = '', $autoload = false) {
        if (array_key_exists($key, $GLOBALS['options'])) { return false; }
        $GLOBALS['options'][$key] = $value; return true;
    }
    function wp_cache_delete($key, $group = '') {
        if ($key === 'notoptions') { $GLOBALS['missingOptions'] = []; }
        else { unset($GLOBALS['optionCache'][$key]); }
        return true;
    }
    function home_url($path = '/') { return 'https://shop.example.test' . $path; }
    function sanitize_text_field($value) { return strip_tags($value); }
    function wp_json_encode($value, $flags = 0) { return json_encode($value, $flags | JSON_THROW_ON_ERROR); }
    final class FakeDb {
        public string $options = 'wp_options';
        public array $locks = [];
        public bool $denyLocks = false;
        public function esc_like($value) { return $value; }
        public function prepare($sql, ...$args) { return [$sql, $args]; }
        public function get_var($query) {
            [$sql, $args] = $query;
            if (str_contains($sql, 'GET_LOCK')) {
                if ($this->denyLocks || isset($this->locks[$args[0]])) { return 0; }
                $this->locks[$args[0]] = true; return 1;
            }
            if (str_contains($sql, 'RELEASE_LOCK')) {
                unset($this->locks[$args[0]]); return 1;
            }
            return null;
        }
        public function query($query) {
            [$sql, $args] = $query;
            if (str_starts_with($sql, 'UPDATE')) {
                [$key, $limit] = $args;
                if (($GLOBALS['options'][$key] ?? $limit) >= $limit) { return 0; }
                ++$GLOBALS['options'][$key]; return 1;
            }
            if (str_contains($sql, 'option_value = %s')) {
                if (($GLOBALS['options'][$args[0]] ?? null) === $args[1]) { unset($GLOBALS['options'][$args[0]]); return 1; }
            }
            return 0;
        }
    }
    $wpdb = new FakeDb();
}

namespace Theobroma\Mcp {
    final class Shop {
        public static array $calls = [];
        public static function publicTools(): array { return ['search_products', 'get_product']; }
        public static function tools(): array {
            return array_map(static fn ($name): array => ['name' => $name, 'inputSchema' => ['type' => 'object'], 'annotations' => ['readOnlyHint' => true]], ['search_products', 'get_product', 'get_cart', 'confirm_order']);
        }
        public function dispatch(string $tool, array $args, string $principal): array {
            self::$calls[] = [$tool, $args, $principal];
            if (($args['failure'] ?? '') === 'validation') { throw new \InvalidArgumentException('Quantity must be positive.'); }
            if (($args['failure'] ?? '') === 'secret') { throw new \RuntimeException('SECRET_DATABASE_PASSWORD'); }
            return ['ok' => true, 'owner' => $principal];
        }
    }
}

namespace {
    require __DIR__ . '/../src/Auth.php';
    require __DIR__ . '/../src/Protocol.php';
    use Theobroma\Mcp\Auth;
    use Theobroma\Mcp\Protocol;
    use Theobroma\Mcp\Shop;
    $checks = 0;
    function check($condition, string $label): void {
        ++$GLOBALS['checks'];
        if (!$condition) { throw new RuntimeException('FAIL: ' . $label); }
    }
    function rejects(callable $work, string $class, string $label): void {
        $caught = null;
        try { $work(); } catch (Throwable $error) { $caught = $error; }
        check($caught instanceof $class, $label);
    }
    $base = ['content-type' => 'application/json', 'accept' => 'application/json, text/event-stream'];
    $protocol = new Protocol();
    function rpc(string $method, array $params = [], array $headers = [], bool $modern = false): array {
        if ($modern) {
            $params['_meta'] = (object) ['io.modelcontextprotocol/protocolVersion' => '2026-07-28', 'io.modelcontextprotocol/clientCapabilities' => (object) []];
            $headers += ['mcp-protocol-version' => '2026-07-28', 'mcp-method' => $method];
            if ($method === 'tools/call') { $headers += ['mcp-name' => $params['name']]; }
        }
        $body = json_encode(['jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => (object) $params], JSON_THROW_ON_ERROR);
        return $GLOBALS['protocol']->handle('POST', $headers + $GLOBALS['base'], $body, '127.0.0.1');
    }
    check(rpc('ping')['status'] === 503, 'disabled by default');
    update_option(Auth::ENABLED, true);
    check(rpc('ping', [], ['origin' => 'https://evil.test'])['status'] === 403, 'foreign origin denied');
    check(rpc('ping', [], ['origin' => 'null'])['status'] === 403, 'opaque origin denied');
    check(rpc('ping', [], ['origin' => 'https://shop.example.test:443'])['status'] === 200, 'same origin normalized');
    check(!Protocol::validOrigin('https://shop.example.test@evil.test', home_url()), 'origin userinfo rejected');
    check(!Protocol::validOrigin('https://shop.example.test/path', home_url()), 'origin path rejected');
    check($protocol->handle('GET', [], '', 'get')['status'] === 405, 'unsupported GET');
    check($protocol->handle('POST', $base, '{', 'parse')['body']['error']['code'] === -32700, 'malformed JSON');
    check($protocol->handle('POST', $base, '[]', 'batch')['body']['error']['code'] === -32600, 'batch rejected');
    check($protocol->handle('POST', $base, str_repeat('x', 65537), 'size')['status'] === 413, 'body size limit');
    check(rpc('ping', [], ['content-type' => 'text/plain'])['status'] === 415, 'content type enforced');
    check(rpc('ping', [], ['accept' => 'application/json'])['status'] === 406, 'Accept enforced');
    $init = rpc('initialize', ['protocolVersion' => '2025-11-25', 'capabilities' => (object) [], 'clientInfo' => (object) ['name' => 'test', 'version' => '1']]);
    check($init['body']['result']->protocolVersion === '2025-11-25', 'legacy initialize');
    check(rpc('initialize')['status'] === 400, 'invalid initialize rejected');
    check(rpc('tools/list', [], [], true)['body']['result']->resultType === 'complete', 'modern complete result');
    check(rpc('server/discover', [], [], true)['body']['result']->supportedVersions[0] === '2026-07-28', 'modern discover');
    check(rpc('ping', [], ['mcp-method' => 'wrong'], true)['body']['error']['code'] === -32020, 'mirrored method mismatch');
    check(rpc('ping', [], ['mcp-protocol-version' => '2026-07-28'])['body']['error']['code'] === -32020, 'missing modern metadata');
    check(rpc('ping', [], ['mcp-protocol-version' => '1900-01-01'])['body']['error']['code'] === -32022, 'unsupported version');
    check(rpc('missing', [], [], true)['status'] === 404, 'modern unknown method status');
    $tools = rpc('tools/list')['body']['result']->tools;
    check(count($tools) === 2, 'anonymous sees catalog only');
    check(rpc('tools/call', ['name' => 'get_cart'])['status'] === 401, 'readOnly private cart not public');
    check(count(Shop::$calls) === 0, 'unauthorized never dispatched');
    check(rpc('tools/call', ['name' => 'search_products', 'arguments' => (object) []])['status'] === 200, 'public product search');
    $first = Auth::issue('purchaser A');
    $second = Auth::issue('purchaser B');
    check($wpdb->locks === [], 'credential issue releases connection lock');
    rejects(static fn () => Auth::issue('invalid principal', 3600, 'administrator'), InvalidArgumentException::class, 'invalid principal must throw');
    check($wpdb->locks === [], 'credential validation exception releases connection lock');
    $wpdb->denyLocks = true;
    rejects(static fn () => Auth::issue('busy'), RuntimeException::class, 'busy lock must throw');
    $wpdb->denyLocks = false;
    check($wpdb->locks === [], 'busy credential lock fails closed');
    $count = count(Auth::tokens());
    $failWrites = true;
    rejects(static fn () => Auth::issue('database failure'), RuntimeException::class, 'failed storage must throw');
    check(count(Auth::tokens()) === $count && $wpdb->locks === [], 'failed persistence does not issue token and releases lock');
    rejects(static fn () => Auth::revoke($first['id']), RuntimeException::class, 'failed revoke must throw');
    check(Auth::authenticate('Bearer ' . $first['token']) === $first['principal'] && $wpdb->locks === [], 'failed revoke reports failure and releases lock');
    $failWrites = false;
    check($first['principal'] !== $second['principal'], 'credentials isolate purchasers');
    check(!str_contains(json_encode(Auth::tokens()), $first['token']), 'raw token not at rest');
    check(Auth::authenticate('Bearer ' . $first['token']) === $first['principal'], 'bearer token authenticates');
    $auth = ['authorization' => 'Bearer ' . $first['token']];
    $cart = rpc('tools/call', ['name' => 'get_cart', 'arguments' => (object) ['principal' => $second['principal']]], $auth);
    check($cart['body']['result']->structuredContent->owner === $first['principal'], 'supplied identity cannot impersonate purchaser');
    check(count(rpc('tools/list', [], $auth)['body']['result']->tools) === 4, 'authorized client sees own workflow tools');
    check(rpc('tools/call', ['name' => 'unknown'], $auth)['body']['error']['code'] === -32602, 'unknown tool error');
    check(rpc('tools/call', ['name' => 'get_cart', 'arguments' => []], $auth)['status'] === 400, 'arguments must be object');
    $safe = rpc('tools/call', ['name' => 'get_cart', 'arguments' => (object) ['failure' => 'validation']], $auth);
    check($safe['body']['result']->isError && $safe['body']['result']->content[0]['text'] === 'Quantity must be positive.', 'safe validation error');
    $secret = rpc('tools/call', ['name' => 'get_cart', 'arguments' => (object) ['failure' => 'secret']], $auth);
    check($secret['body']['result']->isError && !str_contains(json_encode($secret), 'SECRET'), 'unexpected exceptions redacted');
    Auth::revoke($first['id']);
    check($wpdb->locks === [], 'credential revoke releases connection lock');
    check(rpc('ping', [], $auth)['status'] === 401, 'revocation applied');
    check(isset(rpc('ping', [], $auth)['headers']['WWW-Authenticate']), 'oauth protected resource challenge');
    $records = Auth::tokens(); $records[$second['id']]['expires'] = time() - 1; update_option(Auth::TOKENS, $records);
    check(Auth::authenticate('Bearer ' . $second['token']) === null, 'expired token rejected');

    $family = 'mcp_' . str_repeat('a', 48);
    $other = Auth::issue('unrelated authorization');
    $epoch = Auth::epoch($family);
    $familyOne = Auth::issue('family one', 3600, $family, $epoch);
    $familyTwo = Auth::issue('family two', 3600, $family, $epoch);
    check(Auth::authenticate('Bearer ' . $familyOne['token']) === $family && Auth::authenticate('Bearer ' . $familyTwo['token']) === $family, 'both family tokens initially valid');
    Auth::revokePrincipal($family);
    check(Auth::authenticate('Bearer ' . $familyOne['token']) === null && Auth::authenticate('Bearer ' . $familyTwo['token']) === null, 'family revoke invalidates both tokens');
    check(Auth::authenticate('Bearer ' . $other['token']) === $other['principal'], 'family revoke leaves another principal valid');
    check(Auth::epoch($family) === $epoch + 1 && $wpdb->locks === [], 'family revoke increments epoch and releases lock');
    $beforeCount = count(Auth::tokens());
    rejects(static fn () => Auth::issue('old authorization code', 3600, $family, $epoch), RuntimeException::class, 'pre-revocation authorization code epoch rejected');
    check(count(Auth::tokens()) === $beforeCount && $wpdb->locks === [], 'rejected old code does not mint token or retain lock');
    $renewed = Auth::issue('fresh consent', 3600, $family, Auth::epoch($family));
    check(Auth::authenticate('Bearer ' . $renewed['token']) === $family, 'new consent epoch mints valid token');
    $renewedSibling = Auth::issue('fresh sibling', 3600, $family, Auth::epoch($family));
    $beforeEpoch = Auth::epoch($family);
    $failWriteKeys = [Auth::TOKENS];
    rejects(static fn () => Auth::revokePrincipal($family), RuntimeException::class, 'failed token-map cleanup reports failure');
    $failWriteKeys = [];
    check(isset(Auth::tokens()[$renewed['id']], Auth::tokens()[$renewedSibling['id']]), 'cleanup failure fixture leaves old token map present');
    check(Auth::epoch($family) === $beforeEpoch + 1, 'epoch persists before failed cleanup');
    check(Auth::authenticate('Bearer ' . $renewed['token']) === null && Auth::authenticate('Bearer ' . $renewedSibling['token']) === null, 'epoch invalidates old tokens despite failed map cleanup');
    check(Auth::authenticate('Bearer ' . $other['token']) === $other['principal'] && $wpdb->locks === [], 'failed family cleanup preserves unrelated access and releases lock');
    rejects(static fn () => Auth::issue('stale consent after failed cleanup', 3600, $family, $beforeEpoch), RuntimeException::class, 'failed cleanup cannot allow stale authorization code');

    // Simulate another request committing a revoke while this request waits for the DB lock.
    $simulateOptionsCache = true;
    $cachedFamily = 'mcp_' . str_repeat('b', 48);
    $epochKey = '_thm_epoch_' . hash('sha256', $cachedFamily);
    check(Auth::epoch($cachedFamily) === 0, 'missing epoch warmed into WordPress notoptions cache');
    $options[$epochKey] = 1; // External committed write does not update this request's cache.
    rejects(static fn () => Auth::issue('stale negative cache', 3600, $cachedFamily, 0), RuntimeException::class, 'issuance clears negative epoch cache under lock');
    check(Auth::epoch($cachedFamily) === 1, 'positive epoch now cached');
    $options[$epochKey] = 2;
    rejects(static fn () => Auth::issue('stale positive cache', 3600, $cachedFamily, 1), RuntimeException::class, 'issuance clears positive epoch cache under lock');
    $options[$epochKey] = 3;
    Auth::revokePrincipal($cachedFamily);
    check($options[$epochKey] === 4 && $wpdb->locks === [], 'revocation increments current database epoch after lock wait');
    $simulateOptionsCache = false;

    $notification = $protocol->handle('POST', $base, '{"jsonrpc":"2.0","method":"notifications/initialized"}', 'notification');
    check($notification['status'] === 202 && $notification['body'] === null, 'notification empty accepted response');
    $before = count(Shop::$calls);
    check($protocol->handle('POST', $base, '{"jsonrpc":"2.0","method":"tools/call","params":{"name":"confirm_order"}}', 'notification')['status'] === 400, 'mutation notification rejected');
    check(count(Shop::$calls) === $before, 'notification cannot execute purchase');
    check(Auth::allow('rate-test', 2) && Auth::allow('rate-test', 2) && !Auth::allow('rate-test', 2), 'atomic limiter caps requests');
    check(rpc('ping', [], ['content_type' => 'application/json'])['status'] === 200, 'WordPress canonicalized headers accepted');
    echo "Transport/auth: {$checks} checks passed.\n";
}
