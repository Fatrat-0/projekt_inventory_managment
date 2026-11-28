<?php

namespace App\Support;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

class PartnerListContext
{
    public static function token(mixed $token): string { return is_string($token) && strlen($token) <= 4096 ? $token : ''; }
    public static function encode(array $filters): string { return Crypt::encryptString(json_encode($filters, JSON_THROW_ON_ERROR)); }

    public static function url(mixed $token, array $except = []): string
    {
        $filters = [];
        try {
            $data = json_decode(Crypt::decryptString(self::token($token)), true);
            if (is_array($data)) foreach (['search', 'partner_id', 'type', 'contact', 'status', 'sort_by', 'sort_dir', 'then_by', 'then_dir', 'per_page', 'page'] as $key) {
                if (isset($data[$key]) && is_scalar($data[$key])) $filters[$key] = $data[$key];
            }
        } catch (DecryptException $e) {}
        return route('partners.index', array_diff_key($filters, array_fill_keys($except, true)));
    }
}
