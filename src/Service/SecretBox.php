<?php

declare(strict_types=1);

namespace App\Service;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Encrypts secrets stored in the database with a key derived from APP_SECRET.
 */
final class SecretBox
{
    public function __construct(
        #[Autowire('%kernel.secret%')]
        #[\SensitiveParameter]
        private readonly string $appSecret,
    ) {}

    public function seal(#[\SensitiveParameter] string $plain): string
    {
        $nonce = random_bytes(\SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);

        return base64_encode($nonce.sodium_crypto_secretbox($plain, $nonce, $this->key()));
    }

    public function open(string $sealed): string
    {
        $raw = base64_decode($sealed, true);
        $plain = $raw === false ? false : sodium_crypto_secretbox_open(
            substr($raw, \SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),
            substr($raw, 0, \SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),
            $this->key(),
        );

        return $plain === false ? throw new \RuntimeException('The secret cannot be decrypted; was APP_SECRET changed?') : $plain;
    }

    private function key(): string
    {
        return hash_hkdf('sha256', $this->appSecret, \SODIUM_CRYPTO_SECRETBOX_KEYBYTES, 'grafit-secret-box');
    }
}
