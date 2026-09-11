<?php

declare(strict_types=1);

namespace AdminBolt\TawkTo\Ui;

use AdminBolt\Plugin\Plugin;
use AdminBolt\Plugin\Ui\UiRequest;
use AdminBolt\Plugin\Ui\UiResponse;
use AdminBolt\TawkTo\Activity;
use AdminBolt\TawkTo\Visitor;
use AdminBolt\TawkTo\Widget;

/**
 * The half of the customer's chat page that runs in the plugin.
 *
 * The page itself is a front end the plugin serves, because a chat widget is
 * a third-party script and the panel's own components draw data, not markup.
 * That is the whole reason this page gives up the panel's theme: there is no
 * declarative way to say "load this script", and there should not be one.
 *
 * So the front end is a shell and this is where the decisions are. It gets
 * one answer, on load, carrying everything it needs and nothing it does not:
 * which widget to load, and who the panel says is looking at it.
 */
final class ChatApp
{
    public function __construct(private readonly Plugin $plugin)
    {
    }

    /**
     * Everything the front end needs, in one call.
     *
     * One round trip rather than one per thing it wants, because each of them
     * travels the browser to the panel to the plugin and back.
     */
    public function state(UiRequest $request): UiResponse
    {
        $widget = Widget::fromSettings($this->plugin);

        if (!$widget->isConfigured()) {
            return UiResponse::data([
                'configured' => false,
                'message' => 'Live chat is not set up on this server yet. Your hosting provider has to add a tawk.to property ID before this page can do anything.',
            ]);
        }

        $visitor = Visitor::resolve($this->plugin, $widget, $request);

        (new Activity($this->plugin->store()))->opened(
            $request->hostingAccountUsername(),
            $visitor->name,
            $visitor->isIdentified(),
        );

        return UiResponse::data([
            'configured' => true,
            'embed' => $widget->embedUrl(),
            'direct_url' => $widget->directChatUrl(),
            'property_id' => $widget->propertyId(),
            'display' => $widget->display(),
            'secure' => $widget->isSecure(),
            // Only ever the account whose page this is: the envelope is the
            // panel's word for that, and the front end has no say in it.
            'visitor' => $visitor->toArray(),
        ]);
    }
}
