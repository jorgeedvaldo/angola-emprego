<?php

namespace App\Http\Controllers;

use App\Services\PresencaOnline;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * O aviso de "ainda estou aqui" que cada página aberta, com sessão iniciada,
 * manda de minuto a minuto.
 *
 * Não faz nenhuma consulta à base de dados, de propósito: o id do utilizador
 * lê-se directamente da sessão, sem carregar o modelo (que era uma consulta por
 * aviso), e a sessão vive em ficheiros. Ver App\Services\PresencaOnline.
 *
 * Quem não tem sessão iniciada não é registado: só se contam os cadastrados.
 */
class PresencaController extends Controller
{
    public function ping(Request $request, PresencaOnline $presenca)
    {
        $id = $request->session()->get(Auth::guard('web')->getName());

        if (is_numeric($id)) {
            $presenca->registar((int) $id);
        }

        return response()->noContent();
    }
}
