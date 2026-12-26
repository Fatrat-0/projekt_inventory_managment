<?php

namespace App\Support;

use Illuminate\Notifications\Messages\MailMessage;

final class SecurityMessage
{
    public static function content(string $purpose, string $context = 'neutral'): array
    {
        [$title, $description, $button] = match ($purpose) {
            'invite' => ['Új fiók aktiválása', 'Új fiókot hoztak létre számodra. Az aktiváláshoz állíts be saját jelszót; ezzel az e-mail-címedet is igazolod.', 'Fiók aktiválása'],
            'forced_password' => ['Biztonsági jelszócsere', 'Az adminisztrátor visszavonta a korábbi hozzáférésedet. Új jelszót csak ezzel a hivatkozással állíthatsz be.', 'Új biztonsági jelszó beállítása'],
            'verify' => ['E-mail-cím megerősítése', 'A folytatáshoz igazold a fiókodhoz tartozó e-mail-cím birtoklását.', 'E-mail-cím igazolása'],
            'email_change' => ['Új e-mail-cím megerősítése', 'E-mail-cím módosítását kezdeményezték a fiókodhoz. A jelenlegi cím csak a megerősítés után változik meg.', 'Új e-mail-cím megerősítése'],
            'admin_password' => ['Jelszóbeállító hivatkozás', 'Az adminisztrátor segítségként jelszóbeállító linket küldött. A linkküldés önmagában nem vonja vissza a meglévő hozzáférésedet.', 'Saját jelszó beállítása'],
            'password_reset' => ['Jelszó visszaállítása', 'Jelszó-visszaállítást kértek a fiókodhoz. Az alábbi hivatkozáson adhatsz meg új jelszót.', 'Jelszó visszaállítása'],
            default => throw new \InvalidArgumentException('Ismeretlen biztonsági üzenet.'),
        };
        if ($purpose === 'invite') {
            $title = match($context) { 'initial' => 'Új fiók aktiválása', 'continuation' => 'Fiókaktiválás folytatása', default => 'Fiók aktiválása' };
            if ($context !== 'initial') $description = 'A Készletkezelő rendszerben korábban létrehozott fiókod még aktiválásra vár. A hozzáférés helyreállítására irányuló kérés alapján új aktiváló hivatkozás készült. Állíts be saját jelszót; ezzel az e-mail-címedet is igazolod.';
            if ($context === 'neutral') $description = 'Állíts be saját jelszót a fiók aktiválásához; ezzel az e-mail-címedet is igazolod.';
        }
        if ($purpose === 'forced_password') {
            $title = match($context) { 'initial' => 'Kötelező biztonsági jelszóváltoztatás', 'continuation' => 'Biztonsági jelszóbeállítás folytatása', default => 'Biztonsági jelszó beállítása' };
            if ($context === 'continuation') $description = 'A fiókodhoz korábban kötelező biztonsági jelszóváltoztatást rendeltek el. A hozzáférés helyreállítására irányuló kérés alapján új biztonsági jelszóbeállító hivatkozás készült. Állíts be új jelszót a folyamat folytatásához.';
            if ($context === 'neutral') $description = 'Állíts be új jelszót a korábban elrendelt biztonsági jelszócsere befejezéséhez.';
            $button = 'Új jelszó beállítása';
        }
        return compact('title', 'description', 'button');
    }

    public static function mail(string $purpose, string $url, int $minutes, string $context = 'neutral'): MailMessage
    {
        $content = self::content($purpose, $context);
        $recovery = match ($purpose) {
            'verify' => ['text' => 'Bejelentkezés után az e-mail-cím megerősítésére szolgáló oldalon kérhetsz új hivatkozást. Ha nem tudsz belépni, kérj segítséget a rendszergazdától.', 'label' => 'Bejelentkezés', 'path' => '/login'],
            'email_change' => ['text' => 'Bejelentkezés után a saját profilodban kezdeményezheted újra az e-mail-cím módosítását. Ha nem tudsz belépni, kérj segítséget a rendszergazdától.', 'label' => 'Saját profil', 'path' => '/profile'],
            default => ['text' => 'Ha nem sikerült időben elvégezned a műveletet, a bejelentkezési oldal Hozzáférés helyreállítása menüpontjában új hivatkozást igényelhetsz. Ha a fiókod állapota ezt nem engedi, fordulj a rendszergazdához.', 'label' => 'Hozzáférés helyreállítása', 'path' => '/forgot-password'],
        };
        $recovery['url'] = AuthOrigin::url($recovery['path']);
        unset($recovery['path']);
        $brand = config('account_security.mail_brand', 'Készletkezelő');
        return (new MailMessage)->subject($content['title'].' – '.$brand)
            ->action($content['button'], $url)
            ->view(['html' => 'emails.security', 'text' => 'emails.security-text'], compact('content', 'brand', 'url', 'minutes', 'recovery'));
    }
}
