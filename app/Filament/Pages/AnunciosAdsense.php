<?php

namespace App\Filament\Pages;

use App\Support\Anuncios;
use Closure;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;

/**
 * Liga e desliga os anúncios do AdSense, no site todo ou por tipo de página.
 *
 * O que se grava aqui é lido pelo layout (App\Support\Anuncios): uma página
 * com a sua zona desligada deixa de carregar o script do AdSense.
 */
class AnunciosAdsense extends Page implements HasForms
{
    use InteractsWithForms;

    protected static ?string $navigationIcon = 'heroicon-o-speakerphone';

    protected static ?string $navigationGroup = 'Site';

    protected static ?string $navigationLabel = 'Anúncios (AdSense)';

    protected static ?string $title = 'Anúncios (AdSense)';

    protected static ?string $slug = 'anuncios-adsense';

    protected static string $view = 'filament.pages.anuncios-adsense';

    public bool $ligados = true;

    /** @var array<string, bool> */
    public array $zonas = [];

    public function mount(): void
    {
        $configuracao = Anuncios::configuracao();

        $this->form->fill([
            'ligados' => $configuracao['ligados'],
            'zonas' => $configuracao['zonas'],
        ]);
    }

    protected function getFormSchema(): array
    {
        $zonas = [];

        foreach (Anuncios::ZONAS as $id => $zona) {
            $zonas[] = Toggle::make("zonas.{$id}")
                ->label($zona['nome'])
                ->helperText($zona['ajuda'])
                // Com o interruptor geral desligado nenhuma zona conta, e é
                // melhor mostrá-lo do que deixar os botões a mentir.
                ->disabled(fn (Closure $get) => !$get('ligados'));
        }

        return [
            Section::make('Anúncios no site')
                ->description('O interruptor geral desliga todos os anúncios do site, em todas as páginas, sem perder o que escolheu em baixo.')
                ->schema([
                    Toggle::make('ligados')
                        ->label('Mostrar anúncios do AdSense')
                        ->reactive(),
                ]),

            Section::make('Onde mostrar')
                ->description('Cada tipo de página tem o seu interruptor. Uma página desligada deixa de carregar o AdSense, e portanto não mostra nenhum anúncio, nem os automáticos.')
                ->schema($zonas)
                ->columns(2),
        ];
    }

    public function submit(): void
    {
        $estado = $this->form->getState();

        Anuncios::guardar((bool) ($estado['ligados'] ?? false), (array) ($estado['zonas'] ?? []));

        Notification::make()
            ->title('Guardado')
            ->body('As alterações já se vêem no site.')
            ->success()
            ->send();
    }
}
