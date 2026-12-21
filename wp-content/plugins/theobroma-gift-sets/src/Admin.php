<?php
declare(strict_types=1);
namespace Theobroma\GiftSets;
final class Admin {
    public static function boot(): void {
        add_action('add_meta_boxes_product',static function(){add_meta_box('theobroma-gift-set','Состав подарочного набора',[self::class,'render'],'product','normal','default');});
        add_action('save_post_product',[self::class,'save'],30);
        add_action('admin_notices',static function(){if(get_transient('tgs_error_'.get_current_user_id())){echo '<div class="notice notice-error"><p>'.esc_html(get_transient('tgs_error_'.get_current_user_id())).'</p></div>';delete_transient('tgs_error_'.get_current_user_id());}});
    }
    public static function render($post): void {
        $c=Model::config((int)$post->ID);wp_nonce_field('tgs_save','tgs_nonce');
        echo '<p><label><input type="checkbox" name="tgs[enabled]" value="1" '.checked(!empty($c),true,false).'> Покупатель может выбирать шоколад в наборе</label></p>';
        echo '<p>Цена набора задаётся в обычном поле цены товара. Доплата ниже — за одну выбранную плитку или батончик. Вес с коробкой заполните во вкладке «Доставка»; до этого боевой расчёт доставки недоступен.</p>';
        foreach(['100'=>'Плитки по 100 г','30'=>'Батончики по 30 г'] as $g=>$title){$group=$c['groups'][$g]??['slots'=>0,'allowed'=>[]];
            echo '<h3>'.esc_html($title).'</h3><label>Количество мест <input type="number" min="0" max="10" name="tgs[groups]['.$g.'][slots]" value="'.esc_attr((string)$group['slots']).'"></label><table class="widefat striped"><thead><tr><th>Разрешён</th><th>Шоколад</th><th>В рекомендуемом составе, шт.</th><th>Доплата, ₽</th></tr></thead><tbody>';
            foreach(Model::candidates((string)$g) as $p){$a=$group['allowed'][$p->get_id()]??[];$name='tgs[groups]['.$g.'][allowed]['.$p->get_id().']';
                echo '<tr><td><input aria-label="Разрешить вкус" type="checkbox" name="'.$name.'[on]" value="1" '.checked(isset($group['allowed'][$p->get_id()]),true,false).'></td><td>'.esc_html(Model::title($p)).(!$p->is_in_stock()?' — нет в наличии':'').'</td><td><input aria-label="Количество по умолчанию" type="number" min="0" max="10" name="'.$name.'[default]" value="'.esc_attr((string)($a['default']??0)).'"></td><td><input aria-label="Доплата" type="number" step="0.01" min="0" max="9999" name="'.$name.'[extra]" value="'.esc_attr((string)($a['extra']??0)).'"></td></tr>';
            }echo '</tbody></table>';
        }
        echo '<p>Если рекомендованный вкус закончится, покупателю предложится доступная замена из разрешённых. Рекомендуемое количество по каждой группе должно совпадать с числом мест.</p>';
    }
    public static function save(int $id): void {
        if(!isset($_POST['tgs_nonce'])||!wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['tgs_nonce'])),'tgs_save')||!current_user_can('edit_post',$id)||wp_is_post_revision($id)||defined('DOING_AUTOSAVE')&&DOING_AUTOSAVE)return;
        $raw=isset($_POST['tgs'])&&is_array($_POST['tgs'])?wp_unslash($_POST['tgs']):[];
        if(empty($raw['enabled'])){update_post_meta($id,'_tgs_config',['enabled'=>false]);update_post_meta($id,'_tgs_enabled','no');return;}
        try{if(!wc_get_product($id)?->is_type('simple'))throw new \Exception('Выбор состава доступен для простых товаров.');$c=['enabled'=>true,'groups'=>[]];$total=0;
            foreach(['100','30'] as $g){$group=$raw['groups'][$g]??[];$slots=filter_var($group['slots']??0,FILTER_VALIDATE_INT,['options'=>['min_range'=>0,'max_range'=>10]]);if($slots===false)throw new \Exception('Количество мест должно быть от 0 до 10.');if(!$slots)continue;$allowed=[];$count=0;
                foreach(Model::candidates($g) as $p){$a=$group['allowed'][$p->get_id()]??[];if(empty($a['on']))continue;
                    $default=filter_var($a['default']??0,FILTER_VALIDATE_INT,['options'=>['min_range'=>0,'max_range'=>$slots]]);$extra=wc_format_decimal($a['extra']??0,2);
                    if($default===false||!is_numeric($extra)||(float)$extra<0||(float)$extra>9999)throw new \Exception('Проверьте количество по умолчанию и доплаты.');
                    $allowed[$p->get_id()]=['default'=>$default,'extra'=>$extra];$count+=$default;
                }if(!$allowed||$count!==$slots)throw new \Exception('Настройки состава не сохранены: рекомендуемое количество должно совпадать с числом мест в каждой группе.');
                $c['groups'][$g]=['slots'=>$slots,'allowed'=>$allowed];$total+=$slots;
            }if(!$total)throw new \Exception('Укажите хотя бы одно место для шоколада.');
            update_post_meta($id,'_tgs_config',$c);update_post_meta($id,'_tgs_enabled','yes');
        }catch(\Throwable $e){set_transient('tgs_error_'.get_current_user_id(),$e->getMessage(),60);}
    }
}
