<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'mailgun' => [
        'domain' => env('MAILGUN_DOMAIN'),
        'secret' => env('MAILGUN_SECRET'),
        'endpoint' => env('MAILGUN_ENDPOINT', 'api.mailgun.net'),
        'scheme' => 'https',
    ],

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect' => env('GOOGLE_REDIRECT_URL'),
    ],

    'maileroo' => [
        'api_key' => env('MAILEROO_API_KEY'),
        'endpoint' => env('MAILEROO_ENDPOINT', 'https://smtp.maileroo.com/api/v2/emails'),
        'from_address' => env('MAILEROO_FROM_ADDRESS', env('MAIL_FROM_ADDRESS')),
        'from_name' => env('MAILEROO_FROM_NAME', env('MAIL_FROM_NAME', 'Angola Emprego')),
    ],

    'analisecv' => [
        'url' => env('ANALISECV_URL'),
        'api_key' => env('ANALISECV_API_KEY'),
    ],

    /*
     * Qual o motor de pontuação do analisador público: 'vectores' ou 'jev'.
     * Ver App\Services\Cv\CvEngine.
     */
    'cv_analyzer_engine' => env('CV_ANALYZER_ENGINE', 'vectores'),

    /*
     * JEV, da TypeSafe — o motor alternativo de pontuação do analisador público.
     *
     * O modelo fica configurável para se poder fixar uma versão: o alias
     * jev-latest muda quando sai uma versão nova, e com ele mudam as
     * pontuações. Para fixar: JEV_MODEL=jev-1.13.0.
     */
    /*
    | Google AdSense. O ID do editor (ca-pub-…) que carrega o script e identifica
    | os blocos. Se a conta mudar, muda-se aqui e não em cada vista. O que se
    | mostra, e onde, decide-se no painel de admin: ver App\Support\Anuncios.
    */
    'adsense' => [
        'client' => env('ADSENSE_CLIENT', 'ca-pub-2118765549976668'),
    ],

    'jev' => [
        'api_key' => env('JEV_API_KEY'),
        'url' => env('JEV_URL', 'https://api.typesafe.ai'),
        'endpoint' => env('JEV_ENDPOINT', '/v1/systemone'),
        'model' => env('JEV_MODEL', 'jev-latest'),
        'timeout' => (int) env('JEV_TIMEOUT', 60),
        'tentativas' => (int) env('JEV_TENTATIVAS', 3),
    ],

];
