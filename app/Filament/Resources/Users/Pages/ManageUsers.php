<?php

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\Users\UserResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Illuminate\Validation\ValidationException;

class ManageUsers extends ManageRecords
{
    protected static string $resource = UserResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->mutateFormDataUsing(function (array $data): array {
                    if (($data['customer_id'] ?? null) === null || $data['customer_id'] === '') {
                        $data['tenant_role'] = null;
                    } elseif (($data['tenant_role'] ?? '') === '' || $data['tenant_role'] === null) {
                        $data['tenant_role'] = 'editor';
                    }
                    $pw = (string) ($data['password'] ?? '');
                    if ($pw === '') {
                        throw ValidationException::withMessages([
                            'password' => 'Bitte ein Passwort beim Anlegen festlegen.',
                        ]);
                    }
                    if (strlen($pw) < 8) {
                        throw ValidationException::withMessages([
                            'password' => 'Mindestens 8 Zeichen.',
                        ]);
                    }

                    return $data;
                }),
        ];
    }
}
