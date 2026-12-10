<?php

declare(strict_types=1);

namespace AdminBolt\TawkTo;

use AdminBolt\Plugin\Plugin;
use AdminBolt\Plugin\Storage\Store;

/**
 * Who opened the Live Chat page, and what tawk.to said when last checked.
 */
final class Activity
{
    private const RECENT_LIMIT = 10;

    public function __construct(private readonly Plugin $plugin)
    {
    }

    /** Somebody opened the page. Whether they then wrote is in {@see Inbox}. */
    public function opened(string $account, string $name): void
    {
        // Visits arrive side by side and a store is written whole, so the
        // read and the write happen under one lock, on a store read afresh.
        $this->locked(static function (Store $store) use ($account, $name): void {
            $byDay = $store->get('opens_by_day', []);
            $recent = $store->get('recent', []);
            $recent = [['account' => $account, 'name' => $name, 'at' => gmdate('c')], ...(is_array($recent) ? array_values($recent) : [])];

            $store->merge([
                'opens_by_day' => Days::count(is_array($byDay) ? $byDay : [], gmdate('Y-m-d')),
                'recent' => array_slice($recent, 0, self::RECENT_LIMIT),
            ]);
        });
    }

    /** @param callable(Store): void $change */
    private function locked(callable $change): void
    {
        $directory = $this->plugin->config()->path('data');

        if (!is_dir($directory)) {
            @mkdir($directory, 0o700, true);
        }

        $lock = fopen($directory . '/activity.lock', 'c');

        if ($lock === false) {
            throw new \RuntimeException('The plugin data directory is not writable.');
        }

        try {
            flock($lock, LOCK_EX);
            $change($this->plugin->store());
        } finally {
            fclose($lock);
        }
    }

    /** @return array<string, int> */
    public function byDay(): array
    {
        $byDay = $this->plugin->store()->get('opens_by_day', []);

        return is_array($byDay) ? $byDay : [];
    }

    /** @return list<array<string, mixed>> */
    public function recent(): array
    {
        $recent = $this->plugin->store()->get('recent', []);

        return is_array($recent) ? array_values($recent) : [];
    }

    public function forgetRecent(): void
    {
        $this->locked(static fn (Store $store) => $store->forget('recent'));
    }

    /** The visit counts and the list of recent visits. */
    public function forgetVisits(): void
    {
        $this->locked(static function (Store $store): void {
            $store->forget('recent');
            $store->forget('opens_by_day');
        });
    }

    public function recordCheck(bool $reachable, string $message): void
    {
        $check = ['reachable' => $reachable, 'message' => $message, 'at' => gmdate('c')];

        $this->locked(static fn (Store $store) => $store->put('check', $check));
    }

    /** @return array{reachable: bool, message: string, at: string}|null */
    public function lastCheck(): ?array
    {
        $check = $this->plugin->store()->get('check');

        return is_array($check) && isset($check['reachable'], $check['message'], $check['at']) ? $check : null;
    }

    /** It describes the settings as they were. */
    public function forgetCheck(): void
    {
        $this->locked(static fn (Store $store) => $store->forget('check'));
    }
}
