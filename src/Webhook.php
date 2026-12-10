<?php

declare(strict_types=1);

namespace AdminBolt\TawkTo;

use AdminBolt\Plugin\Plugin;
use AdminBolt\Plugin\Webhook\WebhookRequest;
use AdminBolt\Plugin\Webhook\WebhookResponse;

/**
 * What tawk.to calls when a chat starts or ends and when a ticket is made.
 */
final class Webhook
{
    /** How far an event's time may be from ours, in seconds. */
    public const TOLERANCE = 300;

    public function __construct(private readonly Plugin $plugin)
    {
    }

    public function receive(WebhookRequest $request): WebhookResponse
    {
        // Anyone can call this address. tawk.to signs the body with the
        // webhook's secret key, as HMAC-SHA1.
        if (!$request->verifyHmac(Settings::for($this->plugin)->webhookSecret(), 'X-Tawk-Signature', 'sha1')) {
            return WebhookResponse::refuse();
        }

        $event = $request->json();
        $inbox = Inbox::for($this->plugin);

        // The signature covers the body, so a captured call verifies for ever.
        // Its own time stops it being played back later.
        $at = is_string($event['time'] ?? null) ? strtotime($event['time']) : false;

        if ($at === false || abs(time() - $at) > self::TOLERANCE) {
            return WebhookResponse::refuse(400, 'The event is too old or has no time.');
        }

        // tawk.to sends an event again when it is not sure it arrived, so an
        // exact repeat inside the window is answered as received and ignored.
        if (!$inbox->firstSight(hash('sha256', $request->body()), self::TOLERANCE * 2)) {
            return WebhookResponse::ok();
        }

        $inbox->record($event);

        return WebhookResponse::ok();
    }
}
