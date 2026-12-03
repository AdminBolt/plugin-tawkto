<?php

declare(strict_types=1);

namespace AdminBolt\TawkTo;

use AdminBolt\Plugin\Plugin;
use AdminBolt\Plugin\Storage\Store;

/**
 * The conversations and tickets tawk.to told this panel about.
 *
 * Enough of each to recognise it in a list. What was said stays in tawk.to,
 * apart from the start of a conversation's first message.
 *
 * tawk.to sends an event again when it is not sure it arrived, and events of
 * one chat may come in any order, so each is merged into what is known by id.
 */
final class Inbox
{
    private const FILE = 'inbox.json';
    private const LIMIT = 300;

    private function __construct(private readonly string $file)
    {
    }

    public static function for(Plugin $plugin): self
    {
        return new self($plugin->config()->path('data') . '/' . self::FILE);
    }

    /** @param array<string, mixed> $event */
    public function record(array $event): void
    {
        match ($event['event'] ?? null) {
            'chat:start' => $this->chat($event, $event['chatId'] ?? null, [
                'started_at' => self::time($event),
                'message' => self::text($event['message']['text'] ?? null, 140),
                ...self::visitor($event['visitor'] ?? null),
            ]),
            'chat:end' => $this->chat($event, $event['chatId'] ?? null, [
                'ended_at' => self::time($event),
                ...self::visitor($event['visitor'] ?? null),
            ]),
            'chat:transcript_created' => $this->chat($event, $event['chat']['id'] ?? null, [
                'answered' => self::answered($event['chat']['messages'] ?? null),
                ...self::visitor($event['chat']['visitor'] ?? null),
            ]),
            'ticket:create' => $this->ticket($event),
            default => null,
        };
    }

    /**
     * Newest first, each with the status the list shows.
     *
     * @return list<array<string, mixed>>
     */
    public function chats(): array
    {
        return array_map(
            static fn (array $chat): array => [...$chat, 'status' => self::status($chat)],
            $this->newest('chats', 'started_at')
        );
    }

    /** @return list<array<string, mixed>> newest first */
    public function tickets(): array
    {
        return $this->newest('tickets', 'created_at');
    }

    /** Conversations nobody answered, over the last so many days. */
    public function missed(int $days): int
    {
        $since = time() - $days * 86400;

        return count(array_filter(
            $this->chats(),
            static fn (array $chat): bool => $chat['status'] === 'Missed' && strtotime($chat['started_at']) >= $since
        ));
    }

    /** @return array<string, int> */
    public function chatsByDay(): array
    {
        return $this->list('chats_by_day');
    }

    /** @return array<string, int> */
    public function ticketsByDay(): array
    {
        return $this->list('tickets_by_day');
    }

    /** Whether tawk.to has ever reached this panel. */
    public function lastEventAt(): ?string
    {
        $at = $this->store()->get('last_event_at');

        return is_string($at) ? $at : null;
    }

    public function clearChats(): void
    {
        $this->locked(static fn (Store $store) => $store->forget('chats'));
    }

    public function clearTickets(): void
    {
        $this->locked(static fn (Store $store) => $store->forget('tickets'));
    }

    /**
     * @param array<string, mixed> $event
     * @param array<string, mixed> $known
     */
    private function chat(array $event, mixed $id, array $known): void
    {
        $this->put('chats', 'started_at', $id, $event, array_filter(
            $known,
            static fn (mixed $value): bool => $value !== null && $value !== ''
        ));
    }

    /** @param array<string, mixed> $event */
    private function ticket(array $event): void
    {
        $this->put('tickets', 'created_at', $event['ticket']['id'] ?? null, $event, [
            'number' => (int) ($event['ticket']['humanId'] ?? 0),
            'subject' => self::text($event['ticket']['subject'] ?? null, 200),
            'name' => self::text($event['requester']['name'] ?? null, 100),
            'email' => self::text($event['requester']['email'] ?? null, 200),
        ]);
    }

    /**
     * @param array<string, mixed> $event
     * @param array<string, mixed> $values
     */
    private function put(string $list, string $dated, mixed $id, array $event, array $values): void
    {
        if (!is_string($id) || $id === '' || strlen($id) > 100) {
            return;
        }

        $this->locked(static function (Store $store) use ($list, $dated, $id, $event, $values): void {
            $rows = (array) $store->get($list, []);
            $byDay = (array) $store->get($list . '_by_day', []);

            if (!isset($rows[$id])) {
                $byDay = Days::count($byDay, gmdate('Y-m-d', (int) strtotime(self::time($event))));
            }

            $rows[$id] = [...($rows[$id] ?? ['id' => $id, $dated => self::time($event)]), ...$values];

            uasort($rows, static fn (array $a, array $b): int => strtotime($b[$dated]) <=> strtotime($a[$dated]));

            $store->merge([
                $list => array_slice($rows, 0, self::LIMIT, true),
                $list . '_by_day' => $byDay,
                'last_event_at' => gmdate('c'),
            ]);
        });
    }

    /** @param array<string, mixed> $chat */
    private static function status(array $chat): string
    {
        return match (true) {
            isset($chat['answered']) => $chat['answered'] ? 'Answered' : 'Missed',
            isset($chat['ended_at']) => 'Ended',
            // The event that ends it can be lost; no chat lasts a day.
            strtotime($chat['started_at']) < time() - 86400 => 'Ended',
            default => 'Open',
        };
    }

    /** Whether an agent wrote anything. */
    private static function answered(mixed $messages): bool
    {
        foreach (is_array($messages) ? $messages : [] as $message) {
            if (($message['sender']['t'] ?? null) === 'a') {
                return true;
            }
        }

        return false;
    }

    /** @return array<string, string> */
    private static function visitor(mixed $visitor): array
    {
        return is_array($visitor) ? [
            'name' => self::text($visitor['name'] ?? null, 100),
            'email' => self::text($visitor['email'] ?? null, 200),
            'country' => self::text($visitor['country'] ?? null, 2),
        ] : [];
    }

    private static function text(mixed $value, int $length): string
    {
        $value = is_string($value) ? trim($value) : '';

        return mb_strlen($value) > $length ? mb_substr($value, 0, $length - 1) . '…' : $value;
    }

    /** @param array<string, mixed> $event */
    private static function time(array $event): string
    {
        $at = is_string($event['time'] ?? null) ? strtotime($event['time']) : false;

        return gmdate('c', $at === false ? time() : $at);
    }

    /** @return list<array<string, mixed>> */
    private function newest(string $list, string $dated): array
    {
        $rows = array_values($this->list($list));

        usort($rows, static fn (array $a, array $b): int => strtotime($b[$dated]) <=> strtotime($a[$dated]));

        return $rows;
    }

    /** @return array<string, mixed> */
    private function list(string $key): array
    {
        $list = $this->store()->get($key, []);

        return is_array($list) ? $list : [];
    }

    /** Read afresh each time: another request may have written since. */
    private function store(): Store
    {
        return new Store($this->file);
    }

    /**
     * tawk.to sends events side by side, and a store is written whole.
     *
     * @param callable(Store): void $change
     */
    private function locked(callable $change): void
    {
        $lock = fopen($this->file . '.lock', 'c');

        if ($lock === false) {
            throw new \RuntimeException('The plugin data directory is not writable.');
        }

        try {
            flock($lock, LOCK_EX);
            $change($this->store());
        } finally {
            fclose($lock);
        }
    }
}
