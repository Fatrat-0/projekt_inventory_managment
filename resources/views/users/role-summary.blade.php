@php
    // Presentation only; authorization continues to use the existing policies and services.
    $summary = match ($role) {
        'admin' => [
            'Fő feladatok' => 'Felhasználók és hozzáférések, törzsadatok, raktári műveletek, fuvarok és globális elemzések kezelése.',
            'Raktári hozzáférés' => 'Minden raktárhoz hozzáfér, külön helyi tagság nélkül.',
            'Korlátok' => 'A fiók-, készlet-, kapacitás- és üzleti állapotfeltételeket az adminisztrátori szerepkör sem írja felül.',
        ],
        'manager' => [
            'Fő feladatok' => 'Közös termékek, csomagolások, partnerek, kategóriák és járműtörzs kezelése; raktár létrehozása.',
            'Helyi jogosultság szükséges' => 'Bevételezéshez és vevői visszáruhoz átvételi, kiadáshoz és beszállítói visszáruhoz kitárolási, minősítéshez felügyelői jog kell. A helyi raktári konfigurációhoz és minimumhoz raktárvezetőként is felügyelői jog kell.',
            'Nem elérhető' => 'Felhasználók és hozzáférések kezelése. A helyi munkatársi névsorhoz az adott raktárban felügyelői jog kell.',
        ],
        'worker' => [
            'Fő feladatok' => 'Termék-, csomagolás-, partner- és kategóriakatalógus; saját tagsági raktárak készlete és mozgásai.',
            'Helyi jogosultság szükséges' => 'Bevételezéshez és vevői visszáruhoz átvételi, kiadáshoz és beszállítói visszáruhoz kitárolási, minősítéshez felügyelői jog kell.',
            'Nem elérhető' => 'Felhasználók és törzsadatok kezelése, árak, termékminimumok, csomagolások és raktári konfiguráció módosítása.',
        ],
    };
@endphp
<dl data-role-summary class="space-y-2 text-sm text-gray-600">
    @foreach($summary as $heading => $text)
        <div><dt class="inline font-medium text-gray-900">{{ $heading }}:</dt> <dd class="inline">{{ $text }}</dd></div>
    @endforeach
</dl>
