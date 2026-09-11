<?php

declare(strict_types=1);

namespace AdminBolt\TawkTo;

use AdminBolt\Plugin\Plugin;
use AdminBolt\Plugin\Storage\Store;

/**
 * What the operator configured, and where it is kept.
 *
 * The SDK's answer to configuration is the manifest's `settings` block: the
 * panel renders the form, encrypts what is typed into it and hands it back
 * through runtime.json. That is the right place for a credential and this
 * plugin still declares its settings there.
 *
 * What the panel does today is write those settings at their declared
 * defaults and nothing else, and a secret has no default by rule. So the API
 * key that turns on secure mode had no way of ever being set, and the plugin
 * carries its own form until the panel grows one.
 *
 * The rule between the two is that the operator's saved value wins and the
 * manifest is the default underneath it. A panel that later offers its own
 * form does not fight this one: whatever was last saved here is what this
 * plugin uses, and clearing a value here falls back to the panel's.
 */
final class Settings
{
    /** The file, kept apart from the plugin's other state so that clearing
     *  the activity list can never touch a credential. */
    private const FILE = 'settings.json';

    public function __construct(
        private readonly Plugin $plugin,
        private readonly Store $store,
    ) {
    }

    public static function for(Plugin $plugin): self
    {
        return new self(
            $plugin,
            new Store($plugin->config()->path('data') . '/' . self::FILE)
        );
    }

    /**
     * What the operator saved, or what the manifest defaults to.
     *
     * A stored `false` is a saved value like any other, which is why this
     * asks whether the key is there rather than whether it is truthy.
     */
    public function get(string $key, mixed $default = null): mixed
    {
        if ($this->store->has($key)) {
            return $this->store->get($key);
        }

        return $this->plugin->setting($key, $default);
    }

    public function isStoredHere(string $key): bool
    {
        return $this->store->has($key);
    }

    public function hasApiKey(): bool
    {
        $key = $this->get('api_key');

        return is_string($key) && $key !== '';
    }

    /**
     * Save what an operator submitted.
     *
     * Only the keys handed over: a form that leaves the API key blank means
     * "keep the one you have", because a secret field is write-only and the
     * page it was submitted from never had the current value to send back.
     *
     * @param array<string, mixed> $values
     */
    public function save(array $values): void
    {
        $this->store->merge($values);
    }

    /**
     * Drop the API key, and with it secure mode.
     *
     * Deliberately its own operation rather than saving an empty string: an
     * empty secret field means the operator did not retype it, and a plugin
     * that read that as "delete the credential" would throw one away every
     * time somebody changed the widget ID.
     */
    public function forgetApiKey(): void
    {
        $this->store->forget('api_key');
    }
}
