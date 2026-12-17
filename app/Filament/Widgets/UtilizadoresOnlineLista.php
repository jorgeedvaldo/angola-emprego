<?php

namespace App\Filament\Widgets;

use App\Models\User;
use App\Services\PresencaOnline;
use Carbon\Carbon;
use Closure;
use Filament\Tables;
use Filament\Widgets\TableWidget as BaseWidget;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Quem, em concreto, está online com a sessão iniciada — do mais recente para
 * o mais antigo. Os visitantes sem conta não têm nome, só entram na contagem.
 */
class UtilizadoresOnlineLista extends BaseWidget
{
    protected static ?int $sort = 10;

    protected int | string | array $columnSpan = 'full';

    protected function getTableHeading(): string | Htmlable | Closure | null
    {
        return 'Utilizadores online agora';
    }

    protected function getTablePollingInterval(): ?string
    {
        return '10s';
    }

    protected function getTableRecordsPerPage(): int
    {
        return 10;
    }

    protected function getTableEmptyStateHeading(): ?string
    {
        return 'Ninguém com sessão iniciada está online agora';
    }

    protected function getTableEmptyStateDescription(): ?string
    {
        return 'Os visitantes sem conta contam nos números de cima, mas não aparecem aqui.';
    }

    protected function getTableQuery(): Builder
    {
        $ids = array_keys($this->vistos());

        $query = User::query()->whereIn('id', $ids);

        if ($ids === []) {
            return $query;
        }

        // Mais recentes primeiro. Os ids vêm do nosso serviço e são inteiros;
        // o CASE é a forma de ordenar por uma lista que serve em MySQL e SQLite
        // (o FIELD() só existe no MySQL).
        $ordem = '';
        foreach ($ids as $posicao => $id) {
            $ordem .= ' WHEN ' . (int) $id . ' THEN ' . $posicao;
        }

        return $query->orderByRaw("CASE id{$ordem} END");
    }

    protected function getTableColumns(): array
    {
        // O parâmetro das funções abaixo TEM de se chamar $record: é por esse
        // nome que o Filament lhe passa a linha. Com outro nome o contentor
        // cria um User vazio — sem tipo de conta e sem id — e a coluna sai
        // errada sem dar erro nenhum.
        return [
            Tables\Columns\TextColumn::make('name')->label('Nome'),
            Tables\Columns\TextColumn::make('email')->label('Email'),
            Tables\Columns\BadgeColumn::make('tipo')
                ->label('Conta')
                ->getStateUsing(fn (User $record) => $this->tipoDeConta($record))
                ->colors([
                    'success' => 'Administrador',
                    'warning' => 'Empresa',
                    'primary' => 'Candidato',
                ]),
            Tables\Columns\TextColumn::make('visto')
                ->label('Última actividade')
                ->getStateUsing(fn (User $record) => $this->vistoHa($record)),
        ];
    }

    private function tipoDeConta(User $utilizador): string
    {
        if ($utilizador->is_admin) {
            return 'Administrador';
        }

        return $utilizador->isCompany() ? 'Empresa' : 'Candidato';
    }

    private function vistoHa(User $utilizador): string
    {
        $hora = $this->vistos()[$utilizador->id] ?? null;

        return $hora ? Carbon::createFromTimestamp($hora)->diffForHumans() : '—';
    }

    /** @return array<int, int> id => hora do último aviso */
    private function vistos(): array
    {
        return app(PresencaOnline::class)->utilizadores();
    }
}
