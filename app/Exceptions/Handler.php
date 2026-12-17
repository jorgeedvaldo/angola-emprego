<?php

namespace App\Exceptions;

use Illuminate\Foundation\Exceptions\Handler as ExceptionHandler;
use App\Http\Middleware\SetLocale;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;

class Handler extends ExceptionHandler
{
    /**
     * A list of exception types with their corresponding custom log levels.
     *
     * @var array<class-string<\Throwable>, \Psr\Log\LogLevel::*>
     */
    protected $levels = [
        //
    ];

    /**
     * A list of the exception types that are not reported.
     *
     * @var array<int, class-string<\Throwable>>
     */
    protected $dontReport = [
        //
    ];

    /**
     * A list of the inputs that are never flashed to the session on validation exceptions.
     *
     * @var array<int, string>
     */
    protected $dontFlash = [
        'current_password',
        'password',
        'password_confirmation',
    ];

    /**
     * Register the exception handling callbacks for the application.
     *
     * @return void
     */
    public function register()
    {
        $this->reportable(function (Throwable $e) {
            //
        });

        // O 419, "página expirada" — o Laravel converte o TokenMismatchException
        // num HttpException de código 419 antes de chegar aqui.
        $this->renderable(function (HttpException $e, $request) {
            if ($e->getStatusCode() !== 419) {
                return null;
            }

            // O erro rebenta no VerifyCsrfToken, que corre antes do SetLocale:
            // sem isto a página saía sempre em português, mesmo para quem
            // escolheu inglês.
            if ($request->hasSession()) {
                $idioma = $request->session()->get(SetLocale::SESSION_KEY);

                if (SetLocale::suportado($idioma)) {
                    App::setLocale($idioma);
                }
            }

            // Quem carrega em "Sair" quer sair. Se a página já tinha o token
            // velho — porque a sessão terminou, ou mudou noutro separador — o
            // pedido falhava com "página expirada" e a pessoa ficava com sessão
            // iniciada (e um recarregamento a seguir dava "405 GET não
            // suportado", porque o endereço do logout só aceita POST). Aqui
            // sai-se na mesma.
            //
            // O custo é que um site de terceiros pode forçar um logout. É um
            // incómodo, não uma fuga de dados, e é o que a maior parte das
            // aplicações aceita para não deixar o utilizador preso.
            if (!$request->isMethod('POST') || !$request->is('logout', 'filament/logout')) {
                return null;
            }

            Auth::guard('web')->logout();

            if ($request->hasSession()) {
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }

            return redirect($request->is('filament/logout') ? url(config('filament.path')) : '/');
        });
    }
}
