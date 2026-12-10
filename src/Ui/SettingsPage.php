<?php

declare(strict_types=1);

namespace AdminBolt\TawkTo\Ui;

use AdminBolt\Plugin\Plugin;
use AdminBolt\Plugin\Ui\Action;
use AdminBolt\Plugin\Ui\Alert;
use AdminBolt\Plugin\Ui\Field;
use AdminBolt\Plugin\Ui\Form;
use AdminBolt\Plugin\Ui\Page;
use AdminBolt\Plugin\Ui\Section;
use AdminBolt\Plugin\Ui\Text;
use AdminBolt\Plugin\Ui\UiRequest;
use AdminBolt\Plugin\Ui\UiResponse;
use AdminBolt\TawkTo\Activity;
use AdminBolt\TawkTo\Inbox;
use AdminBolt\TawkTo\Settings;
use AdminBolt\TawkTo\Widget;

/**
 * The connection to tawk.to: the widget customers chat through, and the
 * webhook that reports what happens in it.
 */
final class SettingsPage
{
    public function __construct(private readonly Plugin $plugin)
    {
    }

    public function open(UiRequest $request): UiResponse
    {
        return UiResponse::redirect(sprintf('/admin/plugins/%s/settings', $this->plugin->manifest()->id));
    }

    public function render(UiRequest $request): Page
    {
        $settings = Settings::for($this->plugin);
        $widget = Widget::fromSettings($this->plugin);
        $hasSecret = $settings->webhookSecret() !== '';
        $check = (new Activity($this->plugin))->lastCheck();

        $page = Page::make('Chat Settings')
            ->subheading('The connection to your tawk.to account')
            ->headerActions(
                Action::make('check-widget', 'Check the widget')
                    ->icon('heroicon-o-signal')
                    ->disabled(!$widget->isConfigured()),
                Action::make('open-settings', $hasSecret ? 'Change the secret key' : 'Set the secret key')
                    ->icon('heroicon-o-key'),
                Action::make('purge-visitor-data', 'Delete stored visitor data')
                    ->icon('heroicon-o-trash')
                    ->danger()
                    ->confirm('Deletes every conversation, ticket and visit this panel has listed. Chats and tickets stay in tawk.to.'),
            );

        if ($settings->hasLegacyWebhookSecret() && !$hasSecret) {
            $page->add(
                Alert::warning('An earlier version kept the webhook secret key here, and it is no longer used. Enter it again with Set the secret key, or conversations and tickets are refused.')
                    ->title('The webhook secret key has moved')
            );
        }

        if ($check !== null) {
            $page->add($check['reachable'] ? Alert::success($check['message']) : Alert::warning($check['message']));
        }

        return $page
            ->add(
                Section::make('Connection')
                    ->icon('heroicon-o-link')
                    ->add(
                        Form::make('save-settings')
                            ->fields(
                                Field::text('property_id', 'Property ID')
                                    ->required()
                                    ->value($widget->propertyId)
                                    ->placeholder('5f1a2b3c4d5e6f7a8b9c0d1e')
                                    ->help('In tawk.to, under Administration, Channels, Chat Widget, the direct chat link reads tawk.to/chat/AAAA/BBBB. This is AAAA.'),
                                Field::text('widget_id', 'Widget ID')
                                    ->value($widget->widgetId)
                                    ->placeholder('default')
                                    ->help('The BBBB part of the same link.'),
                                Field::number('retention_days', 'Keep conversations and tickets for (days)')
                                    ->value($settings->retentionDays())
                                    ->help('Names, emails and countries older than this are deleted from the panel. 0 keeps the latest 300 of each. Whole chats stay in tawk.to.'),
                                Field::toggle('identify_visitors', 'Tell the agent which account is chatting')
                                    ->value($settings->enabled('identify_visitors'))
                                    ->help('Tags the chat with the customer\'s account username. Nothing else about the customer is sent.'),
                                Field::toggle('sidebar_link', 'Link to Live Chat under the customer\'s menu')
                                    ->value($settings->enabled('sidebar_link')),
                            )
                            ->submitLabel('Save settings')
                    )
            )
            ->add(
                Section::make('List conversations and tickets in the panel')
                    ->icon('heroicon-o-arrow-down-on-square')
                    ->add(Text::markdown(implode("\n", [
                        '1. In the [tawk.to dashboard](https://dashboard.tawk.to), open Administration and then Webhooks, and add a webhook.',
                        sprintf('2. As its address, enter the address you open this panel at (up to the first `/` after the host name), followed by `%s`', $this->webhookPath()),
                        '3. Choose all four events: chat start, chat end, new chat transcript and new ticket.',
                        '4. Choose **Set the secret key** at the top of this page and paste the webhook\'s secret key into the panel\'s form for this plugin. It is kept there only.',
                    ])))
            );
    }

    public function save(UiRequest $request): UiResponse
    {
        $propertyId = trim((string) $request->input('property_id', ''));
        $widgetId = trim((string) $request->input('widget_id', '')) ?: 'default';
        $errors = [];

        if (!Widget::isPropertyId($propertyId)) {
            $errors['property_id'] = ['Enter the property ID from tawk.to: 24 letters and digits, with no slashes or spaces.'];
        }

        if (!Widget::isWidgetId($widgetId)) {
            $errors['widget_id'] = ['A widget ID has only letters, digits, dashes and underscores.'];
        }

        if ($errors !== []) {
            return UiResponse::invalid($errors, 'Nothing was saved.');
        }

        $values = [
            'property_id' => $propertyId,
            'widget_id' => $widgetId,
            'identify_visitors' => filter_var($request->input('identify_visitors'), FILTER_VALIDATE_BOOL),
            'sidebar_link' => filter_var($request->input('sidebar_link'), FILTER_VALIDATE_BOOL),
        ];

        $days = trim((string) $request->input('retention_days', '90'));

        if (!ctype_digit($days) || (int) $days > 3650) {
            return UiResponse::invalid(['retention_days' => ['Enter a number of days from 0 to 3650.']], 'Nothing was saved.');
        }

        $values['retention_days'] = (int) $days;

        $settings = Settings::for($this->plugin);
        $settings->save($values);
        // What versions before 1.1 kept and nothing reads any more.
        $settings->forget('api_key', 'display');
        // Kept by 1.1; the panel's own setting is the only home of the secret now.
        $settings->forget('webhook_secret');

        (new Activity($this->plugin))->forgetCheck();

        return UiResponse::notify('Settings saved.');
    }

    /** Everything this plugin has listed about visitors, apart from the settings. */
    public function purgeVisitorData(UiRequest $request): UiResponse
    {
        Inbox::for($this->plugin)->purge();
        (new Activity($this->plugin))->forgetVisits();

        return UiResponse::notify('Stored visitor data is deleted.');
    }

    /** Ask tawk.to whether the two IDs name a widget that exists. */
    public function check(UiRequest $request): UiResponse
    {
        $url = Widget::fromSettings($this->plugin)->embedUrl();

        if ($url === null) {
            return UiResponse::error('Add a property ID first.');
        }

        try {
            $status = $this->plugin->http(timeout: 8)->send('GET', $url)->status;
        } catch (\Throwable) {
            $status = 0;
        }

        $found = $status >= 200 && $status < 300;
        $message = match (true) {
            $found => 'tawk.to has this widget. Customers can start a chat.',
            $status === 404 => 'tawk.to has no widget with these two IDs. Compare them with the direct chat link in your tawk.to dashboard.',
            $status === 0 => 'This server could not reach tawk.to.',
            default => sprintf('tawk.to answered with an error (%d). Try again in a few minutes.', $status),
        };

        (new Activity($this->plugin))->recordCheck($found, $message);

        return $found ? UiResponse::notify($message) : UiResponse::warning($message);
    }

    /**
     * Only the path: the address the plugin knows the panel by is the
     * server's own loopback, which tawk.to cannot call.
     */
    private function webhookPath(): string
    {
        return (string) parse_url($this->plugin->webhookUrl('events'), PHP_URL_PATH);
    }
}
