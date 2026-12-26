<?php

return [
    // New hashes must support long Unicode passphrases without bcrypt's 72-byte truncation.
    'driver' => 'argon2id',
    'bcrypt' => ['rounds' => env('BCRYPT_ROUNDS', 12), 'verify' => true, 'limit' => 72],
    // password_verify accepts existing bcrypt hashes; successful login upgrades them.
    'argon' => ['memory' => env('ARGON_MEMORY', 65536), 'threads' => 1, 'time' => env('ARGON_TIME', 3), 'verify' => false],
    'rehash_on_login' => true,
];
