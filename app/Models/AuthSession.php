<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class AuthSession extends Model
{
    public $incrementing=false;
    protected $keyType='string';
    public $timestamps=false;
    protected $guarded=[];
    protected $hidden=['binding_digest','access_version','mfa_version','mfa_policy'];

    protected function casts(): array
    {
        return array_fill_keys(['login_at','authenticated_at','mfa_at','last_seen_at','last_activity_at','expires_at','revoked_at'],'immutable_datetime')
            + ['access_version'=>'integer','mfa_version'=>'integer'];
    }
}
