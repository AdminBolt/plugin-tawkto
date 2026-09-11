<?php

declare(strict_types=1);

namespace AdminBolt\TawkTo;

use AdminBolt\Plugin\Storage\Store;

/**
 * What this plugin knows about itself, for the operator's page.
 *
 * An installed chat widget is nearly invisible from the panel: the
 * conversations live in tawk.to, not here. The two questions an operator
 * still has to answer from the panel are whether customers are finding it and
 * whether it is configured correctly, so those are the two things kept.
 *
 * Deliberately small. Who opened the chat page and when, the last ten of
 * them, and what tawk.to said the last time the configuration was checked.
 * Not the conversations, which are tawk.to's and are not the panel's to keep
 * a shadow copy of.
 */
final class Activity
{
    private const RECENT_LIMIT = 10;
    private const DAYS_KEPT = 14;

    public function __construct(private readonly Store $store)
    {
    }

    /**
     * Somebody opened the live chat page.
     *
     * "Opened the page", not "started a chat": whether they typed anything is
     * between them and tawk.to, and a counter here that claimed otherwise
     * would be the kind of number an operator makes a decision on.
     */
    public function opened(?string $account, ?string $name, bool $identified): void
    {
        $today = $this->today();

        $byDay = $this->byDay();
        $byDay[$today] = ($byDay[$today] ?? 0) + 1;

        $recent = array_slice(
            [
                [
                    // Its own id rather than the timestamp: two customers
                    // opening chat in the same second are two rows, and a
                    // table whose keys collide draws one of them.
                    'id' => bin2hex(random_bytes(6)),
                    'account' => $account ?? 'unknown',
                    'name' => $name ?? '',
                    'identified' => $identified,
                    'at' => gmdate('c'),
                ],
                ...$this->recent(),
            ],
            0,
            self::RECENT_LIMIT
        );

        $this->store->merge([
            'opens_total' => $this->total() + 1,
            'opens_by_day' => $this->trim($byDay),
            'recent' => $recent,
        ]);
    }

    public function total(): int
    {
        return (int) $this->store->get('opens_total', 0);
    }

    public function openedToday(): int
    {
        return (int) ($this->byDay()[$this->today()] ?? 0);
    }

    /** @return list<array<string, mixed>> */
    public function recent(): array
    {
        $recent = $this->store->get('recent', []);

        return is_array($recent) ? array_values($recent) : [];
    }

    public function lastOpenedAt(): ?string
    {
        $at = $this->recent()[0]['at'] ?? null;

        return is_string($at) ? $at : null;
    }

    public function forget(): void
    {
        $this->store->forget('recent');
    }

    /**
     * What tawk.to answered the last time an operator pressed Check.
     *
     * Kept because the answer is worth reading on the page afterwards, and a
     * check that has to be repeated to be read is a check nobody repeats.
     */
    public function recordCheck(bool $reachable, string $message): void
    {
        $this->store->put('check', [
            'reachable' => $reachable,
            'message' => $message,
            'at' => gmdate('c'),
        ]);
    }

    /** @return array{reachable: bool, message: string, at: string}|null */
    public function lastCheck(): ?array
    {
        $check = $this->store->get('check');

        if (!is_array($check) || !isset($check['message'], $check['at'])) {
            return null;
        }

        return [
            'reachable' => (bool) ($check['reachable'] ?? false),
            'message' => (string) $check['message'],
            'at' => (string) $check['at'],
        ];
    }

    /** Thrown away whenever the settings change: it describes the old ones. */
    public function forgetCheck(): void
    {
        $this->store->forget('check');
    }

    /** @return array<string, int> */
    private function byDay(): array
    {
        $byDay = $this->store->get('opens_by_day', []);

        return is_array($byDay) ? $byDay : [];
    }

    /**
     * @param  array<string, int> $byDay
     * @return array<string, int>
     */
    private function trim(array $byDay): array
    {
        krsort($byDay);

        return array_slice($byDay, 0, self::DAYS_KEPT, true);
    }

    private function today(): string
    {
        return gmdate('Y-m-d');
    }
}
