<?php

namespace App\Support;

use App\Rules\PasswordValue;

final class PasswordPolicy
{
    public const MIN = 15;
    public const MAX = 1024;

    public static function rules(bool $confirmed = true): array
    {
        return ['bail', 'required', 'string', new PasswordValue(true), ...($confirmed ? ['confirmed'] : [])];
    }

    public static function existingRules(?string $verification = null): array
    {
        return ['bail', 'required', 'string', new PasswordValue(false), ...($verification ? [$verification] : [])];
    }

    public static function client(): array
    {
        return ['min' => self::MIN, 'max' => self::MAX];
    }

    public static function secretQuestion(string $label): \Symfony\Component\Console\Question\Question
    {
        return (new \Symfony\Component\Console\Question\Question($label))->setHidden(true)->setHiddenFallback(false)->setTrimmable(false);
    }
}
