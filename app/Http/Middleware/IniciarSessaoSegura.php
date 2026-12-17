<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Contracts\Session\Session;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\StartSession;

/**
 * O arranque da sessão do Laravel, com uma correcção: um pedido que demorou
 * não ressuscita uma sessão que entretanto foi terminada.
 *
 * O problema. O Laravel lê a sessão no início de cada pedido e escreve-a de
 * volta no fim — e devolve sempre o cookie com o id com que começou. Com
 * sessões em ficheiros não há bloqueio entre pedidos. Se um pedido em segundo
 * plano (o painel de admin que se actualiza sozinho, o aviso de presença) está
 * a meio quando o utilizador sai, ou inicia sessão, noutro separador:
 *
 *   - sair: o pedido lento chega ao fim e grava a sessão antiga de volta, com o
 *     utilizador ainda autenticado, e o seu cookie repõe o id antigo no
 *     navegador. O utilizador clicou em "Sair" e continua com sessão iniciada;
 *   - entrar: o pedido lento devolve o cookie da sessão de antes do login, e o
 *     utilizador que acabou de entrar fica sem sessão — e com um token de
 *     formulário que já não bate certo, ou seja, "página expirada".
 *
 * A correcção. Entrar e sair mudam o id da sessão (o Laravel destrói a antiga).
 * Se, no fim do pedido, o id é o mesmo com que começou mas a sessão deixou de
 * existir no armazenamento, alguém a terminou durante o pedido: não se grava e
 * não se devolve o cookie. O pedido que muda o id ele próprio (o login, o
 * logout) segue o caminho normal.
 *
 * Fica uma janela de microssegundos entre a verificação e a gravação — contra
 * a janela de segundos de um pedido inteiro que havia antes.
 */
class IniciarSessaoSegura extends StartSession
{
    protected function handleStatefulRequest(Request $request, $session, Closure $next)
    {
        $request->setLaravelSession(
            $this->startSession($request, $session)
        );

        $idInicial = $session->getId();
        $existiaAoComecar = $this->existeNoArmazenamento($session);

        $this->collectGarbage($session);

        $response = $next($request);

        $this->storeCurrentUrl($request, $session);

        if ($existiaAoComecar && $session->getId() === $idInicial && !$this->existeNoArmazenamento($session)) {
            return $response;
        }

        $this->addCookieToResponse($response, $session);

        $this->saveSession($request);

        return $response;
    }

    private function existeNoArmazenamento(Session $session): bool
    {
        return $session->getHandler()->read($session->getId()) !== '';
    }
}
