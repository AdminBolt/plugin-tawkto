<?php

/**
 * The plugin's entrypoint.
 *
 * Everything below runs outside the panel: its own process, its own user, its
 * own release cycle. Read top to bottom it is the whole plugin: a page the
 * customer opens to talk to somebody, a page the operator opens to see
 * whether that is working, and two lines drawn in the panel's own chrome.
 *
 * What is not here is a settings form. The credentials are declared in
 * plugin.json, so the panel renders the form, stores them encrypted and hands
 * them back through runtime.json. The API key is a secret setting, which the
 * panel will let an operator replace but never read back.
 */

declare(strict_types=1);

use AdminBolt\Plugin\Hook\Hook;
use AdminBolt\Plugin\Hook\HookRequest;
use AdminBolt\Plugin\Hook\HookResponse;
use AdminBolt\Plugin\Plugin;
use AdminBolt\TawkTo\Activity;
use AdminBolt\TawkTo\Ui\AdminPage;
use AdminBolt\TawkTo\Ui\ChatApp;
use AdminBolt\TawkTo\Ui\Slots;
use AdminBolt\TawkTo\Widget;

require __DIR__ . '/../vendor/autoload.php';

$plugin = Plugin::boot(__DIR__);

// The customer's page. A chat widget is a third-party script, and the panel's
// components draw data rather than markup, so this is one of the few pages
// worth serving as a front end of its own. The plugin still decides
// everything on it; the bundle only puts the script on the page.
$chat = new ChatApp($plugin);

$plugin->app('live-chat', __DIR__ . '/../ui/dist');
$plugin->action('state', $chat->state(...));

// The operator's page, in the admin panel. A different question - is this
// connected, and are customers finding it - for a different person, which is
// why it is a page of its own rather than a section on the customer's.
$admin = new AdminPage($plugin);

$plugin->page('tawkto', $admin->render(...));
$plugin->action('check-widget', $admin->check(...));
$plugin->action('forget-activity', $admin->forget(...));

// The two small things drawn in the panel's own chrome: a way to reach chat
// from wherever a customer got stuck, and a warning to the operator while
// nobody can reach it at all.
$slots = new Slots($plugin);

$plugin->slot('chat-link', $slots->chatLink(...));
$plugin->slot('unconfigured-notice', $slots->unconfiguredNotice(...));

// Fired whenever an operator saves the settings form. The recorded check
// describes the property that was configured a moment ago, so it goes.
$plugin->on(Hook::PLUGIN_CONFIGURED, function (HookRequest $hook) use ($plugin) {
    $widget = Widget::fromSettings($plugin);

    (new Activity($plugin->store()))->forgetCheck();

    $plugin->logger()->info('The chat widget was reconfigured', [
        'configured' => $widget->isConfigured(),
        'secure_mode' => $widget->isSecure(),
        'changed' => array_keys($hook->payload('changed', [])),
    ]);

    return HookResponse::ok();
});

$plugin->run();
