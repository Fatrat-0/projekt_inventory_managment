<?php

namespace App\Support;

/** Shared classification of booked inventory movement rows. Never infers an origin from free text. */
final class MovementFlow
{
    public static function sql(string $alias=''): string
    {
        $p=$alias===''?'':$alias.'.';
        return "CASE WHEN {$p}scrap_of_id IS NOT NULL THEN 'scrap' WHEN {$p}return_of_id IS NOT NULL THEN CASE WHEN {$p}type = 'in' THEN 'return_in' ELSE 'return_out' END WHEN {$p}shipment_transit_item_id IS NOT NULL THEN 'internal_out' WHEN {$p}shipment_receipt_item_id IS NOT NULL THEN 'internal_in' WHEN {$p}type = 'in' THEN 'external_in' ELSE 'external_out' END";
    }

    public static function partnerSql(string $alias): string
    {
        // Current returns copy partner_id. Legacy omissions can use only a valid original manual row.
        return "COALESCE({$alias}.partner_id, (SELECT origin.partner_id FROM inventory_movements origin WHERE origin.id = {$alias}.return_of_id AND origin.warehouse_id = {$alias}.warehouse_id AND origin.product_id = {$alias}.product_id AND origin.type <> {$alias}.type AND origin.return_of_id IS NULL AND origin.scrap_of_id IS NULL AND origin.shipment_transit_item_id IS NULL AND origin.shipment_receipt_item_id IS NULL))";
    }
}
