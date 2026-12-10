<?php

declare(strict_types=1);

namespace AdminBolt\TawkTo;

use AdminBolt\Plugin\Plugin;
use AdminBolt\Plugin\Storage\Store;

/**
 * What the administrator configured.
 *
 * There are two forms: the panel's own, drawn from the manifest, and the one
 * on this plugin's settings page. The last one saved wins. What this plugin's
 * form saves is kept here and read first; when the panel's form changes a
 * setting, the value kept here is dropped.
 *
 * The webhook secret key is the exception. It is only ever the panel's own
 * secret setting, so there is one place to set it, one to clear it, and the
 * panel keeps it where this plugin's data files do not hold it.
 */
final class Settings
{
    /** Apart from the plugin's other state, so clearing a list never touches it. */
    private const FILE = 'settings.json';

    private function __construct(
        private readonly Plugin $plugin,
        private readonly Store $store,
    ) {
    }

    public static function for(Plugin $plugin): self
    {
        return new self($plugin, new Store($plugin->config()->path('data') . '/' . self::FILE));
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->store->has($key) ? $this->store->get($key) : $this->plugin->setting($key, $default);
    }

    public function text(string $key, string $default = ''): string
    {
        $value = $this->get($key, $default);

        return is_string($value) ? trim($value) : $default;
    }

    public function enabled(string $key): bool
    {
        return (bool) $this->get($key, true);
    }

    public function webhookSecret(): string
    {
        $secret = $this->plugin->setting('webhook_secret', '');

        return is_string($secret) ? trim($secret) : '';
    }

    /**
     * A secret key that versions before 1.2 kept in this plugin's own data.
     * It is no longer read: it has to be entered in the panel's form.
     */
    public function hasLegacyWebhookSecret(): bool
    {
        return $this->store->has('webhook_secret');
    }

    /** How many days a conversation or ticket is kept; 0 keeps them until newer ones push them out. */
    public function retentionDays(): int
    {
        $days = $this->get('retention_days', 90);

        return is_numeric($days) ? max(0, min(3650, (int) $days)) : 90;
    }

    /**
     * The questions and answers shown on the customer's page.
     *
     * @return list<array{question: string, answer: string}>
     */
    public function answers(): array
    {
        $answers = $this->get('answers', []);

        return is_array($answers) ? array_values($answers) : [];
    }

    /** @param array<string, mixed> $values */
    public function save(array $values): void
    {
        $this->store->merge($values);
    }

    public function forget(string ...$keys): void
    {
        foreach ($keys as $key) {
            $this->store->forget($key);
        }
    }
}
