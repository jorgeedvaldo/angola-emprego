<?php

namespace App\Providers;

use Filament\Facades\Filament;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Schema;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     *
     * @return void
     */
    public function register()
    {
        // O arranque da sessão que não ressuscita sessões terminadas. Ligado ao
        // nome da classe do Laravel, e não só ao grupo "web", porque o Filament
        // tem o seu próprio grupo de middleware que também a referencia.
        $this->app->bind(
            \Illuminate\Session\Middleware\StartSession::class,
            \App\Http\Middleware\IniciarSessaoSegura::class
        );

        //
    }

    /**
     * Bootstrap any application services.
     *
     * @return void
     */
    public function boot()
    {
        Schema::defaultStringLength(191);
        Paginator::useBootstrap();

        // No painel de admin, uma sessão que termina noutro separador deixa de
        // abrir uma chuva de diálogos "This page has expired".
        Filament::serving(function () {
            Filament::registerRenderHook('body.end', fn (): string => view('filament.sessao-expirada')->render());
        });

        // @asset('assets/js/x.js') em vez de asset(): junta a versão do ficheiro
        // ao endereço, para o browser não ficar com JavaScript velho depois de
        // uma publicação. Ver App\Support\Asset.
        Blade::directive('asset', fn ($expressao) => "<?php echo \App\Support\Asset::versionado($expressao); ?>");
    }
}
