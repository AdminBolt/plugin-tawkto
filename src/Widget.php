<?php

declare(strict_types=1);

namespace AdminBolt\TawkTo;

use AdminBolt\Plugin\Plugin;

/**
 * The tawk.to property this panel talks to, as the operator configured it.
 *
 * One reading of the settings, shared by the customer's page, the operator's
 * page and the sidebar link, so the three cannot disagree about whether chat
 * is switched on.
 *
 * The two identifiers end up in a URL the browser loads as a script, so they
 * are validated here rather than where they are used. Anything that is not
 * plainly an identifier is treated as no configuration at all: a plugin that
 * passed an odd property ID through would be building a script tag out of
 * whatever was typed into a settings form.
 */
final class Widget
{
    /** What tawk.to issues: a 24 character hex property, and a widget key beside it. */
    private const PROPERTY_PATTERN = '/^[A-Za-z0-9]{16,32}$/';
    private const WIDGET_PATTERN = '/^[A-Za-z0-9_-]{1,32}$/';

    public const DISPLAY_MAXIMIZED = 'maximized';
    public const DISPLAY_BUBBLE = 'bubble';
    public const DISPLAY_INLINE = 'inline';

    public function __construct(
        private readonly string $propertyId = '',
        private readonly string $widgetId = 'default',
        private readonly string $apiKey = '',
        private readonly string $display = self::DISPLAY_MAXIMIZED,
        private readonly bool $identifyVisitors = true,
    ) {
    }

    /**
     * What the operator configured, from wherever it was configured.
     *
     * {@see Settings} is the one place that knows whether that was this
     * plugin's own form or the manifest's defaults, so nothing else has to.
     */
    public static function fromSettings(Plugin $plugin): self
    {
        return self::from(Settings::for($plugin));
    }

    public static function from(Settings $settings): self
    {
        return new self(
            propertyId: self::text($settings->get('property_id')),
            widgetId: self::text($settings->get('widget_id', 'default')) ?: 'default',
            apiKey: self::text($settings->get('api_key')),
            display: self::text($settings->get('display', self::DISPLAY_MAXIMIZED)) ?: self::DISPLAY_MAXIMIZED,
            identifyVisitors: (bool) $settings->get('identify_visitors', true),
        );
    }

    /**
     * Whether there is a widget to load at all.
     *
     * Every surface asks this first: an unconfigured plugin draws an
     * explanation rather than a chat window that will never arrive.
     */
    public function isConfigured(): bool
    {
        return $this->hasUsableProperty() && $this->hasUsableWidget();
    }

    public function propertyId(): string
    {
        return $this->propertyId;
    }

    public function widgetId(): string
    {
        return $this->widgetId;
    }

    public function display(): string
    {
        return in_array($this->display, self::displays(), true)
            ? $this->display
            : self::DISPLAY_MAXIMIZED;
    }

    public function identifiesVisitors(): bool
    {
        return $this->identifyVisitors;
    }

    /**
     * Whether tawk.to will be asked to verify who the visitor is.
     *
     * Without the key an agent still sees a name and an email address, but
     * they are whatever the page claimed. With it they are the panel's word.
     */
    public function isSecure(): bool
    {
        return $this->apiKey !== '' && $this->identifyVisitors;
    }

    /** The script the browser loads. Null while nothing valid is configured. */
    public function embedUrl(): ?string
    {
        return $this->isConfigured()
            ? sprintf('https://embed.tawk.to/%s/%s', $this->propertyId, $this->widgetId)
            : null;
    }

    /**
     * The same conversation, on tawk.to's own page.
     *
     * Worth having because it needs no script: it is what a slot can link to,
     * and what still works for somebody whose browser refuses the widget.
     */
    public function directChatUrl(): ?string
    {
        return $this->isConfigured()
            ? sprintf('https://tawk.to/chat/%s/%s', $this->propertyId, $this->widgetId)
            : null;
    }

    /**
     * tawk.to's secure mode: an HMAC of the visitor's email under the API key.
     *
     * Computed here, in the plugin, and never in the browser. The key is the
     * whole proof; a front end that could compute this could claim to be any
     * customer on the server.
     */
    public function hashFor(string $email): ?string
    {
        if (!$this->isSecure() || $email === '') {
            return null;
        }

        return hash_hmac('sha256', $email, $this->apiKey);
    }

    /**
     * Why chat is not working, in the words the operator needs to fix it.
     *
     * @return list<string>
     */
    public function problems(): array
    {
        $problems = [];

        if ($this->propertyId === '') {
            $problems[] = 'No property ID is set, so there is no tawk.to property to connect to.';
        } elseif (!$this->hasUsableProperty()) {
            $problems[] = 'The property ID does not look like one tawk.to issues, which are 24 letters and digits.';
        }

        if (!$this->hasUsableWidget()) {
            $problems[] = 'The widget ID contains something other than letters, digits, a dash or an underscore.';
        }

        return $problems;
    }

    /**
     * Whether a property ID is one, asked before it is stored as well as
     * after, so a form can reject it under the field it was typed into.
     */
    public static function isPropertyId(string $value): bool
    {
        return preg_match(self::PROPERTY_PATTERN, $value) === 1;
    }

    public static function isWidgetId(string $value): bool
    {
        return preg_match(self::WIDGET_PATTERN, $value) === 1;
    }

    /** @return list<string> */
    public static function displays(): array
    {
        return [self::DISPLAY_MAXIMIZED, self::DISPLAY_BUBBLE, self::DISPLAY_INLINE];
    }

    private function hasUsableProperty(): bool
    {
        return self::isPropertyId($this->propertyId);
    }

    private function hasUsableWidget(): bool
    {
        return self::isWidgetId($this->widgetId);
    }

    private static function text(mixed $value): string
    {
        return is_string($value) ? trim($value) : '';
    }
}
