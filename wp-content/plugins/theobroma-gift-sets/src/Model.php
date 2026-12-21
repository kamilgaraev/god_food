<?php
declare(strict_types=1);
namespace Theobroma\GiftSets;
final class Model {
    public static function config(int $id): array {
        $c = get_post_meta($id, '_tgs_config', true);
        return is_array($c) && !empty($c['enabled']) ? $c : [];
    }
    public static function description(\WC_Product $p): string {
        $sub=trim(wp_strip_all_tags($p->get_short_description()));
        return $sub!==''&&str_contains(mb_strtolower($p->get_name()),mb_strtolower($sub))?'':$sub;
    }
    public static function title(\WC_Product $p): string {
        $sub = self::description($p);
        return $p->get_name() . ($sub !== '' ? ' — ' . $sub : '');
    }
    public static function candidates(string $g): array {
        return wc_get_products(['status'=>'publish','type'=>'simple','limit'=>-1,'category'=>['chocolate-'.$g.'g'],'orderby'=>'menu_order','order'=>'ASC']);
    }
    public static function defaults(array $c): array {
        $out=[];
        foreach ($c['groups'] as $g=>$group) {
            $left=(int)$group['slots'];
            foreach ($group['allowed'] as $id=>$a) {
                $p=wc_get_product((int)$id);
                if (!$p || !$p->is_purchasable() || !$p->is_in_stock()) {continue;}
                $q=min($left,max(0,(int)($a['default']??0)));
                if ($p->managing_stock()) {$q=min($q,max(0,(int)$p->get_stock_quantity()));}
                if ($q) {$out[(int)$id]=$q;$left-=$q;}
            }
            foreach ($group['allowed'] as $id=>$a) {
                if (!$left) {break;}
                $p=wc_get_product((int)$id);
                if (!$p || !$p->is_purchasable() || !$p->is_in_stock()) {continue;}
                $q=$left;
                if ($p->managing_stock()) {$q=min($q,max(0,(int)$p->get_stock_quantity()-($out[$id]??0)));}
                if ($q) {$out[(int)$id]=($out[(int)$id]??0)+$q;$left-=$q;}
            }
        }
        ksort($out,SORT_NUMERIC);return $out;
    }
    public static function validate(int $id, mixed $raw, int $quantity=1, string $exclude=''): array {
        $c=self::config($id);$parent=wc_get_product($id);
        if (!$c || !$parent || !$parent->is_type('simple') || $parent->get_price('edit')==='') {throw new \InvalidArgumentException('Для этого набора пока уточняется цена.');}
        if ($quantity<1 || $quantity>999) {throw new \InvalidArgumentException('Укажите количество наборов от 1 до 999.');}
        if ($raw===null) {$raw=self::defaults($c);}
        if (is_string($raw)) {
            if (strlen($raw)>10000) {throw new \InvalidArgumentException('Некорректный состав набора.');}
            try {$raw=json_decode($raw,true,32,JSON_THROW_ON_ERROR);}catch(\Throwable){throw new \InvalidArgumentException('Не удалось прочитать состав набора.');}
        }
        if (!is_array($raw) || count($raw)>40) {throw new \InvalidArgumentException('Некорректный состав набора.');}
        $allowed=[];$counts=[];$selection=[];$extra=0.0;
        foreach ($c['groups'] as $g=>$group) { $counts[$g]=0;foreach($group['allowed'] as $pid=>$a){$allowed[(int)$pid]=[$g,$a];} }
        foreach ($raw as $pid=>$qty) {
            if (!ctype_digit((string)$pid) || !isset($allowed[(int)$pid]) || (!is_int($qty)&&!(is_string($qty)&&ctype_digit($qty))) || (int)$qty<0 || (int)$qty>10) {throw new \InvalidArgumentException('В наборе выбран недопустимый вкус или количество.');}
            if (!(int)$qty) {continue;}
            $pid=(int)$pid;[$g,$a]=$allowed[$pid];$p=wc_get_product($pid);
            if (!$p || !has_term('chocolate-'.$g.'g','product_cat',$pid) || !$p->is_purchasable() || !$p->is_in_stock()) {throw new \InvalidArgumentException('Сейчас недоступен: '.($p?self::title($p):'выбранный шоколад'));}
            $selection[$pid]=(int)$qty;$counts[$g]+=(int)$qty;$extra+=(float)($a['extra']??0)*(int)$qty;
        }
        foreach($c['groups'] as $g=>$group){if($counts[$g]!=(int)$group['slots']){throw new \InvalidArgumentException('Выберите ровно '.(int)$group['slots'].' шт. шоколада по '.$g.' г.');}}
        $demand=[];
        if (function_exists('WC')&&WC()->cart) {foreach(WC()->cart->get_cart() as $key=>$item){
            if($key===$exclude || ($exclude!==''&&($item['_tgs_parent']??'')===$exclude) || isset($item['tgs_selection'])){continue;}
            $pid=(int)$item['product_id'];$demand[$pid]=($demand[$pid]??0)+(int)$item['quantity'];
        }}
        foreach($selection as $pid=>$qty){$p=wc_get_product($pid);$need=($demand[$pid]??0)+$qty*$quantity;
            if($p->managing_stock() && !$p->has_enough_stock($need)){throw new \InvalidArgumentException('Не хватает шоколада: '.self::title($p).'. Уменьшите количество наборов или замените вкус.');}
        }
        ksort($selection,SORT_NUMERIC);
        return ['selection'=>$selection,'price'=>(float)$parent->get_price('edit')+$extra];
    }
    public static function summary(array $selection): string {
        $s=[];foreach($selection as $id=>$q){$p=wc_get_product((int)$id);if($p){$s[]=self::title($p).' × '.$q;}}return implode('; ',$s);
    }
}
