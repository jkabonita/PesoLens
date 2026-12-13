<?php

namespace App\Services;

class Affordability
{
    public function calculate(float $dailyWage, float $annualFood, float $annualPoverty, int $household, int $earners, int $paidDays): array
    {
        if (min($dailyWage, $annualFood, $annualPoverty, $household, $earners, $paidDays) <= 0) {
            throw new \InvalidArgumentException('All inputs must be positive.');
        }
        // Monetary results are rounded only at output; this demo uses floating point, not payroll accounting.
        $food = $annualFood / 12 * $household;
        $basic = $annualPoverty / 12 * $household;
        $income = $dailyWage * $paidDays * $earners;

        return [
            'method' => 'observed-threshold-v1',
            'monthly_food_php' => round($food, 2),
            'monthly_basic_needs_php' => round($basic, 2),
            'household_gross_monthly_php' => round($income, 2),
            'food_workdays' => round($food / ($dailyWage * $earners), 4),
            'basic_needs_workdays' => round($basic / ($dailyWage * $earners), 4),
            'food_income_share_percent' => round(100 * $food / $income, 4),
        ];
    }
}
