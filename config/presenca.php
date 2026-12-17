<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Quem está online
    |--------------------------------------------------------------------------
    |
    | Só se contam os utilizadores cadastrados. Cada página aberta no browser
    | por alguém com sessão iniciada avisa o servidor, de tempos a tempos, de
    | que ainda está lá (public/assets/js/presenca.js). Quem avisou dentro da
    | `janela` conta como online. Os visitantes sem conta nem avisam.
    |
    | Não há websocket: o alojamento partilhado não deixa correr um servidor
    | permanente, e para contar pessoas um aviso por minuto chega e sobra.
    |
    */

    // Quantos segundos sem aviso até alguém deixar de contar como online. Tem
    // de ser bem maior do que o intervalo, porque os browsers abrandam os
    // temporizadores dos separadores em segundo plano.
    'janela' => (int) env('PRESENCA_JANELA', 180),

    // De quantos em quantos segundos cada página avisa que está aberta.
    'intervalo' => (int) env('PRESENCA_INTERVALO', 60),

    // Onde ficam os registos. Ficheiros e não base de dados, de propósito: o
    // alojamento só dá 30 ligações ao MySQL, e um aviso por minuto de cada
    // utilizador ia comer-lhas.
    'pasta' => env('PRESENCA_PASTA'),

];
