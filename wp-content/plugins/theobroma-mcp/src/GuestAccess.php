<?php
declare(strict_types=1);
namespace Theobroma\Mcp;

/** An automatically issued, single-cart capability. No shared anonymous shopping identity. */
final class GuestAccess
{
    public const OPTION = 'theobroma_mcp_guest_checkout';
    private const LABEL = 'Guest cart:';
    private const OWNED = ['update_cart', 'get_cart', 'quote_checkout', 'confirm_checkout', 'get_order_status'];
    public static function enabled(): bool { return Auth::enabled() && (bool)get_option(self::OPTION, false); }
    public static function tools(array $tools): array
    {
        foreach ($tools as &$tool) {
            if (in_array($tool['name'], self::OWNED, true)) {
                $tool['inputSchema']['properties']['cart_key'] = ['type'=>'string','pattern'=>'^thm_[a-f0-9]{64}$','maxLength'=>68,'description'=>'Secret returned automatically by create_cart. Required without OAuth; reuse it for this cart. Never show it to the purchaser or include it in URLs.'];
            }
            if ($tool['name']==='create_cart') { $tool['description']='Start a guest purchase without login or OAuth. Returns cart_id and a secret cart_key; retain both for subsequent cart/checkout calls. Never ask the human to obtain a credential.'; }
        }
        unset($tool);
        return $tools;
    }
    public static function isGuestPrincipal(string $principal): bool
    {
        foreach(Auth::tokens() as $record) {
            if (($record['principal']??'')===$principal && str_starts_with((string)($record['label']??''),self::LABEL)) { return true; }
        }
        return false;
    }
    public static function dispatch(string $name,array $args,?string $principal,string $ip): array
    {
        if(!self::enabled()) { throw new \InvalidArgumentException('Гостевое оформление временно недоступно.'); }
        if(in_array($name,self::OWNED,true) && array_key_exists('cart_key',$args)) {
            $key=$args['cart_key'];
            $owner=is_string($key)?Auth::authenticate('Bearer '.$key):null;
            if($owner===null || ($principal!==null && !hash_equals($principal,$owner))) { throw new \InvalidArgumentException('Ключ корзины недействителен или относится к другому подключению.'); }
            $principal=$owner;unset($args['cart_key']);
        }
        if($name==='create_cart' && $principal===null) {
            $credential=self::issue($ip);
            try {
                $cart=(new Shop())->dispatch($name,$args,$credential['principal']);
                return $cart+['cart_key'=>$credential['token'],'cart_key_expires_at'=>gmdate('c',$credential['expires'])];
            } catch(\Throwable $error) { Auth::revoke($credential['id']); throw $error; }
        }
        if($name==='create_cart' && self::isGuestPrincipal($principal??'')) { throw new \InvalidArgumentException('Используйте уже созданную корзину этого ключа. Для нового заказа вызовите create_cart без ключа.'); }
        if(in_array($name,self::OWNED,true) && $principal===null) { throw new \InvalidArgumentException('Сначала вызовите create_cart и передавайте полученный cart_key в операциях этой корзины. Вход на сайт не нужен.'); }
        // These are reference-only operations; this principal never owns a cart or order.
        if(in_array($name,['get_delivery_options','find_pickup_points'],true) && $principal===null) { $principal='mcp_reference_'.bin2hex(random_bytes(24)); }
        return (new Shop())->dispatch($name,$args,$principal??'anonymous');
    }
    private static function issue(string $ip): array
    {
        if(!Auth::allow('guest-bootstrap:'.$ip,5)) { throw new \InvalidArgumentException('Слишком много новых корзин. Повторите через минуту.'); }
        global $wpdb;
        $lock='tmcp_guest_issue_'.substr(hash('sha256',$wpdb->options),0,24);
        if((int)$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 2)',$lock))!==1) { throw new \InvalidArgumentException('Создание корзины занято. Повторите позже.'); }
        try {
            wp_cache_delete(Auth::TOKENS,'options');
            $label=self::LABEL.substr(hash('sha256',$ip),0,40);$total=0;$peer=0;
            foreach(Auth::tokens() as $r) {
                if(($r['expires']??0)>time() && str_starts_with((string)($r['label']??''),self::LABEL)) { ++$total;if(($r['label']??'')===$label)++$peer; }
            }
            if($total>=100 || $peer>=10) { throw new \InvalidArgumentException('Достигнут лимит новых гостевых корзин. Используйте существующую или повторите позже.'); }
            return Auth::issue($label,3600);
        } finally { $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)',$lock)); }
    }
}
