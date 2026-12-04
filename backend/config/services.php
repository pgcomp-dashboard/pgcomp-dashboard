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
    'mini_extrator' => [
        'url' => env('MINI_EXTRATOR_URL', 'http://scriptlattes:8000'),
    ],
    // E-mail da coordenação que recebe as solicitações de banca enviadas (vazio = ninguém).
    'pgcomp' => [
        'coordination_email' => env('PGCOMP_COORDINATION_EMAIL'),
        // Lista que recebe cada solicitação no envio (vazio = grava e avisa na tela).
        'defense_list_email' => env('PGCOMP_DEFENSE_LIST_EMAIL'),
    ],

];
