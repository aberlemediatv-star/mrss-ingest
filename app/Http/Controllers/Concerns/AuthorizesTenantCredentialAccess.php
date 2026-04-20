<?php

namespace App\Http\Controllers\Concerns;

use App\Models\CredentialAccount;

trait AuthorizesTenantCredentialAccess
{
    protected function ensureCredentialAccessibleForTenant(CredentialAccount $account): void
    {
        $user = auth()->user();
        if ($user === null || $user->customer_id === null) {
            return;
        }

        if ((int) $account->customer_id !== (int) $user->customer_id) {
            abort(403, 'Dieses API-Konto gehört nicht zu Ihrem Mandanten.');
        }
    }
}
