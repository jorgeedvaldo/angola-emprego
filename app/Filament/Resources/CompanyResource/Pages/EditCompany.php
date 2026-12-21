<?php

namespace App\Filament\Resources\CompanyResource\Pages;

use App\Filament\Resources\CompanyResource;
use Filament\Notifications\Notification;
use Filament\Pages\Actions;
use Filament\Resources\Pages\EditRecord;

class EditCompany extends EditRecord
{
    protected static string $resource = CompanyResource::class;

    /**
     * Diz ao administrador o que aconteceu ao email de aprovação. A aprovação
     * nunca falha por causa do email, por isso o aviso é a única maneira de
     * saber que a empresa não foi avisada.
     */
    protected function afterSave(): void
    {
        $destino = $this->record->user?->email;

        if ($this->record->resultadoDoEmailDeAprovacao === 'enviado') {
            Notification::make()
                ->title('Empresa aprovada e avisada')
                ->body("Enviámos um email de aprovação para {$destino}.")
                ->success()
                ->send();
        }

        if ($this->record->resultadoDoEmailDeAprovacao === 'falhou') {
            Notification::make()
                ->title('Empresa aprovada, mas o email não foi enviado')
                ->body('Avise a empresa por outro meio. A configuração do Maileroo está em .env e o motivo no registo (storage/logs/laravel.log).')
                ->warning()
                ->persistent()
                ->send();
        }
    }

    protected function getActions(): array
    {
        return [
            Actions\DeleteAction::make(),
        ];
    }
}
