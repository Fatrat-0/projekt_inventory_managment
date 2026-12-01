<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

class InventoryReadSnapshot
{
    /** One repeatable, non-locking read view for related summary queries; never changes a writer's transaction. */
    public static function run(callable $read): mixed
    {
        if (DB::transactionLevel() > 0) return $read();
        if (DB::getDriverName() === 'mysql') DB::statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
        return DB::transaction($read);
    }
}
