<?php
declare(strict_types=1);
namespace App;
final class PreferredOffer
{
    public const FIELDS = ['price','old_price','wholesale_price','currency','price_rrc_uah','discount_amount','discount_percent','discount_from','discount_to','ecotax','quantity','balance','available','min_quantity','warehouse','available_for_order','available_date','available_now_text','available_later_text'];
    public static function installView(): void {
        $select=[];
        foreach (DB::fetchAll('SHOW COLUMNS FROM products') as $c) {
            $name=$c['Field'];
            $select[] = in_array($name,self::FIELDS,true)
                ? "CASE WHEN p.preferred_offer_id IS NULL THEN p.`$name` ELSE ".($name==='available'?'COALESCE(o.available,0)':"o.`$name`")." END AS `$name`"
                : "p.`$name`";
        }
        $select[]='o.supplier_id AS preferred_supplier_id';
        DB::q('CREATE OR REPLACE VIEW effective_products AS SELECT '.implode(',',$select).' FROM products p LEFT JOIN products o ON o.id=p.preferred_offer_id AND o.is_deleted=0');
    }
}
