<?php

declare(strict_types=1);

namespace AdminBolt\TawkTo\Tests;

use AdminBolt\Plugin\Config;
use AdminBolt\Plugin\Hook\Signature;
use AdminBolt\Plugin\Http\HttpClient;
use AdminBolt\Plugin\Http\HttpResponse;
use AdminBolt\Plugin\Manifest;
use AdminBolt\Plugin\Plugin;
use AdminBolt\Plugin\Ui\UiRequest;
use AdminBolt\TawkTo\Activity;
use AdminBolt\TawkTo\Ui\AdminPage;
use AdminBolt\TawkTo\Ui\ChatApp;
use AdminBolt\TawkTo\Settings;
use AdminBolt\TawkTo\Ui\Slots;
use AdminBolt\TawkTo\Visitor;
use AdminBolt\TawkTo\Widget;
use PHPUnit\Framework\TestCase;

/**
 * The whole plugin, with no panel and no browser.
 *
 * Both halves are reachable from here: the pages are functions of a signed
 * envelope, and the one call this plugin makes outside the panel goes through
 * the SDK's transport, so a fake client sees it.
 */
final class PluginTest extends TestCase
{
    private const HOOK_SECRET = 'test-hook-secret';
    private const PROPERTY = '5f1a2b3c4d5e6f7a8b9c0d1e';

    /** @var list<string> */
    private array $directories = [];

    private function plugin(array $settings = [], ?HttpClient $http = null, ?string $data = null): Plugin
    {
        return Plugin::create(
            Manifest::fromFile(__DIR__ . '/../plugin.json'),
            Config::fromArray([
                'panel' => ['url' => 'https://panel.test:2087'],
                'plugin' => ['id' => 'tawkto'],
                'api' => ['key' => 'k', 'secret' => 's'],
                'hooks' => ['secret' => self::HOOK_SECRET],
                'settings' => $settings,
                'paths' => $data === null ? [] : ['data' => $data, 'logs' => $data],
            ], 'test'),
            http: $http,
        );
    }

    /** Everything a working install has, so a test only names what it changes. */
    private function configured(array $overrides = []): array
    {
        return [
            'property_id' => self::PROPERTY,
            'widget_id' => 'default',
            'identify_visitors' => true,
            'display' => 'maximized',
            'sidebar_link' => true,
            ...$overrides,
        ];
    }

    private function dataDirectory(): string
    {
        $path = sys_get_temp_dir() . '/tawkto-test-' . bin2hex(random_bytes(6));
        mkdir($path, 0o755, true);
        $this->directories[] = $path;

        return $path;
    }

    protected function tearDown(): void
    {
        foreach ($this->directories as $directory) {
            foreach ((array) glob($directory . '/*') as $file) {
                @unlink((string) $file);
            }

            @rmdir($directory);
        }

        parent::tearDown();
    }

    /** @return array{0: array<string, string>, 1: string} */
    private function uiDelivery(string $slug, ?string $action = null, array $extra = []): array
    {
        $body = json_encode([
            'slug' => $slug,
            'panel' => 'client',
            'viewer' => ['id' => 3, 'name' => 'Jo Rivers', 'email' => 'jo@example.com'],
            'hosting_account' => ['id' => 7, 'username' => 'acme', 'grant' => 'grant-token'],
            'action' => $action,
            ...$extra,
        ], JSON_THROW_ON_ERROR);

        $timestamp = time();

        return [
            [
                Signature::HEADER_SIGNATURE => Signature::compute(self::HOOK_SECRET, $timestamp, $body),
                Signature::HEADER_TIMESTAMP => (string) $timestamp,
            ],
            $body,
        ];
    }

    private function request(string $slug, string $panel = 'client', array $viewer = ['id' => 3, 'name' => 'Jo Rivers', 'email' => 'jo@example.com']): UiRequest
    {
        return UiRequest::fromArray([
            'slug' => $slug,
            'panel' => $panel,
            'viewer' => $viewer,
            'hosting_account' => $panel === 'client'
                ? ['id' => 7, 'username' => 'acme', 'grant' => 'grant-token']
                : [],
        ]);
    }

    /** An operator submitting the settings form on the admin page. */
    private function submission(array $input): UiRequest
    {
        return UiRequest::fromArray([
            'slug' => 'tawkto',
            'panel' => 'admin',
            'viewer' => ['id' => 1, 'name' => 'Operator'],
            'action' => 'save-settings',
            'input' => $input,
        ]);
    }

    /** Everything the settings form sends, so a test only names what it changes. */
    private function submitted(array $overrides = []): array
    {
        return [
            'property_id' => self::PROPERTY,
            'widget_id' => 'default',
            'api_key' => '',
            'identify_visitors' => true,
            'display' => 'maximized',
            'sidebar_link' => true,
            ...$overrides,
        ];
    }

    public function test_the_shipped_manifest_is_valid(): void
    {
        self::assertSame([], Manifest::validate(
            json_decode((string) file_get_contents(__DIR__ . '/../plugin.json'), true, 512, JSON_THROW_ON_ERROR)
        ));
    }

    public function test_the_front_end_the_manifest_promises_is_actually_shipped(): void
    {
        // The manifest says this page is a front end the panel embeds. If the
        // bundle is not there the page renders nothing and says nothing, so
        // it is worth failing a build over.
        self::assertFileExists(__DIR__ . '/../ui/dist/index.html');
        self::assertFileExists(__DIR__ . '/../ui/dist/app.js');
    }

    public function test_everything_the_manifest_declares_is_wired_in_the_entrypoint(): void
    {
        // The failure this catches is silent: rename a slug in the manifest
        // and the panel puts a menu entry in front of customers that opens
        // onto nothing, or delivers a hook no handler is listening for.
        $entrypoint = (string) file_get_contents(__DIR__ . '/../public/index.php');
        $manifest = Manifest::fromFile(__DIR__ . '/../plugin.json');

        foreach ($manifest->pageSlugs() as $slug) {
            self::assertStringContainsString("'" . $slug . "'", $entrypoint, $slug . ' is declared but never registered.');
        }

        foreach ($manifest->slotSlugs() as $slug) {
            self::assertStringContainsString("slot('" . $slug . "'", $entrypoint, $slug . ' is declared but never registered.');
        }

        foreach ($manifest->hookNames() as $hook) {
            self::assertStringContainsString(
                strtoupper(str_replace('.', '_', $hook)),
                $entrypoint,
                $hook . ' is subscribed to but never handled.'
            );
        }
    }

    public function test_an_identifier_that_is_not_one_is_not_configuration(): void
    {
        // These two end up in the src of a script tag, so anything that is
        // not plainly an identifier has to be no configuration at all rather
        // than a URL built out of whatever was typed into a form.
        self::assertFalse((new Widget('"></script><script>alert(1)'))->isConfigured());
        self::assertFalse((new Widget(self::PROPERTY, '../../evil'))->isConfigured());
        self::assertFalse((new Widget('short'))->isConfigured());
        self::assertTrue((new Widget(self::PROPERTY, 'default'))->isConfigured());
    }

    public function test_the_embed_and_direct_urls_are_built_from_the_two_ids(): void
    {
        $widget = new Widget(self::PROPERTY, '1abc2def');

        self::assertSame('https://embed.tawk.to/' . self::PROPERTY . '/1abc2def', $widget->embedUrl());
        self::assertSame('https://tawk.to/chat/' . self::PROPERTY . '/1abc2def', $widget->directChatUrl());
        self::assertNull((new Widget(''))->embedUrl());
    }

    public function test_secure_mode_signs_the_address_with_the_api_key(): void
    {
        $widget = new Widget(self::PROPERTY, 'default', 'the-api-key');

        self::assertTrue($widget->isSecure());
        self::assertSame(
            hash_hmac('sha256', 'jo@example.com', 'the-api-key'),
            $widget->hashFor('jo@example.com')
        );
    }

    public function test_without_an_api_key_there_is_nothing_to_sign_with(): void
    {
        self::assertFalse((new Widget(self::PROPERTY))->isSecure());
        self::assertNull((new Widget(self::PROPERTY))->hashFor('jo@example.com'));
    }

    public function test_turning_identification_off_turns_secure_mode_off_with_it(): void
    {
        $widget = new Widget(self::PROPERTY, 'default', 'the-api-key', Widget::DISPLAY_MAXIMIZED, identifyVisitors: false);

        self::assertFalse($widget->isSecure());
        self::assertNull($widget->hashFor('jo@example.com'));
    }

    public function test_the_visitor_comes_from_the_signed_envelope(): void
    {
        $plugin = $this->plugin($this->configured(['api_key' => 'the-api-key']));
        $visitor = Visitor::resolve($plugin, Widget::fromSettings($plugin), $this->request('live-chat'));

        self::assertSame('Jo Rivers', $visitor->name);
        self::assertSame('jo@example.com', $visitor->email);
        self::assertSame(hash_hmac('sha256', 'jo@example.com', 'the-api-key'), $visitor->hash);
    }

    public function test_an_envelope_without_an_address_falls_back_to_the_account(): void
    {
        $http = new RecordingHttpClient(new HttpResponse(200, json_encode([
            'username' => 'acme',
            'email' => 'billing@acme.test',
        ], JSON_THROW_ON_ERROR)));

        $plugin = $this->plugin($this->configured(), http: $http, data: $this->dataDirectory());
        $visitor = Visitor::resolve(
            $plugin,
            Widget::fromSettings($plugin),
            $this->request('live-chat', viewer: ['id' => 3, 'name' => 'Jo Rivers'])
        );

        self::assertSame('billing@acme.test', $visitor->email);

        // Read for one account, and the panel said which.
        self::assertSame('acme', $http->lastHeaders['X-Hosting-Account'] ?? null);
    }

    public function test_a_second_visit_does_not_ask_the_panel_again(): void
    {
        $http = new RecordingHttpClient(new HttpResponse(200, json_encode([
            'email' => 'billing@acme.test',
        ], JSON_THROW_ON_ERROR)));

        $plugin = $this->plugin($this->configured(), http: $http, data: $this->dataDirectory());
        $request = $this->request('live-chat', viewer: ['id' => 3, 'name' => 'Jo Rivers']);

        Visitor::resolve($plugin, Widget::fromSettings($plugin), $request);
        Visitor::resolve($plugin, Widget::fromSettings($plugin), $request);

        self::assertSame(1, $http->calls);
    }

    public function test_a_panel_that_will_not_answer_still_opens_the_chat(): void
    {
        $plugin = $this->plugin($this->configured(), http: new FailingHttpClient(), data: $this->dataDirectory());
        $visitor = Visitor::resolve(
            $plugin,
            Widget::fromSettings($plugin),
            $this->request('live-chat', viewer: ['id' => 3, 'name' => 'Jo Rivers'])
        );

        self::assertNull($visitor->email);
        self::assertSame('Jo Rivers', $visitor->name);
    }

    public function test_turning_identification_off_sends_nothing_about_the_customer(): void
    {
        $plugin = $this->plugin($this->configured(['identify_visitors' => false, 'api_key' => 'the-api-key']));
        $visitor = Visitor::resolve($plugin, Widget::fromSettings($plugin), $this->request('live-chat'));

        self::assertSame([], $visitor->toArray());
    }

    public function test_the_chat_page_gets_the_widget_and_the_visitor_but_never_the_key(): void
    {
        $plugin = $this->plugin($this->configured(['api_key' => 'the-api-key']), data: $this->dataDirectory());
        $plugin->action('state', (new ChatApp($plugin))->state(...));

        [$headers, $body] = $this->uiDelivery('live-chat', 'state');
        $result = $plugin->httpRuntime()->handle('POST', '/ui/live-chat/state', $headers, $body);
        $data = $result->json()['result']['data'];

        self::assertTrue($data['configured']);
        self::assertSame('https://embed.tawk.to/' . self::PROPERTY . '/default', $data['embed']);
        self::assertTrue($data['secure']);
        self::assertSame('jo@example.com', $data['visitor']['email']);
        self::assertSame(hash_hmac('sha256', 'jo@example.com', 'the-api-key'), $data['visitor']['hash']);

        // The key itself is the whole proof, and it never leaves the plugin.
        self::assertStringNotContainsString('the-api-key', $result->body);
    }

    public function test_an_unconfigured_panel_tells_the_customer_so_rather_than_failing(): void
    {
        $plugin = $this->plugin([], data: $this->dataDirectory());
        $plugin->action('state', (new ChatApp($plugin))->state(...));

        [$headers, $body] = $this->uiDelivery('live-chat', 'state');
        $data = $plugin->httpRuntime()->handle('POST', '/ui/live-chat/state', $headers, $body)->json()['result']['data'];

        self::assertFalse($data['configured']);
        self::assertArrayNotHasKey('embed', $data);
        self::assertStringContainsString('not set up', $data['message']);
    }

    public function test_opening_the_page_is_counted_for_the_operator(): void
    {
        $data = $this->dataDirectory();
        $plugin = $this->plugin($this->configured(), data: $data);
        $plugin->action('state', (new ChatApp($plugin))->state(...));

        [$headers, $body] = $this->uiDelivery('live-chat', 'state');
        $plugin->httpRuntime()->handle('POST', '/ui/live-chat/state', $headers, $body);

        $activity = new Activity($plugin->store());

        self::assertSame(1, $activity->total());
        self::assertSame(1, $activity->openedToday());
        self::assertSame('acme', $activity->recent()[0]['account']);
        self::assertTrue($activity->recent()[0]['identified']);
    }

    public function test_the_operator_page_reports_what_is_connected(): void
    {
        $data = $this->dataDirectory();
        $plugin = $this->plugin($this->configured(['api_key' => 'the-api-key']), data: $data);
        $plugin->page('tawkto', (new AdminPage($plugin))->render(...));

        [$headers, $body] = $this->uiDelivery('tawkto');
        $rendered = $plugin->httpRuntime()->handle('POST', '/ui/tawkto', $headers, $body)->json()['page'];

        self::assertSame('Tawk.to Live Chat', $rendered['heading']);
        self::assertSame('Verified', $rendered['stats'][2]['value']);
        self::assertStringNotContainsString('the-api-key', json_encode($rendered, JSON_THROW_ON_ERROR));
    }

    public function test_the_operator_page_says_what_is_wrong_when_nothing_works(): void
    {
        $plugin = $this->plugin(['property_id' => 'not-an-id'], data: $this->dataDirectory());
        $plugin->page('tawkto', (new AdminPage($plugin))->render(...));

        [$headers, $body] = $this->uiDelivery('tawkto');
        $rendered = $plugin->httpRuntime()->handle('POST', '/ui/tawkto', $headers, $body)->json()['page'];

        self::assertSame('alert', $rendered['components'][0]['type']);
        self::assertStringContainsString('does not look like one tawk.to issues', $rendered['components'][0]['body']);
    }

    public function test_checking_the_widget_asks_tawk_to(): void
    {
        $http = new RecordingHttpClient(new HttpResponse(200, 'var Tawk_API=Tawk_API||{};'));
        $plugin = $this->plugin($this->configured(), http: $http, data: $this->dataDirectory());

        $response = (new AdminPage($plugin))->check($this->request('tawkto', 'admin'));

        self::assertSame(
            'https://embed.tawk.to/' . self::PROPERTY . '/default',
            $http->lastUrl
        );
        self::assertFalse($response->hasErrors());
        self::assertStringContainsString('served the widget', (new Activity($plugin->store()))->lastCheck()['message']);
        self::assertTrue((new Activity($plugin->store()))->lastCheck()['reachable']);
    }

    public function test_a_property_tawk_to_does_not_have_is_reported_as_that(): void
    {
        $http = new RecordingHttpClient(new HttpResponse(404, 'Not Found'));
        $plugin = $this->plugin($this->configured(), http: $http, data: $this->dataDirectory());

        (new AdminPage($plugin))->check($this->request('tawkto', 'admin'));
        $check = (new Activity($plugin->store()))->lastCheck();

        self::assertFalse($check['reachable']);
        self::assertStringContainsString('does not have a widget with those two IDs', $check['message']);
    }

    public function test_tawk_to_being_unreachable_is_reported_rather_than_thrown(): void
    {
        $plugin = $this->plugin($this->configured(), http: new FailingHttpClient(), data: $this->dataDirectory());

        $response = (new AdminPage($plugin))->check($this->request('tawkto', 'admin'));

        self::assertFalse((new Activity($plugin->store()))->lastCheck()['reachable']);
        self::assertStringContainsString('could not reach tawk.to', json_encode($response, JSON_THROW_ON_ERROR));
    }

    public function test_the_sidebar_links_to_the_chat_page_only_while_there_is_one(): void
    {
        $configured = $this->plugin($this->configured());
        $slot = (new Slots($configured))->chatLink($this->request('chat-link'));

        self::assertStringContainsString(
            '/client/plugins/tawkto/live-chat',
            json_encode($slot, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES)
        );

        $unconfigured = $this->plugin();

        self::assertSame([], (new Slots($unconfigured))->chatLink($this->request('chat-link'))->jsonSerialize()['components']);
    }

    public function test_the_sidebar_link_can_be_switched_off(): void
    {
        $plugin = $this->plugin($this->configured(['sidebar_link' => false]));

        self::assertSame(
            [],
            (new Slots($plugin))->chatLink($this->request('chat-link'))->jsonSerialize()['components']
        );
    }

    public function test_the_operator_is_warned_only_while_chat_is_not_answering(): void
    {
        $unconfigured = (new Slots($this->plugin()))->unconfiguredNotice($this->request('unconfigured-notice', 'admin'));
        $configured = (new Slots($this->plugin($this->configured())))->unconfiguredNotice($this->request('unconfigured-notice', 'admin'));

        self::assertStringContainsString('not answering', json_encode($unconfigured, JSON_THROW_ON_ERROR));
        self::assertSame([], $configured->jsonSerialize()['components']);
    }

    public function test_the_operator_can_set_the_credentials_from_the_admin_page(): void
    {
        // The reason this form exists: the panel writes the manifest settings
        // at their defaults and has nothing to change them with, and a secret
        // has no default, so an API key set nowhere else would never be set.
        $plugin = $this->plugin([], data: $this->dataDirectory());

        $response = (new AdminPage($plugin))->save($this->submission($this->submitted([
            'api_key' => 'the-api-key',
            'widget_id' => '1abc2def',
        ])));

        self::assertFalse($response->hasErrors());

        $widget = Widget::fromSettings($plugin);

        self::assertTrue($widget->isConfigured());
        self::assertSame(self::PROPERTY, $widget->propertyId());
        self::assertSame('1abc2def', $widget->widgetId());
        self::assertTrue($widget->isSecure());
        self::assertSame(hash_hmac('sha256', 'jo@example.com', 'the-api-key'), $widget->hashFor('jo@example.com'));
    }

    public function test_what_the_operator_saved_wins_over_the_manifest_default(): void
    {
        $plugin = $this->plugin($this->configured(['display' => 'maximized']), data: $this->dataDirectory());

        (new AdminPage($plugin))->save($this->submission($this->submitted(['display' => 'inline'])));

        self::assertSame('inline', Widget::fromSettings($plugin)->display());
    }

    public function test_a_blank_api_key_keeps_the_one_already_stored(): void
    {
        // A secret field is write-only, so the page it came from never had
        // the current value to send back. Blank means "I did not retype it".
        $plugin = $this->plugin([], data: $this->dataDirectory());
        $page = new AdminPage($plugin);

        $page->save($this->submission($this->submitted(['api_key' => 'the-api-key'])));
        $page->save($this->submission($this->submitted(['api_key' => '', 'widget_id' => 'second'])));

        $widget = Widget::fromSettings($plugin);

        self::assertSame('second', $widget->widgetId());
        self::assertTrue($widget->isSecure());
    }

    public function test_a_new_api_key_replaces_the_old_one(): void
    {
        $plugin = $this->plugin([], data: $this->dataDirectory());
        $page = new AdminPage($plugin);

        $page->save($this->submission($this->submitted(['api_key' => 'first-key'])));
        $page->save($this->submission($this->submitted(['api_key' => 'second-key'])));

        self::assertSame(
            hash_hmac('sha256', 'jo@example.com', 'second-key'),
            Widget::fromSettings($plugin)->hashFor('jo@example.com')
        );
    }

    public function test_the_api_key_can_be_thrown_away_on_purpose(): void
    {
        $plugin = $this->plugin([], data: $this->dataDirectory());
        $page = new AdminPage($plugin);

        $page->save($this->submission($this->submitted(['api_key' => 'the-api-key'])));
        self::assertTrue(Settings::for($plugin)->hasApiKey());

        $page->forgetApiKey($this->request('tawkto', 'admin'));

        self::assertFalse(Settings::for($plugin)->hasApiKey());
        self::assertFalse(Widget::fromSettings($plugin)->isSecure());
        // Chat still works without it, it is just not verified.
        self::assertTrue(Widget::fromSettings($plugin)->isConfigured());
    }

    public function test_an_identifier_that_would_not_work_is_refused_under_its_field(): void
    {
        $plugin = $this->plugin([], data: $this->dataDirectory());

        $response = (new AdminPage($plugin))->save($this->submission($this->submitted([
            'property_id' => '"></script><script>alert(1)',
        ])));

        self::assertTrue($response->hasErrors());
        self::assertArrayHasKey('property_id', $response->jsonSerialize()['errors']);
        // Nothing was saved, so nothing half-configured is left behind.
        self::assertFalse(Widget::fromSettings($plugin)->isConfigured());
    }

    public function test_an_empty_property_id_says_so_rather_than_failing_a_pattern(): void
    {
        $plugin = $this->plugin([], data: $this->dataDirectory());

        $response = (new AdminPage($plugin))->save($this->submission($this->submitted(['property_id' => ''])));

        self::assertStringContainsString(
            'what connects this panel',
            $response->jsonSerialize()['errors']['property_id'][0]
        );
    }

    public function test_a_toggle_switched_off_is_saved_as_off(): void
    {
        $plugin = $this->plugin($this->configured(), data: $this->dataDirectory());

        (new AdminPage($plugin))->save($this->submission($this->submitted([
            'identify_visitors' => false,
            'sidebar_link' => false,
        ])));

        self::assertFalse(Widget::fromSettings($plugin)->identifiesVisitors());
        self::assertSame(
            [],
            (new Slots($plugin))->chatLink($this->request('chat-link'))->jsonSerialize()['components']
        );
    }

    public function test_saving_forgets_a_check_that_described_the_old_property(): void
    {
        $plugin = $this->plugin([], data: $this->dataDirectory());
        $activity = new Activity($plugin->store());
        $activity->recordCheck(true, 'Some older property answered.');

        (new AdminPage($plugin))->save($this->submission($this->submitted()));

        self::assertNull((new Activity($plugin->store()))->lastCheck());
    }

    public function test_the_stored_api_key_is_never_drawn_on_the_page(): void
    {
        $plugin = $this->plugin([], data: $this->dataDirectory());
        $page = new AdminPage($plugin);
        $page->save($this->submission($this->submitted(['api_key' => 'the-api-key'])));

        $plugin->page('tawkto', $page->render(...));

        [$headers, $body] = $this->uiDelivery('tawkto');
        $result = $plugin->httpRuntime()->handle('POST', '/ui/tawkto', $headers, $body);

        self::assertStringNotContainsString('the-api-key', $result->body);
        self::assertStringContainsString('Stored.', $result->body);
    }

    public function test_the_form_submits_to_an_action_the_entrypoint_registers(): void
    {
        $plugin = $this->plugin($this->configured(), data: $this->dataDirectory());
        $plugin->page('tawkto', (new AdminPage($plugin))->render(...));

        [$headers, $body] = $this->uiDelivery('tawkto');
        $rendered = $plugin->httpRuntime()->handle('POST', '/ui/tawkto', $headers, $body)->json()['page'];

        $form = null;

        foreach ($rendered['components'] as $component) {
            foreach ($component['components'] ?? [] as $inner) {
                if (($inner['type'] ?? null) === 'form') {
                    $form = $inner;
                }
            }
        }

        self::assertNotNull($form, 'The admin page draws no settings form.');
        self::assertSame('save-settings', $form['action']);
        self::assertStringContainsString(
            "action('" . $form['action'] . "'",
            (string) file_get_contents(__DIR__ . '/../public/index.php')
        );
    }

    public function test_an_unsigned_request_never_reaches_the_plugin(): void
    {
        $plugin = $this->plugin($this->configured(), data: $this->dataDirectory());
        $plugin->action('state', (new ChatApp($plugin))->state(...));

        [, $body] = $this->uiDelivery('live-chat', 'state');

        self::assertSame(401, $plugin->httpRuntime()->handle('POST', '/ui/live-chat/state', [], $body)->status);
    }
}

/** Remembers the last call, and answers with whatever the test handed it. */
final class RecordingHttpClient implements HttpClient
{
    public int $calls = 0;
    public ?string $lastUrl = null;
    /** @var array<string, string> */
    public array $lastHeaders = [];

    public function __construct(private readonly HttpResponse $response)
    {
    }

    public function send(string $method, string $url, array $headers = [], ?string $body = null): HttpResponse
    {
        ++$this->calls;
        $this->lastUrl = $url;
        $this->lastHeaders = $headers;

        return $this->response;
    }
}

/** A network that is not there. */
final class FailingHttpClient implements HttpClient
{
    public function send(string $method, string $url, array $headers = [], ?string $body = null): HttpResponse
    {
        throw new \AdminBolt\Plugin\Exception\TransportException('Connection refused.');
    }
}
