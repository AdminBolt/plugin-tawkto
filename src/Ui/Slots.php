<?php

declare(strict_types=1);

namespace AdminBolt\TawkTo\Ui;

use AdminBolt\Plugin\Plugin;
use AdminBolt\Plugin\Ui\Alert;
use AdminBolt\Plugin\Ui\Page;
use AdminBolt\Plugin\Ui\Text;
use AdminBolt\Plugin\Ui\UiRequest;
use AdminBolt\TawkTo\Settings;
use AdminBolt\TawkTo\Widget;

/**
 * The two small things this plugin draws in the panel's own chrome.
 *
 * A support channel nobody can find is not a support channel, and the Live
 * Chat page is one entry in one navigation group. The customer's slot is the
 * line that points at it from wherever they got stuck, which is the point of
 * the whole plugin arriving one click earlier.
 *
 * Both are cheap on purpose: they read the settings and nothing else, and the
 * panel keeps each answer for five minutes, so a slot costs a round trip
 * every five minutes per viewer rather than one per page.
 */
final class Slots
{
    public function __construct(private readonly Plugin $plugin)
    {
    }

    /**
     * Under the customer's navigation, on every page they open.
     *
     * A slot carries no markup and no buttons, so a link in Markdown is how
     * it sends somebody to a page. That suits this one: the page is where the
     * widget lives, and a chat window opening out of the sidebar of a billing
     * screen would be a surprise rather than a service.
     */
    public function chatLink(UiRequest $request): Page
    {
        $page = Page::make('');

        $settings = Settings::for($this->plugin);

        if (!$settings->get('sidebar_link', true)) {
            return $page;
        }

        if (!Widget::from($settings)->isConfigured()) {
            return $page;
        }

        return $page->add(Text::markdown(sprintf(
            'Stuck on something? [Talk to us on live chat](%s)',
            $this->chatPageUrl()
        )));
    }

    /**
     * A plugin that is installed and doing nothing should say so.
     *
     * Above the content of every admin page, and only while it is true. The
     * failure this catches is a quiet one: chat is installed, the operator
     * believes customers can reach them, and the page they land on says chat
     * is not set up.
     */
    public function unconfiguredNotice(UiRequest $request): Page
    {
        $page = Page::make('');
        $widget = Widget::fromSettings($this->plugin);

        if ($widget->isConfigured()) {
            return $page;
        }

        return $page->add(
            Alert::warning('Tawk.to Live Chat is installed but has no property ID, so customers opening Live Chat are told chat is not set up. Add one in the plugin\'s settings.')
                ->title('Live chat is not answering')
        );
    }

    /**
     * Built from the manifest rather than written out, so the plugin's id and
     * the page slug cannot drift apart from the link that points at them.
     */
    private function chatPageUrl(): string
    {
        return sprintf('/client/plugins/%s/live-chat', $this->plugin->manifest()->id);
    }
}
