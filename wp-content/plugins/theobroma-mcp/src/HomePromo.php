<?php
declare(strict_types=1);
namespace Theobroma\Mcp;

/** Storefront invitation, visible only where the shopping endpoint is actually enabled. */
final class HomePromo
{
    public static function boot(): void
    {
        add_action('theobroma_mcp_home_promo', [self::class,'render']);
        add_action('wp_enqueue_scripts', static function(): void {
            if(!is_front_page() || !GuestAccess::enabled())return;
            $url=set_url_scheme(plugin_dir_url(THEOBROMA_MCP_DIR.'/theobroma-mcp.php'),'https');
            wp_enqueue_style('theobroma-mcp-home',$url.'assets/home-promo.css',['theobroma-style'],(string)filemtime(THEOBROMA_MCP_DIR.'/assets/home-promo.css'));
            wp_enqueue_script('theobroma-mcp-home',$url.'assets/home-promo.js',[],(string)filemtime(THEOBROMA_MCP_DIR.'/assets/home-promo.js'),['strategy'=>'defer','in_footer'=>true]);
        });
    }
    public static function render(): void
    {
        if(!is_front_page() || !GuestAccess::enabled())return;
        $endpoint=set_url_scheme(home_url('/mcp'),'https');
        ?>
        <section class="mcp-promo" id="theobroma-mcp-promo" aria-labelledby="mcp-promo-title">
            <div class="mcp-promo__panel">
                <h2 id="mcp-promo-title">Theobroma в вашем <em>ИИ-ассистенте</em></h2>
                <div class="mcp-promo__copy">
                    <p class="mcp-promo__intro">Поручите выбор шоколада своему ИИ-ассистенту. Он подберёт вкусы, соберёт корзину и подготовит заказ с доставкой. Вам останется перейти по ссылке и оплатить.</p>
                    <details class="mcp-promo__instructions">
                        <summary>Как подключить <svg viewBox="0 0 16 16" width="16" height="16" aria-hidden="true"><path d="m4 6 4 4 4-4" fill="none" stroke="currentColor" stroke-width="1.25"/></svg></summary>
                        <div class="mcp-promo__steps">
                            <ol>
                                <li>В настройках ИИ-ассистента с поддержкой MCP добавьте новый сервер.</li>
                                <li>Вставьте адрес выше. Выберите HTTP и «Без авторизации» (No authentication).</li>
                                <li>Напишите, какой шоколад хотите, укажите бюджет и город доставки.</li>
                            </ol>
                            <p>Регистрация в магазине не нужна. Ассистент уточнит детали и пришлёт ссылку на оплату заказа.</p>
                        </div>
                    </details>
                </div>
                <div class="mcp-promo__connect">
                    <div class="mcp-promo__address">
                        <p class="mcp-promo__caption">Адрес MCP-сервера</p>
                        <code data-mcp-address><?php echo esc_html($endpoint); ?></code>
                        <button class="mcp-promo__button" type="button" data-mcp-copy>Скопировать адрес</button>
                        <span class="mcp-promo__status" data-mcp-copy-status role="status" aria-live="polite"></span>
                    </div>

                </div>
            </div>
        </section>
        <?php
    }
}
