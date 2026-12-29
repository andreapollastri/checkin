<?php

return [

    /*
    |--------------------------------------------------------------------------
    | CSP safe
    |--------------------------------------------------------------------------
    |
    | Livewire ships two builds of Alpine. The usual one turns the expressions
    | written in the templates into functions, which a Content-Security-Policy
    | allows only with 'unsafe-eval'. This one reads them with a parser of its
    | own: the policy of every page can then leave 'unsafe-eval' out
    | (App\Http\Middleware\SecurityHeaders), and markup that slipped into a
    | page cannot be turned into code through an attribute either.
    |
    | What it asks in return: an expression in a template is a property, a
    | call, a comparison — anything longer lives in resources/js/app.js as a
    | named component (Alpine.data).
    |
    */

    'csp_safe' => (bool) env('CHECKIN_CSP_SAFE', true),

];
