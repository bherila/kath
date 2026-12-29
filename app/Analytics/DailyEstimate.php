<?php

namespace App\Analytics;

// A HyperLogLog sketch per day and subject. Store only 1,024 maximum ranks,
// with no list of identifiers, hashes or individual visits.
final class DailyEstimate
{
    private const int SIZE = 1024;

    public static function add(?string $registers, string $day, string $subject, string $id): string
    {
        $registers ??= str_repeat(chr(0), self::SIZE);
        $hash = hash_hmac('sha256', "kath-count|$day|$subject|$id", config('app.key'), true);
        $parts = unpack('nindex/Nbits', $hash);
        $index = $parts['index'] % self::SIZE;
        // 1 + leading zeroes in the next 32 random bits.
        $rank = $parts['bits'] === 0 ? 33 : 33 - strlen(decbin($parts['bits']));
        $registers[$index] = chr(max(ord($registers[$index]), $rank));

        return $registers;
    }

    public static function count(string $registers): int
    {
        $m = self::SIZE;
        $frequencies = count_chars($registers, 1);
        $zeros = $frequencies[0] ?? 0;
        $sum = 0;
        foreach ($frequencies as $rank => $number) {
            $sum += $number * 2 ** -$rank;
        }
        $estimate = 0.7213 / (1 + 1.079 / $m) * $m * $m / $sum;

        // Linear counting is more accurate for small populations.
        if ($estimate <= 2.5 * $m && $zeros > 0) {
            $estimate = $m * log($m / $zeros);
        }

        return (int) round($estimate);
    }
}
