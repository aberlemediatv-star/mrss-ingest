<?php

namespace App\Filament\Concerns;

use App\Support\TenantAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

trait TenantScopedResource
{
    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery();

        if ($cid = TenantAccess::customerIdForQuery()) {
            $query->where($query->getModel()->getTable().'.customer_id', $cid);
        }

        return static::withTenantResourceRelations($query);
    }

    /**
     * @param  Builder<\Illuminate\Database\Eloquent\Model>  $query
     * @return Builder<\Illuminate\Database\Eloquent\Model>
     */
    protected static function withTenantResourceRelations(Builder $query): Builder
    {
        return $query;
    }

    public static function canCreate(): bool
    {
        if (! parent::canCreate()) {
            return false;
        }

        return TenantAccess::tenantCanEdit();
    }

    public static function canEdit(Model $record): bool
    {
        if (! TenantAccess::tenantCanEdit()) {
            return false;
        }

        if (! parent::canEdit($record)) {
            return false;
        }

        return static::tenantUserOwnsRecord($record);
    }

    public static function canDelete(Model $record): bool
    {
        if (! TenantAccess::tenantCanEdit()) {
            return false;
        }

        if (! parent::canDelete($record)) {
            return false;
        }

        return static::tenantUserOwnsRecord($record);
    }

    protected static function tenantUserOwnsRecord(Model $record): bool
    {
        $user = auth()->user();
        if ($user?->customer_id === null) {
            return true;
        }

        if ($record->getAttribute('customer_id') === null) {
            return false;
        }

        return (int) $record->getAttribute('customer_id') === (int) $user->customer_id;
    }
}
