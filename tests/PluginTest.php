<?php

declare(strict_types=1);

namespace AdminBolt\TawkTo\Tests;

use AdminBolt\Plugin\Exception\TransportException;
use AdminBolt\Plugin\Hook\Hook;
use AdminBolt\Plugin\Manifest;
use AdminBolt\Plugin\Testing\ActionResult;
use AdminBolt\Plugin\Testing\FakePanel;
use AdminBolt\Plugin\Testing\WebhookResult;
use AdminBolt\TawkTo\Inbox;
use AdminBolt\TawkTo\Settings;
use AdminBolt\TawkTo\TawkToPlugin;
use AdminBolt\TawkTo\Widget;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The whole plugin, driven the way a panel drives it.
 */
final class PluginTest extends TestCase
{
    private const MANIFEST = __DIR__ . '/../plugin.json';
    private const PROPERTY = '5f1a2b3c4d5e6f7a8b9c0d1e';
    private const SECRET = 'webhook-secret';

    /** @param array<string, mixed> $settings */
    private function panel(array $settings = ['property_id' => self::PROPERTY, 'webhook_secret' => self::SECRET]): FakePanel
    {
        $panel = FakePanel::for(self::MANIFEST, settings: $settings);
        TawkToPlugin::register($panel->plugin());

        return $panel;
    }

    /** @param array<string, mixed> $event */
    private function event(FakePanel $panel, array $event, string $secret = self::SECRET): WebhookResult
    {
        $body = json_encode($event + ['time' => gmdate('c')], JSON_THROW_ON_ERROR);

        return $panel->webhook('events', $body, ['X-Tawk-Signature' => hash_hmac('sha1', $body, $secret)]);
    }

    /** @param array<string, mixed> $input */
    private function saveSettings(FakePanel $panel, array $input = []): ActionResult
    {
        return $panel->action('settings', 'save-settings', input: $input + [
            'property_id' => self::PROPERTY,
            'widget_id' => 'default',
            'retention_days' => 90,
            'identify_visitors' => true,
            'sidebar_link' => true,
        ], panel: 'admin');
    }

    public function test_the_shipped_manifest_is_valid(): void
    {
        self::assertSame([], Manifest::validate(
            json_decode((string) file_get_contents(self::MANIFEST), true, 512, JSON_THROW_ON_ERROR)
        ));
    }

    public function test_every_page_in_the_menu_opens(): void
    {
        $panel = $this->panel();

        foreach (Manifest::fromFile(self::MANIFEST)->ui() as $page) {
            $result = $panel->page($page['slug'], $page['panel'] === 'client' ? 'acme' : null, $page['panel']);

            self::assertNotSame('', (string) $result->heading(), $page['panel'] . '/' . $page['slug']);
        }
    }

    public function test_the_customer_gets_a_link_to_the_chat_that_names_the_account(): void
    {
        self::assertTrue($this->panel()->page('live-chat', 'acme')->contains(
            'https://tawk.to/chat/' . self::PROPERTY . '/default?tags=acme'
        ));
    }

    public function test_the_account_is_left_out_when_the_operator_says_so(): void
    {
        $page = $this->panel(['property_id' => self::PROPERTY, 'identify_visitors' => false])->page('live-chat', 'acme');

        self::assertTrue($page->contains('https://tawk.to/chat/' . self::PROPERTY . '/default'));
        self::assertFalse($page->contains('tags='));
    }

    public function test_without_a_property_the_customer_is_told_there_is_no_chat(): void
    {
        $page = $this->panel([])->page('live-chat', 'acme');

        self::assertTrue($page->contains('not available yet'));
        self::assertFalse($page->contains('tawk.to/chat'));
    }

    /** @return array<string, array{string, string}> */
    public static function badIds(): array
    {
        return [
            'markup' => ['"></script><script>alert(1)', 'default'],
            'a path' => [self::PROPERTY, '../../evil'],
            'too short' => ['short', 'default'],
            'a line break' => [self::PROPERTY . "\n", 'default'],
        ];
    }

    #[DataProvider('badIds')]
    public function test_anything_but_an_id_is_not_configuration(string $property, string $widget): void
    {
        self::assertFalse((new Widget($property, $widget))->isConfigured());
        self::assertNull((new Widget($property, $widget))->chatUrl());
    }

    public function test_a_customer_cannot_run_an_administrators_action(): void
    {
        $panel = $this->panel();

        foreach (['save-settings', 'purge-visitor-data', 'save-customer-page', 'clear-conversations'] as $action) {
            $result = $panel->action('live-chat', $action, input: ['property_id' => 'aaaaaaaaaaaaaaaaaaaaaaaa'], account: 'acme');

            self::assertSame('Only an administrator can do that.', $result->message(), $action);
        }

        self::assertSame(self::PROPERTY, Widget::fromSettings($panel->plugin())->propertyId);
        self::assertSame(self::SECRET, Settings::for($panel->plugin())->webhookSecret());
    }

    public function test_a_conversation_is_listed_and_followed_to_its_end(): void
    {
        $panel = $this->panel();

        $this->event($panel, [
            'event' => 'chat:start',
            'chatId' => 'chat-1',
            'message' => ['text' => 'My site is down', 'type' => 'msg', 'sender' => ['type' => 'visitor']],
            'visitor' => ['name' => 'Jo Rivers', 'email' => 'jo@example.com', 'country' => 'BG'],
        ]);

        $row = $panel->page('conversations', panel: 'admin')->rows()[0];
        self::assertSame(['Open', 'Jo Rivers', 'My site is down'], [$row['status'], $row['name'], $row['message']]);

        $this->event($panel, ['event' => 'chat:end', 'chatId' => 'chat-1', 'visitor' => ['name' => 'Jo Rivers']]);
        self::assertSame('Ended', $panel->page('conversations', panel: 'admin')->rows()[0]['status']);

        $this->event($panel, ['event' => 'chat:transcript_created', 'chat' => [
            'id' => 'chat-1',
            'messages' => [['sender' => ['t' => 'v'], 'msg' => 'My site is down'], ['sender' => ['t' => 'a'], 'msg' => 'On it']],
        ]]);

        $rows = $panel->page('conversations', panel: 'admin')->rows();
        self::assertCount(1, $rows);
        self::assertSame('Answered', $rows[0]['status']);
        self::assertSame('jo@example.com', $rows[0]['email']);
    }

    public function test_a_conversation_no_agent_wrote_in_is_missed(): void
    {
        $panel = $this->panel();

        $this->event($panel, ['event' => 'chat:transcript_created', 'chat' => [
            'id' => 'chat-1',
            'messages' => [['sender' => ['t' => 'v'], 'msg' => 'Hello?'], ['sender' => ['t' => 's'], 'msg' => 'Nobody is here']],
        ]]);

        self::assertSame('Missed', $panel->page('conversations', panel: 'admin')->rows()[0]['status']);
        self::assertSame(1, Inbox::for($panel->plugin())->missed(7));
    }

    public function test_an_event_sent_again_is_one_row_and_one_count(): void
    {
        $panel = $this->panel();
        $ticket = [
            'event' => 'ticket:create',
            'requester' => ['name' => 'Jo', 'email' => 'jo@example.com'],
            'ticket' => ['id' => 'ticket-1', 'humanId' => 7, 'subject' => 'Invoice', 'message' => 'Where is it?'],
        ];

        $this->event($panel, $ticket);
        $this->event($panel, $ticket);

        $rows = $panel->page('tickets', panel: 'admin')->rows();
        self::assertCount(1, $rows);
        self::assertSame([7, 'Invoice'], [$rows[0]['number'], $rows[0]['subject']]);
        self::assertSame([gmdate('Y-m-d') => 1], Inbox::for($panel->plugin())->ticketsByDay());
    }

    public function test_an_event_not_signed_with_the_secret_is_refused(): void
    {
        $event = ['event' => 'chat:start', 'chatId' => 'chat-1'];
        $panel = $this->panel();

        self::assertSame(403, $this->event($panel, $event, 'another-secret')->status);
        self::assertSame(403, $panel->webhook('events', json_encode($event, JSON_THROW_ON_ERROR))->status);
        self::assertSame([], Inbox::for($panel->plugin())->chats());

        // With no secret set, not even one signed with an empty key.
        self::assertSame(403, $this->event($this->panel(['property_id' => self::PROPERTY]), $event, '')->status);
    }

    public function test_the_secret_lives_only_in_the_panels_setting(): void
    {
        $panel = $this->panel(['property_id' => self::PROPERTY]);

        // A key an older version kept in the plugin's data is not read.
        Settings::for($panel->plugin())->save(['webhook_secret' => 'old-secret']);
        self::assertSame('', Settings::for($panel->plugin())->webhookSecret());
        self::assertTrue(Settings::for($panel->plugin())->hasLegacyWebhookSecret());
        self::assertSame(403, $this->event($panel, ['event' => 'chat:start', 'chatId' => 'c'], 'old-secret')->status);
        self::assertTrue($panel->page('settings', panel: 'admin')->contains('The webhook secret key has moved'));

        // Saving the form drops it, and never draws the panel's own.
        $this->saveSettings($panel);
        self::assertFalse(Settings::for($panel->plugin())->hasLegacyWebhookSecret());
        self::assertFalse($this->panel()->page('settings', panel: 'admin')->contains(self::SECRET));
    }

    public function test_an_old_event_is_refused(): void
    {
        $panel = $this->panel();
        $event = ['event' => 'chat:start', 'chatId' => 'chat-1', 'time' => gmdate('c', time() - 3600)];

        self::assertSame(400, $this->event($panel, $event)->status);
        self::assertSame([], Inbox::for($panel->plugin())->chats());

        $body = json_encode(['event' => 'chat:start', 'chatId' => 'chat-1'], JSON_THROW_ON_ERROR);
        $timeless = $panel->webhook('events', $body, ['X-Tawk-Signature' => hash_hmac('sha1', $body, self::SECRET)]);
        self::assertSame(400, $timeless->status);
    }

    public function test_the_same_call_played_back_is_answered_and_ignored(): void
    {
        $panel = $this->panel();
        $body = json_encode(['event' => 'chat:start', 'chatId' => 'chat-1', 'time' => gmdate('c'), 'message' => ['text' => 'Hi']], JSON_THROW_ON_ERROR);
        $headers = ['X-Tawk-Signature' => hash_hmac('sha1', $body, self::SECRET)];

        self::assertSame(200, $panel->webhook('events', $body, $headers)->status);

        // The visitor's row is cleared; a replay must not bring it back.
        Inbox::for($panel->plugin())->clearChats();
        self::assertSame(200, $panel->webhook('events', $body, $headers)->status);
        self::assertSame([], Inbox::for($panel->plugin())->chats());
    }

    public function test_a_ticket_arrives_through_the_route_with_its_text_cut_to_size(): void
    {
        $panel = $this->panel();
        $result = $this->event($panel, [
            'event' => 'ticket:create',
            'requester' => ['name' => str_repeat('n', 300), 'email' => 'jo@example.com'],
            'ticket' => ['id' => 'ticket-9', 'humanId' => 9, 'subject' => str_repeat('s', 500), 'message' => 'Private body'],
        ]);

        self::assertSame(200, $result->status);

        $row = $panel->page('tickets', panel: 'admin')->rows()[0];
        self::assertSame(9, $row['number']);
        self::assertSame(200, mb_strlen($row['subject']));
        self::assertSame(100, mb_strlen($row['name']));
        self::assertFalse($panel->page('tickets', panel: 'admin')->contains('Private body'));
    }

    public function test_a_ticket_without_an_id_or_with_a_wrong_signature_is_not_listed(): void
    {
        $panel = $this->panel();

        self::assertSame(200, $this->event($panel, ['event' => 'ticket:create', 'ticket' => ['humanId' => 1, 'subject' => 'No id']])->status);
        self::assertSame(403, $this->event($panel, ['event' => 'ticket:create', 'ticket' => ['id' => 't1']], 'wrong')->status);
        self::assertSame([], Inbox::for($panel->plugin())->tickets());
    }

    public function test_a_ticket_is_forgotten_after_the_retention_period(): void
    {
        $panel = $this->panel(['property_id' => self::PROPERTY, 'webhook_secret' => self::SECRET, 'retention_days' => 30]);
        $old = gmdate('c', time() - 40 * 86400);

        // Too old to arrive through the route, so written as a past event would have been.
        $inbox = Inbox::for($panel->plugin());
        $inbox->record(['event' => 'ticket:create', 'time' => $old, 'ticket' => ['id' => 'old', 'humanId' => 1, 'subject' => 'Old']]);
        $this->event($panel, ['event' => 'ticket:create', 'ticket' => ['id' => 'new', 'humanId' => 2, 'subject' => 'New']]);

        self::assertSame([2], array_column($inbox->tickets(), 'number'));
    }

    public function test_retention_zero_keeps_everything_and_the_form_refuses_nonsense(): void
    {
        $panel = $this->panel(['property_id' => self::PROPERTY, 'webhook_secret' => self::SECRET, 'retention_days' => 0]);
        Inbox::for($panel->plugin())->record(['event' => 'ticket:create', 'time' => gmdate('c', time() - 900 * 86400), 'ticket' => ['id' => 'old', 'humanId' => 1, 'subject' => 'Old']]);

        self::assertCount(1, Inbox::for($panel->plugin())->tickets());
        self::assertArrayHasKey('retention_days', $this->saveSettings($panel, ['retention_days' => '-5'])->errors());
        self::assertSame([], $this->saveSettings($panel, ['retention_days' => '14'])->errors());
        self::assertSame(14, Settings::for($panel->plugin())->retentionDays());
    }

    public function test_visitor_data_can_be_deleted_in_one_step(): void
    {
        $panel = $this->panel();
        $this->event($panel, ['event' => 'chat:start', 'chatId' => 'chat-1', 'visitor' => ['email' => 'jo@example.com']]);
        $this->event($panel, ['event' => 'ticket:create', 'ticket' => ['id' => 't1', 'humanId' => 1, 'subject' => 'Hi'], 'requester' => ['email' => 'jo@example.com']]);
        $panel->page('live-chat', 'acme');

        $panel->action('settings', 'purge-visitor-data', panel: 'admin');

        $inbox = Inbox::for($panel->plugin());
        self::assertSame([[], [], []], [$inbox->chats(), $inbox->tickets(), $panel->plugin()->store()->get('recent', [])]);
        self::assertSame([], $inbox->chatsByDay());
    }

    public function test_visits_are_counted_each_time(): void
    {
        $panel = $this->panel();

        foreach (['acme', 'beta', 'acme'] as $account) {
            $panel->page('live-chat', $account);
        }

        $store = $panel->plugin()->store();
        self::assertSame([gmdate('Y-m-d') => 3], $store->get('opens_by_day'));
        self::assertCount(3, $store->get('recent'));
    }

    public function test_a_wrong_id_is_refused_under_its_field(): void
    {
        $panel = $this->panel([]);

        self::assertArrayHasKey('property_id', $this->saveSettings($panel, ['property_id' => 'nope'])->errors());
        self::assertFalse(Widget::fromSettings($panel->plugin())->isConfigured());
    }

    public function test_what_the_panels_own_form_changed_wins(): void
    {
        $panel = $this->panel(['property_id' => 'bbbbbbbbbbbbbbbbbbbbbbbb']);
        $this->saveSettings($panel, ['widget_id' => 'kept']);

        self::assertTrue($panel->hook(Hook::PLUGIN_CONFIGURED, ['changed' => ['property_id']])->ok());

        $widget = Widget::fromSettings($panel->plugin());
        self::assertSame(['bbbbbbbbbbbbbbbbbbbbbbbb', 'kept'], [$widget->propertyId, $widget->widgetId]);
    }

    public function test_the_operators_texts_reach_the_customer(): void
    {
        $panel = $this->panel();

        $panel->action('customer-page', 'save-customer-page', input: [
            'intro' => 'Hello from support',
            'hours' => 'Weekdays 9 to 18',
            'answers' => [
                ['question' => 'How do I add a domain?', 'answer' => 'Open Domains.'],
                ['question' => '', 'answer' => ''],
            ],
        ], panel: 'admin');

        $page = $panel->page('live-chat', 'acme');

        foreach (['Hello from support', 'Weekdays 9 to 18', 'How do I add a domain?', 'Open Domains.'] as $text) {
            self::assertTrue($page->contains($text), $text);
        }

        self::assertCount(1, Settings::for($panel->plugin())->answers());
    }

    public function test_a_question_without_an_answer_is_refused(): void
    {
        $result = $this->panel()->action('customer-page', 'save-customer-page', input: [
            'answers' => [['question' => 'And?', 'answer' => '']],
        ], panel: 'admin');

        self::assertArrayHasKey('answers', $result->errors());
    }

    public function test_checking_the_widget_reports_what_tawk_to_said(): void
    {
        $url = 'https://embed.tawk.to/**';

        $panel = $this->panel()->on('GET', $url, 'script');
        self::assertStringContainsString('has this widget', (string) $panel->action('settings', 'check-widget', panel: 'admin')->message());
        self::assertSame('ok', $panel->health()['status'] ?? null);

        $panel->on('GET', $url, 'Not Found', 404);
        self::assertStringContainsString('no widget', (string) $panel->action('settings', 'check-widget', panel: 'admin')->message());
        self::assertSame('degraded', $panel->health()['status'] ?? null);

        $panel->on('GET', $url, new TransportException('Connection refused.'));
        self::assertStringContainsString('could not reach', (string) $panel->action('settings', 'check-widget', panel: 'admin')->message());
    }

    public function test_the_notice_and_the_menu_link_follow_the_configuration(): void
    {
        $configured = $this->panel();
        $empty = $this->panel([]);

        self::assertTrue($configured->page('chat-link', 'acme')->contains('/client/plugins/tawkto/live-chat'));
        self::assertFalse($configured->page('unconfigured-notice', panel: 'admin')->contains('not set up'));
        self::assertFalse($empty->page('chat-link', 'acme')->contains('live-chat'));
        self::assertTrue($empty->page('unconfigured-notice', panel: 'admin')->contains('not set up'));
        self::assertSame('failing', $empty->health()['status'] ?? null);
    }
}
