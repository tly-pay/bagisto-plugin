<?php

declare(strict_types=1);

namespace TlyPay\Bagisto\Laravel;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Contracts\Encryption\Encrypter;
use RuntimeException;
use TlyPay\Bagisto\Storage\Cipher;

/** Stored credentials encrypted with the application key. */
final class LaravelCipher implements Cipher
{
    public function __construct(private Encrypter $encrypter) {}

    public function encrypt(string $plain): string
    {
        return $this->encrypter->encryptString($plain);
    }

    public function decrypt(string $encrypted): string
    {
        try {
            return $this->encrypter->decryptString($encrypted);
        } catch (DecryptException) {
            throw new RuntimeException('Stored TLY Pay credentials cannot be decrypted');
        }
    }
}
