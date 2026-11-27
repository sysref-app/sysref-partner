<?php

declare(strict_types=1);

final class Pkce
{
    /**
     * @return array{verifier: string, challenge: string, method: string}
     */
    public static function createS256(): array
    {
        $verifier = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $challenge = self::challengeS256($verifier);

        return [
            'verifier' => $verifier,
            'challenge' => $challenge,
            'method' => 'S256',
        ];
    }

    public static function challengeS256(string $verifier): string
    {
        $hash = hash('sha256', $verifier, true);

        return rtrim(strtr(base64_encode($hash), '+/', '-_'), '=');
    }
}
