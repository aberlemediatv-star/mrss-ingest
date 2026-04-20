<?php

namespace App\Services;

use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

final class DropboxTokenRefresher
{
    /**
     * @param  array<string, mixed>  $credentials
     * @return array<string, mixed>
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

        $clientId = config('services.dropbox.client_id');
        $clientSecret = config('services.dropbox.client_secret');
        if (! filled($clientId) || ! filled($clientSecret)) {
            return $credentials;
        }

        try {
            $response = Http::asForm()->post('https://api.dropbox.com/oauth2/token', [
                'grant_type' => 'refresh_token',
                'refresh_token' => $refresh,
                'client_id' => $clientId,
                'client_secret' => $clientSecret,
            ]);
            $response->throw();
            $data = $response->json();
        } catch (RequestException|\Throwable $e) {
            Log::warning('Dropbox token refresh failed: '.$e->getMessage());

            return $credentials;
        }

        if (! is_array($data) || empty($data['access_token'])) {
            return $credentials;
        }

        $credentials['access_token'] = $data['access_token'];
        if (! empty($data['refresh_token'])) {
            $credentials['refresh_token'] = $data['refresh_token'];
        }
        if (isset($data['expires_in'])) {
            $credentials['expires_at'] = time() + (int) $data['expires_in'];
        }

        return $credentials;
    }
}
