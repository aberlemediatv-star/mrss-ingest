<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;

final class OAuthAccountNaming
{
    public function vimeo(string $accessToken): string
    {
        try {
            $r = Http::withToken($accessToken)
                ->withHeaders(['Accept' => 'application/vnd.vimeo.*+json;version=3.4'])
                ->get('https://api.vimeo.com/me');
            if (! $r->successful()) {
                return 'Vimeo OAuth';
            }
            $name = $r->json('name');
            $link = $r->json('link');
            if (is_string($name) && $name !== '') {
                return 'Vimeo: '.$name;
            }
            if (is_string($link) && $link !== '') {
                return 'Vimeo: '.$link;
            }
        } catch (\Throwable) {
        }

        return 'Vimeo OAuth';
    }

    public function dropbox(string $accessToken): string
    {
        try {
            $r = Http::withToken($accessToken)
                ->withBody('{}', 'application/json')
                ->post('https://api.dropbox.com/2/users/get_current_account');
            if (! $r->successful()) {
                return 'Dropbox OAuth';
            }
            $email = $r->json('email');
            $display = $r->json('name.display_name');
            if (is_string($email) && $email !== '') {
                return 'Dropbox: '.$email;
            }
            if (is_string($display) && $display !== '') {
                return 'Dropbox: '.$display;
            }
        } catch (\Throwable) {
        }

        return 'Dropbox OAuth';
    }
}
