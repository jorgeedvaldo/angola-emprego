<?php

namespace App\Filament\Widgets;

use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Card;

class SubscriptionStatsWidget extends BaseWidget
{
    // Está vazio, e por omissão o Filament actualiza os widgets de 5 em 5
    // segundos: era um pedido à base de dados, com a sessão, para não mostrar
    // nada. Quando tiver cartões, escolha-se aqui um intervalo com sentido.
    protected static ?string $pollingInterval = null;

    protected function getCards(): array
    {
        return [
            //
        ];
    }
}
