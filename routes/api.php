<?php

use App\Http\Controllers\Api\JobController;
use App\Http\Controllers\Api\PostController;
use App\Http\Controllers\Api\SubscriberController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| is assigned the "api" middleware group. Enjoy building your API!
|
*/
Route::get('/subscribers', [SubscriberController::class, 'index']);
Route::post('/job/create', [JobController::class, 'store']);
Route::post('/post/create', [PostController::class, 'store']);

// Editar um artigo já publicado. O {identificador} aceita o id ou o slug —
// é a mesma rota para os dois. Ver docs/api-noticias.md.
Route::match(['put', 'patch'], '/posts/{identificador}', [PostController::class, 'update']);

Route::get('/jobs/{id}', [JobController::class, 'getById']);

// "Ainda estou aqui": o aviso de presença que cada página aberta, com sessão
// iniciada, manda de minuto a minuto. Está aqui, e não em web.php, de propósito:
// o grupo "web" arranca a sessão, e um pedido que a arranca lê-a no início e
// grava-a no fim — o que, em segundo plano, desfaz o login ou o logout que o
// utilizador faça noutro separador entretanto. Ver PresencaController.
//
// O EncryptCookies é preciso para ler o cookie da sessão. O limitador é por IP
// (muita gente partilha o mesmo IP nas redes móveis) porque o do grupo "api"
// identifica o utilizador, e isso é uma consulta à base de dados por aviso.
Route::post('/presenca', [\App\Http\Controllers\PresencaController::class, 'ping'])
    ->name('presenca')
    ->withoutMiddleware('throttle:api')
    ->middleware([\App\Http\Middleware\EncryptCookies::class, 'throttle:presenca']);

Route::get('/users', [App\Http\Controllers\Api\UserController::class, 'index']);

Route::middleware('auth:sanctum')->get('/user', function (Request $request) {
    return $request->user();
});

// [DESACTIVADO TEMPORARIAMENTE] Callback de pagamento — ver AGENT.md secção 13
// Route::match(['get', 'post'], '/pagamento/callback', [App\Http\Controllers\Api\PaymentCallbackController::class, 'handle']);
