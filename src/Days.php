<?php

declare(strict_types=1);

namespace AdminBolt\TawkTo;

/**
 * Counts per day, for the overview's chart. Days are UTC.
 */
final class Days
{
    public const KEPT = 14;

    /**
     * @param  array<string, int> $byDay
     * @return array<string, int>
     */
    public static function count(array $byDay, string $day): array
    {
        $byDay[$day] = ($byDay[$day] ?? 0) + 1;
        krsort($byDay);

        return array_slice($byDay, 0, self::KEPT, true);
    }

    /** @return list<string> the last fourteen days, oldest first */
    public static function recent(): array
    {
        return array_map(
            static fn (int $ago): string => gmdate('Y-m-d', time() - $ago * 86400),
            range(self::KEPT - 1, 0)
        );
    }

    /**
     * @param  array<string, int> $byDay
     * @return list<int> one number for each of {@see self::recent()}
     */
    public static function series(array $byDay): array
    {
        return array_map(static fn (string $day): int => (int) ($byDay[$day] ?? 0), self::recent());
    }
}
