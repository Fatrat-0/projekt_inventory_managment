<?php

namespace App\Auth;

use Illuminate\Auth\EloquentUserProvider;
use Illuminate\Contracts\Auth\Authenticatable;

final class InventoryUserProvider extends EloquentUserProvider
{
    public function rehashPasswordIfRequired(Authenticatable $user, #[\SensitiveParameter] array $credentials, bool $force = false)
    {
        // A legacy bcrypt match cannot authenticate any suffix beyond byte 72.
        // Keep that hash until an explicit password change chooses the complete new secret.
        if (str_starts_with($user->getAuthPassword(), '$2') && strlen($credentials['password']) > 72) return;
        parent::rehashPasswordIfRequired($user, $credentials, $force);
    }
}
