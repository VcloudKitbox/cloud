<?php

return [
    'two_factor' => [
        // Everyone in Vcloud-Kitbox Contracts signs in with an authenticator code: it holds customer contracts and card authorisations.
        'required' => (bool) env('TWO_FACTOR_REQUIRED', true),
        'issuer' => env('TWO_FACTOR_ISSUER', 'Vcloud-Kitbox Contracts'),
        'trust_days' => (int) env('TWO_FACTOR_TRUST_DAYS', 30),
    ],
];
