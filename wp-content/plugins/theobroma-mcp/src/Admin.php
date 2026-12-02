<?php
declare(strict_types=1);

namespace Theobroma\Mcp;

final class Admin
{
    public static function boot(): void
    {
        add_action('admin_init', static function (): void {
            if (($_GET['page'] ?? '') === 'theobroma-mcp' && current_user_can('manage_options')) {
                nocache_headers();
                header('Referrer-Policy: no-referrer');
            }
        });
        add_action('admin_menu', static function (): void {
            add_options_page('Theobroma MCP', 'Theobroma MCP', 'manage_options', 'theobroma-mcp', [self::class, 'render']);
        });
    }

    public static function render(): void
    {
        if (!current_user_can('manage_options')) {
            return;
        }
        $credential = null;
        $notice = '';
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            check_admin_referer('theobroma_mcp_admin');
            $action = sanitize_key((string) ($_POST['mcp_action'] ?? ''));
            if ($action === 'settings') {
                $enabled = isset($_POST['enabled']) && defined('THEOBROMA_MCP_DEV') && THEOBROMA_MCP_DEV === true;
                update_option(Auth::ENABLED, $enabled, false);
                update_option(GuestAccess::OPTION, $enabled && isset($_POST['guest_checkout']), false);
                $notice = $enabled ? 'MCP включён на DEV.' : 'MCP выключен.';
            } elseif ($action === 'issue' && Auth::enabled()) {
                try {
                    $credential = Auth::issue(sanitize_text_field(wp_unslash((string) ($_POST['label'] ?? 'Private DEV client'))));
                } catch (\RuntimeException $error) {
                    $notice = 'Достигнут лимит ключей. Отзовите неиспользуемый ключ.';
                }
            } elseif ($action === 'revoke') {
                Auth::revoke(sanitize_key((string) ($_POST['token_id'] ?? '')));
                $notice = 'Ключ отозван.';
            }
        }
        ?>
        <div class="wrap">
            <h1>Theobroma MCP — DEV</h1>
            <p>Покупательский доступ к каталогу, отдельной корзине и собственным заказам. Это не административный доступ к WordPress.</p>
            <p>Адрес сервера: <code><?php echo esc_html(set_url_scheme(home_url('/mcp'), 'https')); ?></code>. Гостевой режим: без входа, агент получает отдельный ключ корзины автоматически. OAuth остаётся дополнительным вариантом. Секреты не помещайте в адрес URL или переписку.</p>
            <?php if ($notice !== ''): ?><div class="notice notice-info"><p><?php echo esc_html($notice); ?></p></div><?php endif; ?>
            <?php if (!defined('THEOBROMA_MCP_DEV') || THEOBROMA_MCP_DEV !== true): ?>
                <div class="notice notice-warning"><p>Для DEV требуется <code>define('THEOBROMA_MCP_DEV', true);</code> в конфигурации сервера. На production не включать.</p></div>
            <?php endif; ?>
            <?php if ($credential !== null): ?>
                <div class="notice notice-warning"><p>Ключ показан один раз; срок — 1 час. Выдавайте отдельный ключ каждому тестовому покупателю/клиенту.</p>
                <p><code style="overflow-wrap:anywhere;user-select:all"><?php echo esc_html($credential['token']); ?></code></p></div>
            <?php endif; ?>
            <form method="post">
                <?php wp_nonce_field('theobroma_mcp_admin'); ?><input type="hidden" name="mcp_action" value="settings">
                <label><input type="checkbox" name="enabled" value="1" <?php checked(Auth::enabled()); ?>> Включить MCP на DEV</label>
                <p><label><input type="checkbox" name="guest_checkout" value="1" <?php checked(GuestAccess::enabled()); ?>> Гостевое оформление без входа: агент автоматически получает отдельный ключ корзины</label></p>
                <?php submit_button('Сохранить'); ?>
            </form>
            <?php if (Auth::enabled()): ?>
            <h2>Ключ для тестового клиента</h2>
            <form method="post">
                <?php wp_nonce_field('theobroma_mcp_admin'); ?><input type="hidden" name="mcp_action" value="issue">
                <label>Метка <input name="label" maxlength="100" required autocomplete="off" value="Private DEV client"></label>
                <?php submit_button('Создать отдельный ключ', 'secondary'); ?>
            </form>
            <?php endif; ?>
            <h2>Выданные ключи</h2>
            <table class="widefat striped"><thead><tr><th>Метка</th><th>Действует до</th><th>Доступ</th><th>Действие</th></tr></thead><tbody>
            <?php foreach (Auth::tokens() as $id => $record): ?>
                <tr><td><?php echo esc_html((string) ($record['label'] ?? '')); ?></td><td><?php echo esc_html(wp_date('d.m.Y H:i:s T', (int) ($record['expires'] ?? 0))); ?></td><td><code>shop:purchase</code></td><td>
                <form method="post"><?php wp_nonce_field('theobroma_mcp_admin'); ?><input type="hidden" name="mcp_action" value="revoke"><input type="hidden" name="token_id" value="<?php echo esc_attr($id); ?>"><button class="button">Отозвать</button></form>
                </td></tr>
            <?php endforeach; ?>
            </tbody></table>
        </div>
        <?php
    }
}
