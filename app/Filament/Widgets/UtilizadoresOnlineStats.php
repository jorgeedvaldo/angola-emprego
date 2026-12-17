<?php

namespace App\Filament\Widgets;

use App\Services\PresencaOnline;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Card;

/**
 * Quantas pessoas estão no site agora.
 *
 * Actualiza-se sozinho de 10 em 10 segundos (o Livewire repete o pedido; não é
 * preciso websocket). Os dados vêm de App\Services\PresencaOnline, que não toca
 * na base de dados.
 */
class UtilizadoresOnlineStats extends BaseWidget
{
    // Antes dos outros números do painel.
    protected static ?int $sort = -10;

    protected static ?string $pollingInterval = '10s';

    protected function getCards(): array
    {
        $online = app(PresencaOnline::class)->contar();
        $minutos = max(1, (int) round(config('presenca.janela') / 60));

        return [
            Card::make('Online agora', $online['total'])
                ->description("Activos nos últimos {$minutos} minutos")
                ->descriptionIcon('heroicon-s-status-online')
                ->color('success'),
            Card::make('Com conta', $online['utilizadores'])
                ->description('Utilizadores com sessão iniciada')
                ->descriptionIcon('heroicon-s-users')
                ->color('primary'),
            Card::make('Visitantes', $online['visitantes'])
                ->description('Sem sessão iniciada')
                ->descriptionIcon('heroicon-s-eye')
                ->color('warning'),
        ];
    }
}
