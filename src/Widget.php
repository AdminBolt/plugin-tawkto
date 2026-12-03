<?php

declare(strict_types=1);

namespace AdminBolt\TawkTo;

use AdminBolt\Plugin\Plugin;

/**
 * The tawk.to widget this panel sends customers to.
 *
 * The two IDs end up in a link customers follow, so anything that is not
 * plainly an ID counts as not configured.
 */
final class Widget
{
    private const PROPERTY_PATTERN = '/^[A-Za-z0-9]{16,32}$/D';
    private const WIDGET_PATTERN = '/^[A-Za-z0-9_-]{1,32}$/D';

    public function __construct(
        public readonly string $propertyId = '',
        public readonly string $widgetId = 'default',
    ) {
    }

    public static function fromSettings(Plugin $plugin): self
    {
        $settings = Settings::for($plugin);

        return new self($settings->text('property_id'), $settings->text('widget_id', 'default') ?: 'default');
    }

    public function isConfigured(): bool
    {
        return $this->problems() === [];
    }

    /** The widget's script, which is only there for a widget that exists. */
    public function embedUrl(): ?string
    {
        return $this->isConfigured()
            ? sprintf('https://embed.tawk.to/%s/%s', $this->propertyId, $this->widgetId)
            : null;
    }

    /**
     * The chat on tawk.to's own page. The tag is shown to the agent.
     */
    public function chatUrl(?string $tag = null): ?string
    {
        if (!$this->isConfigured()) {
            return null;
        }

        $url = sprintf('https://tawk.to/chat/%s/%s', $this->propertyId, $this->widgetId);

        return $tag === null || $tag === '' ? $url : $url . '?tags=' . rawurlencode($tag);
    }

    /** @return list<string> */
    public function problems(): array
    {
        $problems = [];

        if ($this->propertyId === '') {
            $problems[] = 'No property ID is set, so customers cannot start a chat.';
        } elseif (!self::isPropertyId($this->propertyId)) {
            $problems[] = 'The property ID is not one tawk.to issues: those are 24 letters and digits.';
        }

        if (!self::isWidgetId($this->widgetId)) {
            $problems[] = 'The widget ID has something other than letters, digits, dashes and underscores in it.';
        }

        return $problems;
    }

    public static function isPropertyId(string $value): bool
    {
        return preg_match(self::PROPERTY_PATTERN, $value) === 1;
    }

    public static function isWidgetId(string $value): bool
    {
        return preg_match(self::WIDGET_PATTERN, $value) === 1;
    }
}
