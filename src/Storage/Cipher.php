<?php

declare(strict_types=1);

namespace TlyPay\Bagisto\Storage;

/** Encrypts stored credentials with the application key; Laravel binds its encrypter. */
interface Cipher
{
    public function encrypt(string $plain): string;

    /** @throws \RuntimeException when the value cannot be decrypted with the current key */
    public function decrypt(string $encrypted): string;
}
