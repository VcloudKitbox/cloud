<?php

/*
| The hosting store: what is sold through ResellerClub and how each product is ordered.
|
| product_key  the key ResellerClub uses in products/customer-price and products/plan-details. Several candidates may be listed:
|              the first one your RC account actually returns is used (run `php artisan store:check` to see every key your account has).
| api          HTTP API path ({api}/add.json, {api}/renew.json, {api}/details.json, {api}/orderid.json).
| driver       "http" (classic HTTP API) or "rest" (RC's newer REST endpoints, used by WordPress hosting).
| price_unit   how RC quotes the prices for each term: "month" (price per month for that term, RC's usual way) or "term" (the whole term).
| terms        months offered at checkout (only terms RC actually prices are shown).
| per_account  priced per mailbox (business email): RC prices by account-count range.
*/
return [
    'products' => [
        'hosting' => [
            'label' => 'Web Hosting', 'icon' => 'server', 'kind' => 'hosting',
            'blurb' => 'cPanel Linux hosting with free email, one-click apps and daily backups.',
            'product_key' => ['singledomainhostinglinuxus'], 'api' => 'singledomainhosting/linux/us', 'driver' => 'http',
            'price_unit' => 'month', 'terms' => [1, 3, 6, 12, 24, 36],
        ],
        'wordpress' => [
            'label' => 'WordPress Hosting', 'icon' => 'globe', 'kind' => 'hosting',
            'blurb' => 'Managed WordPress on fast servers, with WordPress pre-installed and kept up to date.',
            'product_key' => ['wordpresshostingusa'], 'api' => 'restapi/product/wordpresshostingusa', 'driver' => 'rest',
            'price_unit' => 'month', 'terms' => [1, 3, 6, 12, 24, 36],
        ],
        'email' => [
            'label' => 'Business Email', 'icon' => 'mail', 'kind' => 'email',
            'blurb' => 'Professional email at your own domain, with webmail, calendar and mobile sync.',
            'product_key' => ['eeliteus'], 'api' => 'eelite/us', 'driver' => 'http',
            'price_unit' => 'month', 'terms' => [1, 3, 6, 12, 24, 36], 'per_account' => true, 'max_accounts' => 500,
        ],
        'ssl' => [
            'label' => 'SSL Certificates', 'icon' => 'lock', 'kind' => 'ssl',
            'blurb' => 'The padlock in the browser: encrypt your site and show visitors it is really you.',
            'product_key' => ['sslcert'], 'api' => 'sslcert', 'driver' => 'http',
            'price_unit' => 'month', 'terms' => [12, 24, 36],
        ],
        'vps' => [
            'label' => 'VPS Servers', 'icon' => 'zap', 'kind' => 'vps',
            'blurb' => 'Your own KVM virtual server with full root access and SSD storage.',
            'product_key' => ['virtualserverlinuxus', 'vpslinuxus'], 'api' => 'virtualserver/linux/us', 'driver' => 'http',
            'price_unit' => 'month', 'terms' => [1, 3, 6, 12, 24, 36],
            'os' => ['alma_9' => 'AlmaLinux 9', 'alma_8' => 'AlmaLinux 8', 'rocky_9' => 'Rocky Linux 9', 'rocky_8' => 'Rocky Linux 8', 'ubuntu_22' => 'Ubuntu 22.04', 'ubuntu_20' => 'Ubuntu 20.04'],
        ],
    ],

    // Contact ids RC wants as -1 for some registries (admin / tech / billing contacts are not used there).
    'no_admin_contact' => ['eu', 'ru', 'uk', 'co.uk', 'org.uk', 'me.uk'],
    'no_tech_contact' => ['eu', 'fr', 'ru', 'uk', 'co.uk', 'org.uk', 'me.uk'],
    'no_billing_contact' => ['berlin', 'ca', 'eu', 'fr', 'nl', 'nz', 'ru', 'uk', 'co.uk', 'org.uk', 'me.uk', 'london'],

    // How long prices and plan lists from RC are cached (seconds). "Refresh Prices" in Settings clears it.
    'cache_seconds' => 21600,
];
