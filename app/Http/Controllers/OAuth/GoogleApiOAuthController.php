<?php

namespace App\Http\Controllers\OAuth;

use App\Http\Controllers\Concerns\AuthorizesTenantCredentialAccess;
use App\Http\Controllers\Controller;
use App\Models\CredentialAccount;
use App\Services\OAuthConnectState;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Laravel\Socialite\Facades\Socialite;
use Throwable;

class GoogleApiOAuthController extends Controller
{
    use AuthorizesTenantCredentialAccess;

    public function __construct(
        private readonly OAuthConnectState $oauthState,
    ) {}

    public function connect(Request $request): RedirectResponse
    {
        if (! filled(config('services.google.client_id')) || ! filled(config('services.google.client_secret'))) {
            return $this->backToAdmin(__('GOOGLE_CLIENT_ID / GOOGLE_CLIENT_SECRET fehlen in der Konfiguration.'), false);
        }

        $credentialId = $request->query('credential_id');
        if ($credentialId !== null) {
            $acc = CredentialAccount::query()->findOrFail((int) $credentialId);
            $this->ensureCredentialAccessibleForTenant($acc);
            if ($acc->provider !== CredentialAccount::PROVIDER_GOOGLE_OAUTH) {
                abort(422, 'Dieses Konto ist kein Google-OAuth-Typ.');
            }
        }

        $state = $this->oauthState->encode(
            $credentialId !== null ? (int) $credentialId : null,
            'google',
        );

        return Socialite::driver('google')
            ->redirectUrl((string) config('services.google.redirect_api'))
            ->scopes([
                'https://www.googleapis.com/auth/drive.readonly',
                'https://www.googleapis.com/auth/devstorage.read_only',
            ])
            ->with([
                'access_type' => 'offline',
                'prompt' => 'consent',
                'include_granted_scopes' => 'true',
                'state' => $state,
            ])
            ->stateless()
            ->redirect();
    }

    public function callback(Request $request): RedirectResponse
    {
        if ($request->query('error')) {
            return $this->backToAdmin(__('OAuth abgebrochen: :msg', ['msg' => (string) $request->query('error_description', $request->query('error'))]), false);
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

        if ($pending['p'] !== 'google') {
            return $this->backToAdmin(__('OAuth-State passt nicht zu Google.'), false);
        }

        try {
            $googleUser = Socialite::driver('google')
                ->redirectUrl((string) config('services.google.redirect_api'))
                ->stateless()
                ->user();
        } catch (Throwable $e) {
            return $this->backToAdmin(__('Google OAuth fehlgeschlagen: :msg', ['msg' => $e->getMessage()]), false);
        }

        $credentials = [
            'access_token' => $googleUser->token,
            'refresh_token' => $googleUser->refreshToken,
            'expires_at' => time() + (int) ($googleUser->expiresIn ?? 3600),
        ];

        $email = $googleUser->getEmail() ?? 'account';

        if ($pending['cid'] !== null) {
            $acc = CredentialAccount::query()->findOrFail($pending['cid']);
            $this->ensureCredentialAccessibleForTenant($acc);
            $acc->credentials = array_merge($acc->credentials ?? [], array_filter($credentials, fn ($v) => $v !== null));
            $acc->save();
        } else {
            CredentialAccount::query()->create([
                'customer_id' => auth()->user()?->customer_id,
                'name' => 'Google OAuth ('.$email.')',
                'provider' => CredentialAccount::PROVIDER_GOOGLE_OAUTH,
                'credentials' => array_filter($credentials, fn ($v) => $v !== null),
            ]);
        }

        return $this->backToAdmin(__('Google-Konto verbunden.'), true);
    }

    private function backToAdmin(string $message, bool $success): RedirectResponse
    {
        $key = $success ? 'oauth_connect_message' : 'oauth_connect_error';

        return redirect()->route('filament.admin.resources.credential-accounts.index')
            ->with($key, $message);
    }
}
