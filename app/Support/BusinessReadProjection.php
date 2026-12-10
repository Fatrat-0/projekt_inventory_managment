<?php

namespace App\Support;

use App\Models\{Partner, Product, User};
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Pagination\AbstractPaginator;

/** Final server projection for views/JSON; query scopes and allowed sorts are applied earlier. */
final class BusinessReadProjection
{
    private const MONEY = ['price', 'stock_value', 'issue_value', 'total_value', 'unit_price', 'total_stock_value'];
    private const CONTACTS = ['email', 'phone', 'contact_name', 'country', 'postal_code', 'city', 'street_address', 'notes'];

    public static function data(mixed $value, BusinessReadAccess $access): mixed
    {
        // Admin has no field projection; repeatedly cloning complete view data only adds work.
        if ($access->admin()) return $value;
        if ($value instanceof Model) {
            $copy = clone $value;
            if (!$access->values()) foreach (self::MONEY as $key) $copy->offsetUnset($key);
            if ($copy instanceof Partner && !$access->contacts()) foreach (self::CONTACTS as $key) $copy->offsetUnset($key);
            if ($copy instanceof User && !$access->admin() && $copy->getKey() !== $access->actor->getKey()) foreach (['email', 'password', 'remember_token'] as $key) $copy->offsetUnset($key);
            $attributes = $copy->getAttributes();
            foreach ($attributes as $key => $attribute) if (is_array($attribute)) $attributes[$key] = self::data($attribute, $access);
            $copy->setRawAttributes($attributes, true);
            foreach ($value->getRelations() as $key => $relation) $copy->setRelation($key, self::data($relation, $access));
            return $copy;
        }
        if ($value instanceof AbstractPaginator) {
            $copy = clone $value;
            return $copy->setCollection($value->getCollection()->map(fn ($row) => self::data($row, $access)));
        }
        if ($value instanceof Collection) return $value->map(fn ($row) => self::data($row, $access));
        if (is_array($value)) {
            if (!$access->values()) foreach (self::MONEY as $key) unset($value[$key]);
            if (!$access->contacts() && isset($value['type']) && in_array($value['type'], ['customer', 'supplier', 'both'], true)) foreach (self::CONTACTS as $key) unset($value[$key]);
            foreach ($value as $key => $row) $value[$key] = self::data($row, $access);
        }
        return $value;
    }
}
