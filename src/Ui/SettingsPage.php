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
        $check = (new Activity($this->plugin->store()))->lastCheck();

        $page = Page::make('Chat Settings')
            ->subheading('The connection to your tawk.to account')
            ->headerActions(
                Action::make('check-widget', 'Check the widget')
                    ->icon('heroicon-o-signal')
                    ->disabled(!$widget->isConfigured()),
                Action::make('forget-webhook-secret', 'Remove the secret key')
                    ->icon('heroicon-o-key')
                    ->danger()
                    ->disabled(!$hasSecret)
                    ->confirm('New conversations and tickets stop being listed in the panel. Chat itself keeps working.'),
            );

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
                                Field::secret('webhook_secret', 'Webhook secret key')
                                    ->placeholder($hasSecret ? 'Stored. Leave blank to keep it.' : 'Not set')
                                    ->help('From the webhook you add in tawk.to, as described below.'),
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
                        '4. Copy the webhook\'s secret key into the form above and save.',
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

        // The stored key is never sent to the page, so blank means unchanged.
        $secret = trim((string) $request->input('webhook_secret', ''));

        if ($secret !== '') {
            $values['webhook_secret'] = $secret;
        }

        $settings = Settings::for($this->plugin);
        $settings->save($values);
        // What versions before 1.1 kept and nothing reads any more.
        $settings->forget('api_key', 'display');

        (new Activity($this->plugin->store()))->forgetCheck();

        return UiResponse::notify('Settings saved.');
    }

    public function forgetWebhookSecret(UiRequest $request): UiResponse
    {
        // Saved as empty, so that one set in the panel's own form goes too.
        Settings::for($this->plugin)->save(['webhook_secret' => '']);

        return UiResponse::notify('The secret key is removed.');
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

        (new Activity($this->plugin->store()))->recordCheck($found, $message);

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
