<?php

namespace App\Services;

use GuzzleHttp\Client;
use Illuminate\Support\Facades\Log;

/**
 * Refreshes Google OAuth access tokens using refresh_token + app client credentials.
 */
final class GoogleTokenRefresher
{
    public function __construct(
        private readonly Client $http,
    ) {
    }

    /**
     * @param  array<string, mixed>  $credentials
     * @return array<string, mixed> Updated credentials (access_token, expires_at)
     */
    public function refreshIfExpired(array $credentials): array
    {
        $expiresAt = isset($credentials['expires_at']) ? (int) $credentials['expires_at'] : 0;
        $access = $credentials['access_token'] ?? null;
        $refresh = $credentials['refresh_token'] ?? null;

        if ($access !== null && $expiresAt > time() + 120) {
            return $credentials;
        }

        if ($refresh === null || $refresh === '') {
            return $credentials;
        }

        $clientId = config('services.google.client_id');
        $clientSecret = config('services.google.client_secret');
        if (! $clientId || ! $clientSecret) {
            Log::warning('Google OAuth refresh skipped: missing services.google client_id/secret');

            return $credentials;
        }

        try {
            $r = $this->http->post('https://oauth2.googleapis.com/token', [
                'form_params' => [
                    'client_id' => $clientId,
                    'client_secret' => $clientSecret,
                    'refresh_token' => $refresh,
                    'grant_type' => 'refresh_token',
                ],
            ]);
            $data = json_decode((string) $r->getBody(), true);
            if (! is_array($data) || empty($data['access_token'])) {
                return $credentials;
            }
            $credentials['access_token'] = $data['access_token'];
            $expiresIn = (int) ($data['expires_in'] ?? 3600);
            $credentials['expires_at'] = time() + $expiresIn;
        } catch (\Throwable $e) {
            Log::warning('Google OAuth refresh failed: '.$e->getMessage());
        }

        return $credentials;
    }
}
