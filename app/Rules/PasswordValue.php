<?php

namespace App\Rules;

use App\Support\{PasswordPolicy, PasswordBlocklist};
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

final class PasswordValue implements ValidationRule
{
    public function __construct(private bool $newPassword = true) {}

    public function validate(string $attribute, #[\SensitiveParameter] mixed $value, Closure $fail): void
    {
        if (!is_string($value) || !mb_check_encoding($value, 'UTF-8')) { $fail('A jelszót érvényes szövegként add meg.'); return; }
        $length = mb_strlen($value, 'UTF-8');
        if ($length > PasswordPolicy::MAX) { $fail('A jelszó legfeljebb '.PasswordPolicy::MAX.' karakterből állhat.'); return; }
        if (!$this->newPassword) return;
        if ($length < PasswordPolicy::MIN) { $fail('A jelszó legalább '.PasswordPolicy::MIN.' karakterből álljon.'); return; }
        try {
            if (app(PasswordBlocklist::class)->rejects($value)) $fail('Ez a jelszó túl gyakori vagy ismerten gyenge. Válassz másik, egyedi jelszót vagy hosszú jelmondatot.');
        } catch (\RuntimeException) {
            $fail('A jelszóellenőrzés jelenleg nem érhető el. Próbáld később, vagy kérj segítséget a rendszergazdától.');
        }
    }
}
