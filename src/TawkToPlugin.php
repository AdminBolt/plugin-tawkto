<?php

declare(strict_types=1);

namespace AdminBolt\TawkTo;

use AdminBolt\Plugin\Health\Health;
use AdminBolt\Plugin\Hook\Hook;
use AdminBolt\Plugin\Hook\HookRequest;
use AdminBolt\Plugin\Hook\HookResponse;
use AdminBolt\Plugin\Plugin;
use AdminBolt\Plugin\Ui\UiRequest;
use AdminBolt\Plugin\Ui\UiResponse;
use AdminBolt\TawkTo\Ui\ConversationsPage;
use AdminBolt\TawkTo\Ui\CustomerPageEditor;
use AdminBolt\TawkTo\Ui\LiveChatPage;
use AdminBolt\TawkTo\Ui\OverviewPage;
use AdminBolt\TawkTo\Ui\SettingsPage;
use AdminBolt\TawkTo\Ui\Slots;
use AdminBolt\TawkTo\Ui\TicketsPage;

/**
 * Everything this plugin registers, in one place.
 *
 * Kept out of public/index.php so a test can register it on a plugin of its
 * own and drive every page, action and webhook as the panel would.
 */
final class TawkToPlugin
{
    public static function register(Plugin $plugin): Plugin
    {
        // The customer's page, and the same one for resellers.
        $plugin->page('live-chat', (new LiveChatPage($plugin))->render(...));

        // The administrator's pages, in the order they have in the menu.
        $overview = new OverviewPage($plugin);
        $conversations = new ConversationsPage($plugin);
        $tickets = new TicketsPage($plugin);
        $customerPage = new CustomerPageEditor($plugin);
        $settings = new SettingsPage($plugin);

        $plugin->page('tawkto', $overview->render(...));
        $plugin->page('conversations', $conversations->render(...));
        $plugin->page('tickets', $tickets->render(...));
        $plugin->page('customer-page', $customerPage->render(...));
        $plugin->page('settings', $settings->render(...));

        self::adminAction($plugin, 'open-settings', $settings->open(...));
        self::adminAction($plugin, 'save-settings', $settings->save(...));
        self::adminAction($plugin, 'check-widget', $settings->check(...));
        self::adminAction($plugin, 'forget-webhook-secret', $settings->forgetWebhookSecret(...));
        self::adminAction($plugin, 'save-customer-page', $customerPage->save(...));
        self::adminAction($plugin, 'clear-conversations', $conversations->clear(...));
        self::adminAction($plugin, 'clear-tickets', $tickets->clear(...));
        self::adminAction($plugin, 'clear-visits', $overview->clearVisits(...));

        $slots = new Slots($plugin);

        $plugin->slot('chat-link', $slots->chatLink(...));
        $plugin->slot('unconfigured-notice', $slots->unconfiguredNotice(...));

        $plugin->webhook('events', (new Webhook($plugin))->receive(...));

        $plugin->health(static function () use ($plugin): Health {
            $problems = Widget::fromSettings($plugin)->problems();

            if ($problems !== []) {
                return Health::failing($problems[0]);
            }

            $check = (new Activity($plugin->store()))->lastCheck();

            return $check !== null && !$check['reachable'] ? Health::degraded($check['message']) : Health::ok();
        });

        // The panel's own settings form was saved. What was typed there is
        // newer than what this plugin's form kept for the same settings.
        $plugin->on(Hook::PLUGIN_CONFIGURED, static function (HookRequest $hook) use ($plugin): HookResponse {
            $changed = array_filter((array) $hook->payload('changed', []), 'is_string');

            Settings::for($plugin)->forget(...array_values($changed));
            (new Activity($plugin->store()))->forgetCheck();

            return HookResponse::ok();
        });

        return $plugin;
    }

    /**
     * An action only an administrator may run.
     *
     * Checked here as well as by the panel: actions are found by name, not by
     * the page they are drawn on.
     */
    private static function adminAction(Plugin $plugin, string $name, callable $handler): void
    {
        $plugin->action($name, static fn (UiRequest $request): UiResponse => $request->isAdmin()
            ? $handler($request)
            : UiResponse::error('Only an administrator can do that.'));
    }
}
