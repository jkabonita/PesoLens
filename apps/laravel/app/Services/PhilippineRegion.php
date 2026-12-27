<?php

namespace App\Services;

class PhilippineRegion
{
    public const NAMES = ['NCR' => 'Metro Manila', 'CAR' => 'Cordillera', 'I' => 'Ilocos Region', 'II' => 'Cagayan Valley', 'III' => 'Central Luzon', 'IV-A' => 'CALABARZON', 'IV-B' => 'MIMAROPA', 'V' => 'Bicol Region', 'VI' => 'Western Visayas', 'NIR' => 'Negros Island', 'VII' => 'Central Visayas', 'VIII' => 'Eastern Visayas', 'IX' => 'Zamboanga Peninsula', 'X' => 'Northern Mindanao', 'XI' => 'Davao Region', 'XII' => 'SOCCSKSARGEN', 'CARAGA' => 'Caraga', 'BARMM' => 'Bangsamoro'];

    public function resolve(array $address): ?string
    {
        if (strtoupper($address['country_code'] ?? '') !== 'PH') {
            return null;
        }
        $province = strtolower($address['province'] ?? '');
        $city = strtolower($address['city'] ?? '');
        // Province overrides older provider region assignments for the restored NIR.
        if (preg_match('/negros (occidental|oriental)|siquijor/', $province.' '.$city.' '.strtolower($address['region'] ?? ''))) {
            return 'NIR';
        }
        $label = strtolower(trim($address['region'] ?? $address['state'] ?? ''));
        // IPWhois appends a designation, e.g. "Calabarzon (Region IV-A)".
        // Match the remaining place name against the same explicit aliases.
        $label = preg_replace('/\s*\((?:region\s+[ivx]+(?:-?[ab])?|ncr|car|barmm|nir)\)$/', '', $label);
        $aliases = [
            'NCR' => ['metro manila', 'national capital region'], 'CAR' => ['cordillera administrative region', 'cordillera'],
            'I' => ['ilocos region', 'ilocos'], 'II' => ['cagayan valley'], 'III' => ['central luzon'],
            'IV-A' => ['calabarzon'], 'IV-B' => ['mimaropa'], 'V' => ['bicol region', 'bicol'],
            'VI' => ['western visayas'], 'NIR' => ['negros island region', 'negros island'], 'VII' => ['central visayas'],
            'VIII' => ['eastern visayas'], 'IX' => ['zamboanga peninsula'], 'X' => ['northern mindanao'],
            'XI' => ['davao region', 'davao'], 'XII' => ['soccsksargen'], 'CARAGA' => ['caraga'],
            'BARMM' => ['bangsamoro autonomous region in muslim mindanao', 'bangsamoro', 'autonomous region in muslim mindanao'],
        ];
        foreach ($aliases as $code => $names) {
            if (in_array($label, $names, true)) {
                return $code;
            }
        }
        $provinces = [
            'CAR' => ['abra', 'apayao', 'benguet', 'ifugao', 'kalinga', 'mountain province'],
            'I' => ['ilocos norte', 'ilocos sur', 'la union', 'pangasinan'], 'II' => ['batanes', 'cagayan', 'isabela', 'nueva vizcaya', 'quirino'],
            'III' => ['aurora', 'bataan', 'bulacan', 'nueva ecija', 'pampanga', 'tarlac', 'zambales'],
            'IV-A' => ['batangas', 'cavite', 'laguna', 'quezon', 'rizal'], 'IV-B' => ['marinduque', 'occidental mindoro', 'oriental mindoro', 'palawan', 'romblon'],
            'V' => ['albay', 'camarines norte', 'camarines sur', 'catanduanes', 'masbate', 'sorsogon'],
            'VI' => ['aklan', 'antique', 'capiz', 'guimaras', 'iloilo'], 'VII' => ['bohol', 'cebu'],
            'VIII' => ['biliran', 'eastern samar', 'leyte', 'northern samar', 'samar', 'southern leyte'],
            'IX' => ['zamboanga del norte', 'zamboanga del sur', 'zamboanga sibugay'],
            'X' => ['bukidnon', 'camiguin', 'lanao del norte', 'misamis occidental', 'misamis oriental'],
            'XI' => ['davao de oro', 'davao del norte', 'davao del sur', 'davao occidental', 'davao oriental'],
            'XII' => ['cotabato', 'north cotabato', 'sarangani', 'south cotabato', 'sultan kudarat'],
            'CARAGA' => ['agusan del norte', 'agusan del sur', 'dinagat islands', 'surigao del norte', 'surigao del sur'],
            'BARMM' => ['basilan', 'lanao del sur', 'maguindanao del norte', 'maguindanao del sur', 'tawi-tawi'],
        ];
        foreach ($provinces as $code => $names) {
            if (in_array($province, $names, true) || in_array($label, $names, true)) {
                return $code;
            }
        }

        return null;
    }
}
