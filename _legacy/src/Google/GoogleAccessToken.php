<?php

declare(strict_types=1);

namespace MrssIngest\Google;

use Google\Auth\Credentials\ServiceAccountCredentials;

/**
 * Fetches OAuth2 access tokens for Google APIs using a service account JSON file.
 */
final class GoogleAccessToken
{
    private const SCOPES = [
        'https://www.googleapis.com/auth/drive.readonly',
        'https://www.googleapis.com/auth/devstorage.read_only',
    ];

    public function __construct(
        private readonly string $credentialsPath,
    ) {
    }

    public function getToken(): string
    {
        if (!is_readable($this->credentialsPath)) {
            throw new \RuntimeException('GOOGLE_APPLICATION_CREDENTIALS file not readable: ' . $this->credentialsPath);
        }

        $creds = new ServiceAccountCredentials(self::SCOPES, $this->credentialsPath);
        $token = $creds->fetchAuthToken();
        if (!isset($token['access_token'])) {
            throw new \RuntimeException('Google auth failed: no access_token');
        }

        return $token['access_token'];
    }
}
