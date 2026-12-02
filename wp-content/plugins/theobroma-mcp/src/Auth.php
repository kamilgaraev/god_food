<?php
declare(strict_types=1);

namespace Theobroma\Mcp;

/** Purchaser credentials are unrelated to WordPress user identities or capabilities. */
final class Auth
{
    public const TOKENS = 'theobroma_mcp_tokens';
    public const ENABLED = 'theobroma_mcp_enabled';

    public static function enabled(): bool
    {
        return self::serverAllowed() && (bool) get_option(self::ENABLED, false);
    }

    /** A DEV constant can never activate the public production service. */
    public static function serverAllowed(): bool
    {
        $host = strtolower((string) parse_url(home_url('/'), PHP_URL_HOST));
        $environment = (string) getenv('THEOBROMA_ENVIRONMENT');
        if ($host === 'theobroma.one' || $environment === 'production') {
            return $host === 'theobroma.one' && $environment === 'production'
                && defined('THEOBROMA_MCP_LIVE') && THEOBROMA_MCP_LIVE === true;
        }
        return defined('THEOBROMA_MCP_DEV') && THEOBROMA_MCP_DEV === true;
    }

    public static function issue(string $label, int $ttl = 3600, ?string $principal = null, ?int $expectedEpoch = null): array
    {
        return self::withLock(static fn (): array => self::issueUnlocked($label, $ttl, $principal, $expectedEpoch));
    }

    private static function issueUnlocked(string $label, int $ttl, ?string $principal, ?int $expectedEpoch): array
    {
        $tokens = self::tokens();
        foreach ($tokens as $key => $record) {
            if (($record['expires'] ?? 0) <= time()) {
                unset($tokens[$key]);
            }
        }
        if (count($tokens) >= 500) {
            throw new \RuntimeException('Too many active credentials; revoke an unused credential.');
        }
        $id = bin2hex(random_bytes(12));
        $token = 'thm_' . bin2hex(random_bytes(32));
        $principal = $principal ?? 'mcp_' . bin2hex(random_bytes(24));
        if (!preg_match('/^mcp_[a-f0-9]{48}$/D', $principal)) {
            throw new \InvalidArgumentException('Invalid purchaser identity.');
        }
        $epoch = self::freshEpoch($principal);
        if ($expectedEpoch !== null && $expectedEpoch !== $epoch) { throw new \RuntimeException('Authorization has been revoked; request new consent.'); }
        $expires = time() + max(60, min($ttl, 86400));
        $tokens[$id] = [
            'hash' => hash('sha256', $token), 'label' => substr(sanitize_text_field($label), 0, 100),
            'principal' => $principal, 'expires' => $expires, 'scope' => 'shop:purchase', 'epoch' => $epoch,
        ];
        if (!update_option(self::TOKENS, $tokens, false)) {
            throw new \RuntimeException('Credential storage could not save the token; retry.');
        }
        return ['token' => $token, 'id' => $id, 'principal' => $principal, 'expires' => $expires];
    }

    public static function authenticate(string $authorization): ?string
    {
        if (!preg_match('/^Bearer (thm_[a-f0-9]{64})$/iD', $authorization, $matches)) {
            return null;
        }
        $hash = hash('sha256', $matches[1]);
        foreach (self::tokens() as $record) {
            if (is_array($record) && ($record['expires'] ?? 0) > time()
                && ($record['scope'] ?? '') === 'shop:purchase'
                && hash_equals((string) ($record['hash'] ?? ''), $hash)) {
                $principal = (string) ($record['principal'] ?? '');
                return preg_match('/^mcp_[a-f0-9]{48}$/D', $principal) && (int)($record['epoch'] ?? 0) === self::epoch($principal) ? $principal : null;
            }
        }
        return null;
    }

    public static function tokens(): array
    {
        return (array) get_option(self::TOKENS, []);
    }

    public static function revoke(string $id): void
    {
        self::withLock(static function () use ($id): array {
            $tokens = self::tokens();
            if (!array_key_exists($id, $tokens)) {
                return [];
            }
            unset($tokens[$id]);
            if (!update_option(self::TOKENS, $tokens, false)) {
                throw new \RuntimeException('Credential storage could not revoke the token; retry.');
            }
            return [];
        });
    }

    public static function epoch(string $principal): int
    {
        return (int)get_option('_thm_epoch_' . hash('sha256', $principal), 0);
    }

    /** Read after taking the credential lock, discarding both positive and negative WP caches. */
    private static function freshEpoch(string $principal): int
    {
        wp_cache_delete('_thm_epoch_' . hash('sha256', $principal), 'options');
        wp_cache_delete('notoptions', 'options');
        return self::epoch($principal);
    }

    public static function revokePrincipal(string $principal): void
    {
        self::withLock(static function () use ($principal): array {
            $key = '_thm_epoch_' . hash('sha256', $principal);
            $epoch = self::freshEpoch($principal) + 1;
            if (!update_option($key, $epoch, false)) { throw new \RuntimeException('Could not revoke authorization.'); }
            $tokens = self::tokens();
            foreach ($tokens as $id => $record) { if (($record['principal'] ?? '') === $principal) { unset($tokens[$id]); } }
            if (!update_option(self::TOKENS, $tokens, false) && self::tokens() !== $tokens) { throw new \RuntimeException('Credential cleanup failed.'); }
            return [];
        });
    }

    /** Serialize issue/revoke so concurrent issuance cannot resurrect a revoked credential. */
    private static function withLock(callable $work): array
    {
        global $wpdb;
        $name = 'tmcp_credentials_' . substr(hash('sha256', $wpdb->options), 0, 24);
        if ((int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 2)', $name)) !== 1) {
            throw new \RuntimeException('Credential storage is busy; retry.');
        }
        try {
            // Clear the local cache after acquiring: another request may have changed the map.
            wp_cache_delete(self::TOKENS, 'options');
            return $work();
        } finally {
            // Connection ownership prevents lease stealing and releases on process/connection death.
            $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $name));
        }
    }

    /** Fixed-window atomic limiter using a unique options row; no raw IP or credential stored. */
    public static function allow(string $key, int $limit = 120): bool
    {
        global $wpdb;
        $bucket = (string) intdiv(time(), 60);
        $name = '_thm_rate_' . $bucket . '_' . hash('sha256', $key);
        if (add_option($name, 1, '', false)) {
            // Opportunistic bounded cleanup; rate data never enters the autoload set.
            if (random_int(1, 100) === 1) {
                $older = '_thm_rate_' . (string) (intdiv(time(), 60) - 3) . '_';
                $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->options} WHERE option_name LIKE %s AND option_name < %s", $wpdb->esc_like('_thm_rate_') . '%', $older));
            }
            return true;
        }
        return $wpdb->query($wpdb->prepare(
            "UPDATE {$wpdb->options} SET option_value = CAST(option_value AS UNSIGNED) + 1 WHERE option_name = %s AND CAST(option_value AS UNSIGNED) < %d",
            $name, $limit
        )) === 1;
    }
}
