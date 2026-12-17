<?php

namespace App\Http\Controllers;

use App\Services\PresencaOnline;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * O aviso de "ainda estou aqui" que cada página aberta, com sessão iniciada,
 * manda de minuto a minuto.
 *
 * Só LÊ a sessão — nunca a grava e nunca devolve cookie. É a razão de esta
 * rota viver em routes/api.php, sem o arranque de sessão do grupo "web".
 *
 * Um pedido que arranca a sessão lê-a no início e grava-a no fim. Se nesse
 * intervalo o utilizador sair ou entrar noutro separador, o aviso (ou o seu
 * cookie) desfazia-lhe o logout ou o login. Um aviso por minuto de cada página
 * aberta, em segundo plano, era muita oportunidade para isso acontecer. E, por
 * não gravar, o aviso também deixou de prolongar a sessão: quem deixa um
 * separador aberto horas, sem fazer nada, deixa de contar como online quando a
 * sessão expira, em vez de a manter viva para sempre.
 *
 * Também não faz nenhuma consulta à base de dados: o id do utilizador lê-se
 * directamente da sessão, sem carregar o modelo. Ver App\Services\PresencaOnline.
 *
 * Quem não tem sessão iniciada não é registado: só se contam os cadastrados.
 */
class PresencaController extends Controller
{
    public function ping(Request $request, PresencaOnline $presenca)
    {
        $id = $this->utilizadorDaSessao($request);

        if ($id !== null) {
            $presenca->registar($id);
        }

        return response()->noContent();
    }

    /**
     * Lê o utilizador autenticado do ficheiro da sessão, sem a arrancar de
     * verdade: carrega-se a sessão e nunca se chama save().
     */
    private function utilizadorDaSessao(Request $request): ?int
    {
        $sessao = app('session')->driver();
        $cookie = $request->cookies->get($sessao->getName());

        if (!is_string($cookie) || $cookie === '') {
            return null;
        }

        $sessao->setId($cookie);
        $sessao->start();

        $id = $sessao->get(Auth::guard('web')->getName());

        return is_numeric($id) ? (int) $id : null;
    }
}
