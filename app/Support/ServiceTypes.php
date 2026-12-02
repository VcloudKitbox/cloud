<?php

namespace App\Support;

/** The services Vcloud-Kitbox bills, and the identifying fields kept for each. */
class ServiceTypes
{
    public const TYPES = [
        'starlink' => [
            'label' => 'Starlink', 'icon' => 'satellite', 'identifier' => 'Kit / Terminal ID',
            'fields' => ['service_line' => 'Service Line Number', 'dish_serial' => 'Dish Serial Number', 'router_id' => 'Router ID', 'account' => 'Starlink Account', 'data_cap' => 'Data Allowance'],
        ],
        'inmarsat' => [
            'label' => 'Inmarsat', 'icon' => 'globe', 'identifier' => 'SIM / ICCID',
            'fields' => ['msisdn' => 'Voice / Data Number (MSISDN)', 'imsi' => 'IMSI', 'terminal' => 'Terminal (e.g. FBB 250, Fleet Xpress)', 'imei' => 'Terminal Serial / IMEI', 'ocean_region' => 'Ocean Region'],
        ],
        'vsat' => [
            'label' => 'VSAT', 'icon' => 'dish', 'identifier' => 'Modem Serial / Remote ID',
            'fields' => ['satellite' => 'Satellite', 'band' => 'Band (C / Ku / Ka)', 'cir' => 'CIR (Down/Up)', 'mir' => 'MIR (Down/Up)', 'teleport' => 'Teleport / Hub', 'antenna' => 'Antenna'],
        ],
        'hosting' => [
            'label' => 'Hosting', 'icon' => 'server', 'identifier' => 'Domain / Server Name',
            'fields' => ['ip' => 'IP Address', 'specs' => 'Specification (vCPU / RAM / Disk)', 'location' => 'Data Centre', 'panel' => 'Control Panel', 'backup' => 'Backup Plan'],
        ],
        'other' => [
            'label' => 'Other', 'icon' => 'box', 'identifier' => 'Reference',
            'fields' => ['notes' => 'Notes'],
        ],
    ];

    public static function label(?string $t): string { return self::TYPES[$t]['label'] ?? ucfirst((string) $t); }
    public static function icon(?string $t): string { return self::TYPES[$t]['icon'] ?? 'box'; }
    public static function identifier(?string $t): string { return self::TYPES[$t]['identifier'] ?? 'Reference'; }
    public static function fields(?string $t): array { return self::TYPES[$t]['fields'] ?? []; }
    public static function options(): array { return array_map(fn ($t) => $t['label'], self::TYPES); }
}
