<?php

namespace App\Http\Controllers\OAuth;

use App\Http\Controllers\Concerns\AuthorizesTenantCredentialAccess;
use App\Http\Controllers\Controller;
use App\Models\CredentialAccount;
use App\Services\OAuthAccountNaming;
use App\Services\OAuthConnectState;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Throwable;

class DropboxOAuthController extends Controller
{
    use AuthorizesTenantCredentialAccess;

    public function __construct(
        private readonly OAuthConnectState $oauthState,
        private readonly OAuthAccountNaming $naming,
    ) {}

    public function connect(Request $request): RedirectResponse
    {
        if (! filled(config('services.dropbox.client_id')) || ! filled(config('services.dropbox.client_secret'))) {
            return $this->backToAdmin(__('DROPBOX_OAUTH_CLIENT_ID / SECRET fehlen in der Konfiguration.'), false);
        }

        $credentialId = $request->query('credential_id');
        if ($credentialId !== null) {
            $acc = CredentialAccount::query()->findOrFail((int) $credentialId);
            $this->ensureCredentialAccessibleForTenant($acc);
            if ($acc->provider !== CredentialAccount::PROVIDER_DROPBOX_OAUTH) {
                abort(422, 'Dieses Konto ist kein Dropbox-OAuth-Typ.');
            }
        }

        $state = $this->oauthState->encode(
            $credentialId !== null ? (int) $credentialId : null,
            'dropbox',
        );

        $query = http_build_query([
            'client_id' => config('services.dropbox.client_id'),
            'response_type' => 'code',
            'redirect_uri' => config('services.dropbox.redirect'),
            'token_access_type' => 'offline',
            'state' => $state,
        ]);

        return redirect()->away('https://www.dropbox.com/oauth2/authorize?'.$query);
    }

    public function callback(Request $request): RedirectResponse
    {
        if ($request->query('error')) {
            return $this->backToAdmin((string) $request->query('error_description', $request->query('error')), false);
        }

        $stateRaw = $request->query('state');
        if (! is_string($stateRaw) || $stateRaw === '') {
            return $this->backToAdmin(__('OAuth-State fehlt.'), false);
        }

        try {
            $pending = $this->oauthState->decode($stateRaw);
        } catch (Throwable $e) {
            return $this->backToAdmin($e->getMessage(), false);
        }

        if ($pending['p'] !== 'dropbox') {
            return $this->backToAdmin(__('OAuth-State passt nicht zu Dropbox.'), false);
        }

        $code = $request->query('code');
        if (! is_string($code) || $code === '') {
            return $this->backToAdmin(__('Kein Authorization-Code erhalten.'), false);
        }

        try {
            $response = Http::asForm()->post('https://api.dropbox.com/oauth2/token', [
                'code' => $code,
                'grant_type' => 'authorization_code',
                'redirect_uri' => config('services.dropbox.redirect'),
                'client_id' => config('services.dropbox.client_id'),
                'client_secret' => config('services.dropbox.client_secret'),
            ]);
            $response->throw();
            $data = $response->json();
        } catch (RequestException|Throwable $e) {
            return $this->backToAdmin(__('Dropbox Token-Austausch fehlgeschlagen: :msg', ['msg' => $e->getMessage()]), false);
        }

        if (! is_array($data) || empty($data['access_token'])) {
            return $this->backToAdmin(__('Dropbox-Antwort ohne access_token.'), false);
        }

        $credentials = [
            'access_token' => $data['access_token'],
            'refresh_token' => $data['refresh_token'] ?? null,
            'expires_at' => isset($data['expires_in']) ? time() + (int) $data['expires_in'] : null,
        ];

        $displayName = $this->naming->dropbox($credentials['access_token']);

        if ($pending['cid'] !== null) {
            $acc = CredentialAccount::query()->findOrFail($pending['cid']);
            $this->ensureCredentialAccessibleForTenant($acc);
            $acc->credentials = array_merge($acc->credentials ?? [], array_filter($credentials, fn ($v) => $v !== null));
            $acc->save();
        } else {
            CredentialAccount::query()->create([
                'customer_id' => auth()->user()?->customer_id,
                'name' => $displayName,
                'provider' => CredentialAccount::PROVIDER_DROPBOX_OAUTH,
                'credentials' => array_filter($credentials, fn ($v) => $v !== null),
            ]);
        }

        return $this->backToAdmin(__('Dropbox-Konto verbunden.'), true);
    }

    private function backToAdmin(string $message, bool $success): RedirectResponse
    {
        $key = $success ? 'oauth_connect_message' : 'oauth_connect_error';

        return redirect()->route('filament.admin.resources.credential-accounts.index')
            ->with($key, $message);
    }
}
