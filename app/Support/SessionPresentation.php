<?php

namespace App\Support;

final class SessionPresentation
{
    /** One display contract for initial HTML and subsequent JSON state updates. */
    public static function dateTime(\DateTimeInterface|int|string|null $value): string
    {
        if ($value === null || $value === '') return 'Nem ismert';
        $time = is_int($value)
            ? \Illuminate\Support\Carbon::createFromTimestamp($value)
            : \Illuminate\Support\Carbon::parse($value);
        return $time->timezone(config('app.timezone'))->format('Y.m.d. H:i');
    }

    /** Presentation only: use the effective deadline already decided by SessionTimeouts. */
    public static function deadlines(array $deadlines): array
    {
        $reason = $deadlines['effective'] <= 0 ? 'Nem állapítható meg.' : match (true) {
            $deadlines['effective'] === $deadlines['absolute'] && $deadlines['absolute'] <= $deadlines['idle']
                => 'A maximális munkamenet-élettartam elérése miatt.',
            $deadlines['effective'] === $deadlines['idle'] => 'Inaktivitás miatt.',
            default => 'A munkamenet technikai élettartamának lejárta miatt.',
        };
        $text = [];
        foreach (['idle', 'absolute', 'effective'] as $field) {
            $text[$field] = $deadlines[$field] > 0 ? self::dateTime($deadlines[$field]) : 'Nem állapítható meg';
        }
        return [...$text, 'reason' => $reason];
    }

    public static function duration(int $seconds): string
    {
        $minutes = intdiv(max(0, $seconds), 60);
        $hours = intdiv($minutes, 60);
        $remainder = $minutes % 60;
        return implode(' ', array_filter([$hours ? $hours.' óra' : null, $remainder || !$hours ? $remainder.' perc' : null]));
    }

    public static function method(string $method): string
    {
        return match($method){'password'=>'Jelszóval hitelesítve','password_totp'=>'Kétlépcsős hitelesítéssel',
            'password_recovery'=>'Helyreállítási kóddal hitelesítve',default=>'Ismeretlen hitelesítési mód'};
    }
    public static function device(string $device): string
    {
        return match($device){'desktop'=>'Számítógép','mobile'=>'Mobiltelefon','tablet'=>'Táblagép',default=>'Ismeretlen eszköz'};
    }
    public static function icon(string $device): string { return in_array($device,['mobile','tablet'],true)?'phone':'monitor'; }
}
