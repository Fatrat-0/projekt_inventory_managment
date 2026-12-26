<?php

namespace App\Support;

final class PasswordBlocklist
{
    public const SHA256 = 'c6588765ed9e4d42b1bed74006e06a5e00fb371b39b9068b65df6bed782aacf5';
    private ?array $entries = null;

    public function __construct(private ?string $path = null) {}

    public function readiness(): int
    {
        $this->entries = null;
        $this->load();
        return count($this->entries);
    }

    public function rejects(#[\SensitiveParameter] string $value): bool
    {
        $this->load();
        // Comparison only. Never change the value that will be hashed or checked at login.
        $folded = mb_convert_case($value, MB_CASE_FOLD, 'UTF-8');
        $folded = \Normalizer::normalize($folded, \Normalizer::FORM_C);
        if ($folded === false) throw new \RuntimeException('A jelszó összehasonlítása nem végezhető el.');
        if (isset($this->entries[hash('sha256', $folded)])) return true;
        // Complete strings only: short repeating motifs, named cyclic sequences, and obvious defaults.
        if (preg_match('/\A(.{1,3})\1+\z/us', $folded)) return true;
        foreach (['0123456789', '9876543210', 'abcdefghijklmnopqrstuvwxyz', 'qwertyuiop', 'asdfghjkl', 'zxcvbnm'] as $cycle) {
            for ($offset = 0; $offset < strlen($cycle); $offset++) {
                if ($folded === substr(str_repeat($cycle, (int) ceil((strlen($folded) + strlen($cycle)) / strlen($cycle))), $offset, strlen($folded))) return true;
            }
        }
        return (bool) preg_match('/\A(?:készletkezelő|keszletkezelo|inventory(?:-?app)?|password|jelsz[oó]|admin(?:istrator)?|rendszergazda|changeme|default|welcome|letmein|qwerty)(?:[ _-]?\d{0,10})[!?.]{0,2}\z/u', $folded);
    }

    private function load(): void
    {
        $path = $this->path ?? resource_path('security/common-passwords.sha256');
        if (!is_file($path) || !is_readable($path)) throw new \RuntimeException('A helyi jelszólista nem érhető el.');
        if ($this->entries !== null) return;
        $content = @file_get_contents($path, false, null, 0, 1000000);
        if (!is_string($content) || !hash_equals(self::SHA256, hash('sha256', $content))
            || !preg_match('/\A(?:[a-f0-9]{64}\n)+\z/D', $content)) throw new \RuntimeException('A helyi jelszólista sérült.');
        $this->entries = array_fill_keys(explode("\n", rtrim($content, "\n")), true);
    }
}
