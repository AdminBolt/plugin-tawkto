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

        Inbox::for($this->plugin)->record($request->json());

        return WebhookResponse::ok();
    }
}
