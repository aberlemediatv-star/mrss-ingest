<?php

namespace App\Services;

use App\Models\CredentialAccount;

/**
 * Merges stored API credentials into the feed query array used by MrssIngest\FeedGenerator.
 */
final class CredentialMergeService
{
    public function __construct(
        private readonly GoogleTokenRefresher $googleTokenRefresher,
        private readonly VimeoTokenRefresher $vimeoTokenRefresher,
        private readonly DropboxTokenRefresher $dropboxTokenRefresher,
    ) {
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    public function merge(CredentialAccount $account, array $query): array
    {
        $c = $account->credentials;
        if (! is_array($c)) {
            return $query;
        }

        return match ($account->provider) {
            CredentialAccount::PROVIDER_GOOGLE_OAUTH => $this->mergeGoogle($account, $c, $query),
            CredentialAccount::PROVIDER_VIMEO_OAUTH => $this->mergeVimeo($account, $c, $query),
            CredentialAccount::PROVIDER_DROPBOX_OAUTH => $this->mergeDropbox($account, $c, $query),
            CredentialAccount::PROVIDER_YOUTUBE_API_KEY => $this->mergeYoutube($c, $query),
            CredentialAccount::PROVIDER_GOOGLE_SERVICE_ACCOUNT => $this->mergeGoogleServiceAccount($c, $query),
            default => $query,
        };
    }

    /**
     * @param  array<string, mixed>  $c
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    private function mergeGoogle(CredentialAccount $account, array $c, array $query): array
    {
        $c = $this->googleTokenRefresher->refreshIfExpired($c);
        if ($c !== $account->credentials) {
            $account->credentials = $c;
            $account->saveQuietly();
        }
        $token = $c['access_token'] ?? null;
        if ($token !== null && $token !== '') {
            $query['google_access_token'] = $token;
        }

        return $query;
    }

    /**
     * @param  array<string, mixed>  $c
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    private function mergeVimeo(CredentialAccount $account, array $c, array $query): array
    {
        $c = $this->vimeoTokenRefresher->refreshIfExpired($c);
        if ($c !== $account->credentials) {
            $account->credentials = $c;
            $account->saveQuietly();
        }
        $token = $c['access_token'] ?? null;
        if ($token !== null && $token !== '') {
            $query['vimeo_access_token'] = $token;
        }

        return $query;
    }

    /**
     * @param  array<string, mixed>  $c
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    private function mergeDropbox(CredentialAccount $account, array $c, array $query): array
    {
        $c = $this->dropboxTokenRefresher->refreshIfExpired($c);
        if ($c !== $account->credentials) {
            $account->credentials = $c;
            $account->saveQuietly();
        }
        $token = $c['access_token'] ?? null;
        if ($token !== null && $token !== '') {
            $query['dropbox_access_token'] = $token;
        }

        return $query;
    }

    /**
     * @param  array<string, mixed>  $c
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    private function mergeYoutube(array $c, array $query): array
    {
        $key = $c['api_key'] ?? null;
        if ($key !== null && $key !== '') {
            $query['youtube_api_key'] = $key;
        }

        return $query;
    }

    /**
     * @param  array<string, mixed>  $c
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    private function mergeGoogleServiceAccount(array $c, array $query): array
    {
        $path = $c['credentials_path'] ?? $c['json_path'] ?? null;
        if ($path !== null && $path !== '') {
            $query['google_application_credentials'] = $path;
        }

        return $query;
    }
}
