<?php

namespace App\Services;

final class FuelChange
{
    public static function valid(array $row): bool
    {
        if (empty($row['period'])) {
            return false;
        }
        if (isset($row['value'])) {
            return is_numeric($row['value']) && abs($row['value']) < 100 && ! isset($row['value_min']) && ! isset($row['value_max']);
        }
        $min = $row['value_min'] ?? null;
        $max = $row['value_max'] ?? null;

        return is_numeric($min) && is_numeric($max) && $min <= $max && $min * $max > 0 && max(abs($min), abs($max)) < 100;
    }

    public static function label(array $row): string
    {
        $amount = fn ($value) => ($value < 0 ? '−' : '+').'₱'.number_format(abs($value), 2);

        return isset($row['value']) ? $amount($row['value']) : $amount($row['value_min']).' to '.$amount($row['value_max']);
    }
}
