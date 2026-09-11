<?php

/**
 * The plugin's entrypoint.
 *
 * Everything below runs outside the panel: its own process, its own user, its
 * own release cycle. Read top to bottom it is the whole plugin: a page the
 * customer opens to talk to somebody, a page the operator opens to configure
 * that and see whether it is working, and two lines drawn in the panel's own
 * chrome.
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
//
// It is also where the credentials are set, which is not where they belong.
// The manifest declares them so that a panel which renders its settings form
// stores them encrypted; this panel writes them at their defaults and offers
// nothing to change them with, and a secret has no default. Until that form
// exists, a plugin with an unsettable API key is a plugin with a feature
// nobody can switch on.
$admin = new AdminPage($plugin);

$plugin->page('tawkto', $admin->render(...));
$plugin->action('save-settings', $admin->save(...));
$plugin->action('forget-api-key', $admin->forgetApiKey(...));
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
