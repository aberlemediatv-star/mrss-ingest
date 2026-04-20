<?php

namespace App\Services;

use Illuminate\Support\Facades\Crypt;

/**
 * Signierter OAuth-State (verschlüsselt): bindet Anfrage an eingeloggten User und optional credential_id.
 */
final class OAuthConnectState
{
    public function __construct(
        private readonly int $ttlSeconds = 600,
    ) {
    }

    public function encode(?int $credentialId, string $provider): string
    {
        $uid = auth()->id();
        if ($uid === null) {
            throw new \RuntimeException('Nicht angemeldet.');
        }

        $payload = [
            'uid' => (int) $uid,
            'cid' => $credentialId,
            'p' => $provider,
            'exp' => time() + $this->ttlSeconds,
        ];

        return Crypt::encryptString(json_encode($payload, JSON_THROW_ON_ERROR));
    }

    /**
     * @return array{uid: int, cid: int|null, p: string, exp: int}
     */
    public function decode(string $token): array
    {
        $data = json_decode(Crypt::decryptString($token), true, 512, JSON_THROW_ON_ERROR);
        if (! is_array($data)) {
            throw new \RuntimeException('Ungültiger OAuth-State.');
        }
        if (($data['exp'] ?? 0) < time()) {
            throw new \RuntimeException('OAuth-State abgelaufen.');
        }
        $uid = auth()->id();
        if ($uid === null || (int) ($data['uid'] ?? 0) !== (int) $uid) {
            throw new \RuntimeException('OAuth-State gehört nicht zum aktuellen Benutzer.');
        }

        return [
            'uid' => (int) $data['uid'],
            'cid' => isset($data['cid']) ? (int) $data['cid'] : null,
            'p' => (string) $data['p'],
            'exp' => (int) $data['exp'],
        ];
    }
}
