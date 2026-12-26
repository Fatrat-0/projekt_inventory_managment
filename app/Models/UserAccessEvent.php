<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserAccessEvent extends Model
{
    public $timestamps = false;

    protected $fillable = ['actor_id', 'action', 'changes', 'occurred_at'];

    public const LABELS = [
        'sessions_revoked' => 'Munkamenetek visszavonása',
        'mfa_throttled' => 'Hitelesítési próbálkozási korlát elérve',
        'mfa_enabled' => 'Kétlépcsős hitelesítés bekapcsolva',
        'mfa_disabled' => 'Kétlépcsős hitelesítés kikapcsolva',
        'mfa_replaced' => 'Hitelesítő alkalmazás lecserélve',
        'mfa_recovery_used' => 'Egyszer használatos helyreállítási kód felhasználva',
        'mfa_codes_regenerated' => 'Új helyreállítási kódok készültek',
        'mfa_admin_recovery' => 'Ellenőrzött hitelesítő-helyreállítás és hozzáférés-visszavonás',
        'mfa_delivery_failed' => 'Kétlépcsős hitelesítési értesítés átadása sikertelen',
        'recovery_requested' => 'Nyilvános hozzáférés-helyreállítási igénylés',
        'account_delivery' => 'Fiókbiztonsági levél átadási állapota',
        'account_invite' => 'E-mailes fiókaktiválás',
        'account_forced_password' => 'Kikényszerített jelszócsere befejezése',
        'account_verify' => 'E-mail-cím igazolása',
        'account_email_change' => 'Új e-mail-cím igazolása',
        'email_change_requested' => 'E-mail-módosítás kezdeményezése',
        'force_password' => 'Jelszóváltoztatás kikényszerítése',
        'password_changed' => 'Saját jelszó módosítása és korábbi hozzáférések visszavonása',
        'account_password_reset' => 'Jelszó-visszaállítás és korábbi hozzáférések visszavonása',
        'created' => 'Fiók létrehozása',
        'updated' => 'Fiók módosítása',
        'deactivated' => 'Inaktiválás',
        'reactivated' => 'Újraaktiválás',
        'password_link' => 'Jelszóbeállítás kezdeményezése',
    ];

    protected function casts(): array
    {
        return ['changes' => 'array', 'occurred_at' => 'immutable_datetime'];
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    public function actorLabel(): string
    {
        if($this->action==='sessions_revoked'&&($this->changes['source']??null)==='system') return 'Végrehajtotta: Rendszer';
        if ($this->action === 'mfa_admin_recovery' && ($this->changes['server_operator'] ?? false)) return 'Ellenőrzött szerverüzemeltetői vészhelyreállítás';
        if (in_array($this->action, ['mfa_delivery_failed', 'mfa_throttled'], true)) return 'Rögzítette: Rendszer';
        if ($this->action === 'recovery_requested') return 'Kezdeményezte: Nem hitelesített kérelmező';
        if ($this->action === 'account_delivery') return 'Végrehajtotta: Rendszer';
        if (in_array($this->action, ['account_invite', 'account_verify', 'account_email_change', 'account_forced_password', 'account_password_reset'], true)) {
            return 'Megerősítette a célfiók birtokosa: '.($this->actor?->name ?? 'Megőrzött fiók');
        }
        return 'Rögzítette '.($this->actor?->name ?? 'Megőrzött fiók');
    }
}
