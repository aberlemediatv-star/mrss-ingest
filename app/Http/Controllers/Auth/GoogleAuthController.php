<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Laravel\Socialite\Facades\Socialite;

class GoogleAuthController extends Controller
{
    public function redirect(): RedirectResponse
    {
        return Socialite::driver('google')->redirect();
    }

    public function callback(): RedirectResponse
    {
        $googleUser = Socialite::driver('google')->user();
        $email = $googleUser->getEmail();
        if ($email === null || $email === '') {
            abort(403, 'Google liefert keine E-Mail-Adresse.');
        }

        $allowed = config('services.google.allowed_domain');
        if (is_string($allowed) && $allowed !== '' && ! str_ends_with(strtolower($email), '@'.strtolower($allowed))) {
            abort(403, 'Nur E-Mail-Adressen der Domain '.$allowed.' sind erlaubt.');
        }

        $user = User::query()->where('google_id', $googleUser->getId())->first()
            ?? User::query()->where('email', $email)->first();

        if ($user === null) {
            abort(403, 'Kein Benutzerkonto vorhanden. Ein Administrator muss das Konto zuerst anlegen.');
        }

        $user->forceFill([
            'google_id' => $googleUser->getId(),
            'avatar_url' => $googleUser->getAvatar(),
        ])->save();

        Auth::login($user, remember: true);

        return redirect()->intended('/admin');
    }
}
