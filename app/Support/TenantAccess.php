<?php

namespace App\Support;

final class TenantAccess
{
    /**
     * Für Mandanten-Benutzer: deren Kunden-ID. Für Plattform-Admins (customer_id null): null (= kein Filter).
     */
    public static function customerIdForQuery(): ?int
    {
        $user = auth()->user();

        if ($user === null) {
            return null;
        }

        if ($user->customer_id === null) {
            return null;
        }

        return (int) $user->customer_id;
    }

    public static function isPlatformAdmin(): bool
    {
        $user = auth()->user();

        return $user !== null && $user->customer_id === null;
    }

    /**
     * Mandanten-User mit Rolle „viewer“ dürfen keine Daten ändern.
     */
    public static function tenantCanEdit(): bool
    {
        $user = auth()->user();
        if ($user === null || $user->customer_id === null) {
            return true;
        }

        return $user->tenant_role !== 'viewer';
    }
}
