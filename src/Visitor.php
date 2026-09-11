<?php

declare(strict_types=1);

namespace AdminBolt\TawkTo;

use AdminBolt\Plugin\Plugin;
use AdminBolt\Plugin\Ui\UiRequest;

/**
 * Who the agent sees on the other end of the chat.
 *
 * The point of running chat inside a hosting panel rather than pasting the
 * widget onto a marketing site: the panel already knows who is signed in, so
 * a customer should never have to type their name and email in before anyone
 * can help them, and an agent should never have to ask which account this is.
 *
 * Everything here comes from the signed envelope or from the panel's own API.
 * Nothing comes from the front end, which is the only reason the identity is
 * worth anything to the agent reading it.
 */
final class Visitor
{
    private function __construct(
        public readonly ?string $name = null,
        public readonly ?string $email = null,
        public readonly ?string $hash = null,
    ) {
    }

    public static function anonymous(): self
    {
        return new self();
    }

    /**
     * The viewer of a client page, as much of them as we can honestly name.
     *
     * A missing email is not a failure: the chat opens either way, the agent
     * just sees a name and an account instead of a verified address.
     */
    public static function resolve(Plugin $plugin, Widget $widget, UiRequest $request): self
    {
        if (!$widget->identifiesVisitors()) {
            return self::anonymous();
        }

        $email = self::email($plugin, $request);

        return new self(
            name: self::name($request),
            email: $email,
            hash: $email === null ? null : $widget->hashFor($email),
        );
    }

    public function isIdentified(): bool
    {
        return $this->name !== null || $this->email !== null;
    }

    /**
     * What the front end is given, with the empty halves left out.
     *
     * The API key never appears here. The hash is the only thing derived from
     * it that may leave the plugin, and it is derived per visitor.
     *
     * @return array<string, string>
     */
    public function toArray(): array
    {
        return array_filter([
            'name' => $this->name,
            'email' => $this->email,
            'hash' => $this->hash,
        ], static fn (?string $value): bool => $value !== null && $value !== '');
    }

    /**
     * The name to show, falling back to the account the page is being viewed
     * for, which an agent can act on even when the person has no name set.
     */
    private static function name(UiRequest $request): ?string
    {
        $name = $request->viewerName() ?? $request->hostingAccountUsername();
        $name = is_string($name) ? trim($name) : '';

        return $name === '' ? null : $name;
    }

    /**
     * The viewer's email address, from the envelope when the panel sends one
     * and from the account otherwise.
     *
     * The account lookup is one API call, and this page is opened often
     * enough to be worth not making it every time, so the answer is kept in
     * the plugin's own store for the account it belongs to.
     */
    private static function email(Plugin $plugin, UiRequest $request): ?string
    {
        $fromEnvelope = self::validEmail($request->viewer['email'] ?? null);

        if ($fromEnvelope !== null) {
            return $fromEnvelope;
        }

        if ($request->hostingAccountUsername() === null) {
            return null;
        }

        $store = $plugin->store($request);
        $cached = $store->get('contact_email');

        if (is_array($cached) && is_int($cached['at'] ?? null) && $cached['at'] > time() - 86400) {
            return self::validEmail($cached['address'] ?? null);
        }

        $address = self::lookUpEmail($plugin, $request);

        // Remembered either way, including the fact that there was not one:
        // an account with no contact address would otherwise cost an API call
        // on every page load forever.
        $store->put('contact_email', ['address' => $address, 'at' => time()]);

        return $address;
    }

    private static function lookUpEmail(Plugin $plugin, UiRequest $request): ?string
    {
        try {
            $account = $plugin->clientFor($request)->account()->show();
        } catch (\Throwable $e) {
            // Chat that opens anonymously beats a support page that will not
            // load because the plugin could not read a contact address.
            $plugin->logger()->warning('Could not read the account contact address', [
                'account' => $request->hostingAccountUsername(),
                'error' => $e->getMessage(),
            ]);

            return null;
        }

        foreach (['email', 'contact_email', 'contactEmail'] as $key) {
            $address = self::validEmail($account[$key] ?? null);

            if ($address !== null) {
                return $address;
            }
        }

        return null;
    }

    private static function validEmail(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }

        $value = trim($value);

        return filter_var($value, FILTER_VALIDATE_EMAIL) === false ? null : $value;
    }
}
