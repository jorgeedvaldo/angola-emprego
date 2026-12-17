<?php

namespace App\Filament\Widgets;

use App\Services\PresencaOnline;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Card;

/**
 * Quantos utilizadores cadastrados estão no site agora. Os visitantes sem conta
 * não se contam.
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

    // Um só cartão: por omissão o Filament dá-lhe a largura toda. Três colunas
    // deixam-no do tamanho dos outros do painel.
    protected function getColumns(): int
    {
        return 3;
    }

    protected function getCards(): array
    {
        $online = app(PresencaOnline::class)->contar();
        $minutos = max(1, (int) round(config('presenca.janela') / 60));

        return [
            Card::make('Utilizadores online agora', $online)
                ->description("Cadastrados activos nos últimos {$minutos} minutos")
                ->descriptionIcon('heroicon-s-status-online')
                ->color('success'),
        ];
    }
}
