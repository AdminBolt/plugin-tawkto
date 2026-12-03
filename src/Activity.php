<?php

declare(strict_types=1);

namespace AdminBolt\TawkTo;

use AdminBolt\Plugin\Storage\Store;

/**
 * Who opened the Live Chat page, and what tawk.to said when last checked.
 */
final class Activity
{
    private const RECENT_LIMIT = 10;

    public function __construct(private readonly Store $store)
    {
    }

    /** Somebody opened the page. Whether they then wrote is in {@see Inbox}. */
    public function opened(string $account, string $name): void
    {
        $recent = [['account' => $account, 'name' => $name, 'at' => gmdate('c')], ...$this->recent()];

        $this->store->merge([
            'opens_by_day' => Days::count($this->byDay(), gmdate('Y-m-d')),
            'recent' => array_slice($recent, 0, self::RECENT_LIMIT),
        ]);
    }

    /** @return array<string, int> */
    public function byDay(): array
    {
        $byDay = $this->store->get('opens_by_day', []);

        return is_array($byDay) ? $byDay : [];
    }

    /** @return list<array<string, mixed>> */
    public function recent(): array
    {
        $recent = $this->store->get('recent', []);

        return is_array($recent) ? array_values($recent) : [];
    }

    public function forgetRecent(): void
    {
        $this->store->forget('recent');
    }

    public function recordCheck(bool $reachable, string $message): void
    {
        $this->store->put('check', ['reachable' => $reachable, 'message' => $message, 'at' => gmdate('c')]);
    }

    /** @return array{reachable: bool, message: string, at: string}|null */
    public function lastCheck(): ?array
    {
        $check = $this->store->get('check');

        return is_array($check) && isset($check['reachable'], $check['message'], $check['at']) ? $check : null;
    }

    /** It describes the settings as they were. */
    public function forgetCheck(): void
    {
        $this->store->forget('check');
    }
}
