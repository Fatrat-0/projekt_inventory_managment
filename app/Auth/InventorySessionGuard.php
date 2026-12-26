<?php

namespace App\Auth;

use Illuminate\Auth\SessionGuard;
use Illuminate\Contracts\Auth\Authenticatable;

/** Ordinary Laravel session authentication, without persistent recaller authentication. */
final class InventorySessionGuard extends SessionGuard
{
    protected function recaller() { return null; }

    public function login(Authenticatable $user, $remember=false)
    {
        parent::login($user,false);
    }
}
