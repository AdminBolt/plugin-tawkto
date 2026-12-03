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
 * The two things drawn outside this plugin's own pages.
 */
final class Slots
{
    public function __construct(private readonly Plugin $plugin)
    {
    }

    /** Under the customer's menu, on every page. */
    public function chatLink(UiRequest $request): Page
    {
        $page = Page::make('');

        if (!Settings::for($this->plugin)->enabled('sidebar_link') || !Widget::fromSettings($this->plugin)->isConfigured()) {
            return $page;
        }

        return $page->add(Text::markdown(sprintf(
            'Need help? [Chat with us](/client/plugins/%s/live-chat)',
            $this->plugin->manifest()->id
        )));
    }

    /** Above every admin page, while customers cannot start a chat. */
    public function unconfiguredNotice(UiRequest $request): Page
    {
        $page = Page::make('');

        return Widget::fromSettings($this->plugin)->isConfigured() ? $page : $page->add(
            Alert::warning('Customers cannot start a chat until you add your tawk.to property ID, under Live Chat, Chat Settings.')
                ->title('Live chat is not set up')
        );
    }
}
