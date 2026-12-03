<?php

namespace App\Support;

/** Countries for registrant details (ISO 3166-1 alpha-2, as ResellerClub expects) with their dialling codes. */
class Countries
{
    public const LIST = [
        'NG' => ['Nigeria', '234'], 'GH' => ['Ghana', '233'], 'KE' => ['Kenya', '254'], 'ZA' => ['South Africa', '27'], 'CM' => ['Cameroon', '237'],
        'BJ' => ['Benin', '229'], 'TG' => ['Togo', '228'], 'CI' => ["Côte d'Ivoire", '225'], 'SN' => ['Senegal', '221'], 'LR' => ['Liberia', '231'],
        'SL' => ['Sierra Leone', '232'], 'GM' => ['Gambia', '220'], 'EG' => ['Egypt', '20'], 'MA' => ['Morocco', '212'], 'RW' => ['Rwanda', '250'],
        'UG' => ['Uganda', '256'], 'TZ' => ['Tanzania', '255'], 'ET' => ['Ethiopia', '251'], 'AO' => ['Angola', '244'], 'GQ' => ['Equatorial Guinea', '240'],
        'GB' => ['United Kingdom', '44'], 'IE' => ['Ireland', '353'], 'US' => ['United States', '1'], 'CA' => ['Canada', '1'], 'DE' => ['Germany', '49'],
        'FR' => ['France', '33'], 'NL' => ['Netherlands', '31'], 'BE' => ['Belgium', '32'], 'ES' => ['Spain', '34'], 'IT' => ['Italy', '39'], 'PT' => ['Portugal', '351'],
        'NO' => ['Norway', '47'], 'SE' => ['Sweden', '46'], 'DK' => ['Denmark', '45'], 'CH' => ['Switzerland', '41'], 'GR' => ['Greece', '30'], 'CY' => ['Cyprus', '357'],
        'MT' => ['Malta', '356'], 'AE' => ['United Arab Emirates', '971'], 'SA' => ['Saudi Arabia', '966'], 'QA' => ['Qatar', '974'], 'TR' => ['Türkiye', '90'],
        'IN' => ['India', '91'], 'CN' => ['China', '86'], 'SG' => ['Singapore', '65'], 'MY' => ['Malaysia', '60'], 'PH' => ['Philippines', '63'], 'JP' => ['Japan', '81'],
        'KR' => ['South Korea', '82'], 'AU' => ['Australia', '61'], 'NZ' => ['New Zealand', '64'], 'BR' => ['Brazil', '55'], 'MX' => ['Mexico', '52'],
    ];

    public static function options(): array { return array_map(fn ($c) => $c[0], self::LIST); }
    public static function dial(string $iso): string { return self::LIST[strtoupper($iso)][1] ?? ''; }
}
