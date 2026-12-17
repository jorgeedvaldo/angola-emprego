<?php

namespace App\Http\Middleware;

use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken as Middleware;

class VerifyCsrfToken extends Middleware
{
    /**
     * The URIs that should be excluded from CSRF verification.
     *
     * @var array<int, string>
     */
    protected $except = [
        // O aviso de presença só marca "esta sessão está aberta" — não muda
        // nada que importe. Com token, uma página aberta há mais tempo do que a
        // sessão deixava de contar e enchia os registos de erros 419.
        'presenca',
    ];
}
