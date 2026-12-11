<?php

namespace App\Services;

use Illuminate\Support\Str;

class InstitutionBranding
{
    private static ?string $catalogSignature = null;

    private static array $catalogIndex = [];

    public static function normalize(string $name): string
    {
        $name = str_replace('&', ' and ', mb_strtolower(Str::ascii($name)));
        $name = preg_replace('/\b(incorporated|corporation|company|limited|inc|corp|ltd|co|the)\b/', ' ', $name);

        return preg_replace('/[^a-z0-9]/', '', $name);
    }

    public static function find(string $name): ?array
    {
        $clean = preg_replace('/\s+(headlines|feed|fuel report\s+\d+)$/i', '', $name);
        $key = self::normalize($clean);
        $entries = config('institutions.logos', []);
        $signature = hash('xxh128', serialize($entries));
        if ($signature !== self::$catalogSignature) {
            self::$catalogIndex = [];
            foreach ($entries as $entry) {
                $persistent = str_starts_with($entry['url'], '/identity/') && config('sahodcheck.brandmark_dir');
                $path = $persistent ? config('sahodcheck.brandmark_dir').'/assets/'.basename($entry['url']) : public_path(ltrim($entry['url'], '/'));
                if ((! $persistent && ! str_starts_with($entry['url'], '/assets/')) || ! is_file($path)) {
                    continue;
                }
                foreach ([$entry['name'], $entry['match'] ?? $entry['name'], ...($entry['aliases'] ?? [])] as $alias) {
                    self::$catalogIndex[self::normalize($alias)] = $entry;
                }
            }
            self::$catalogSignature = $signature;
        }
        if (isset(self::$catalogIndex[$key])) {
            return self::$catalogIndex[$key];
        }
        foreach (['BSP', 'DBM', 'DOE', 'BIR', 'SSS', 'PhilHealth'] as $institution) {
            if (preg_match('/^'.preg_quote($institution, '/').'\b/i', $clean)) {
                return self::$catalogIndex[self::normalize($institution)] ?? null;
            }
        }

        return null;
    }

    public static function initials(string $name): string
    {
        $words = preg_split('/\s+/', preg_replace('/[^\p{L}\p{N}\s]/u', ' ', $name), -1, PREG_SPLIT_NO_EMPTY);
        $words = array_values(array_filter($words, fn ($word) => ! in_array(mb_strtolower($word), ['of', 'the', 'a', 'inc', 'corporation'])));
        if (isset($words[0]) && preg_match('/^[A-Z0-9]{2,6}$/', $words[0])) {
            return $words[0];
        }

        return mb_strtoupper(implode('', array_map(fn ($word) => mb_substr($word, 0, 1), array_slice($words, 0, 2))));
    }

    public static function searchTerms(string $name): string
    {
        $entry = self::find($name);

        return implode(' ', array_unique([$name, $entry['name'] ?? '', ...($entry['aliases'] ?? [])]));
    }
}
