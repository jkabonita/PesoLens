<?php

namespace App\Services;

use Carbon\Carbon;

class CryptoChart
{
    public static function build(array $prices, int $hours): ?array
    {
        if (count($prices) < 2) {
            return null;
        }
        $end = (float) $prices[array_key_last($prices)][0];
        $prices = array_values(array_filter($prices, fn ($p) => $p[0] >= $end - $hours * 3600000));
        if (count($prices) < 2) {
            return null;
        }
        $start = (float) $prices[0][0];
        $low = min(array_column($prices, 1));
        $high = max(array_column($prices, 1));
        $padding = max(($high - $low) * 0.08, $high * 0.000001);
        $floor = max(0, $low - $padding);
        $ceiling = $high + $padding;
        $points = array_map(fn ($p) => [
            'x' => round(54 + ($p[0] - $start) / max(1, $end - $start) * 542, 2),
            'y' => round(18 + ($ceiling - $p[1]) / ($ceiling - $floor) * 158, 2),
            'price' => $p[1],
            'time' => Carbon::createFromTimestampMs($p[0], 'Asia/Manila')->format('M j, Y · g:i A').' PHT',
        ], $prices);

        return [
            'points' => $points, 'path' => implode(' ', array_map(fn ($p) => $p['x'].','.$p['y'], $points)),
            'low' => $low, 'high' => $high, 'floor' => $floor, 'ceiling' => $ceiling,
            'start' => Carbon::createFromTimestampMs($start, 'Asia/Manila')->format('M j · H:i'),
            'end' => Carbon::createFromTimestampMs($end, 'Asia/Manila')->format('M j · H:i'),
            'change' => ($prices[array_key_last($prices)][1] / $prices[0][1] - 1) * 100,
        ];
    }
}
