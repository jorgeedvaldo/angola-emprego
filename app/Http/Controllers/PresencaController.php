<?php

namespace App\Http\Controllers;

use App\Services\PresencaOnline;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * O aviso de "ainda estou aqui" que cada página aberta manda de minuto a minuto.
 *
 * Não faz nenhuma consulta à base de dados, de propósito: o id do utilizador
 * lê-se directamente da sessão, sem carregar o modelo (que era uma consulta por
 * aviso), e a sessão vive em ficheiros. Ver App\Services\PresencaOnline.
 */
class PresencaController extends Controller
{
    public function ping(Request $request, PresencaOnline $presenca)
    {
        $id = $request->session()->get(Auth::guard('web')->getName());

        $presenca->registar(is_numeric($id) ? (int) $id : null, $this->identificadorDoBrowser($request));

        return response()->noContent();
    }

    /**
     * Quem é este browser, de maneira a sobreviver ao login.
     *
     * O Laravel muda o id da sessão quando alguém inicia sessão (é uma defesa
     * contra fixação de sessão), por isso o id da sessão não serve para
     * reconhecer que o visitante de há um instante e o utilizador de agora são
     * a mesma pessoa — cada login deixava um visitante fantasma. O JavaScript
     * guarda um identificador próprio no browser e manda-o em cada aviso.
     *
     * Vem do cliente, por isso só se aceita com a forma esperada; senão cai no
     * id da sessão, que é pior mas nunca está errado.
     */
    private function identificadorDoBrowser(Request $request): string
    {
        $enviado = (string) $request->input('v');

        return preg_match('/^[a-f0-9]{16,64}$/', $enviado) ? $enviado : $request->session()->getId();
    }
}
