<?php

declare(strict_types=1);

namespace AdminBolt\TawkTo\Ui;

use AdminBolt\Plugin\Plugin;
use AdminBolt\Plugin\Ui\Alert;
use AdminBolt\Plugin\Ui\Page;
use AdminBolt\Plugin\Ui\Section;
use AdminBolt\Plugin\Ui\Text;
use AdminBolt\Plugin\Ui\UiRequest;
use AdminBolt\TawkTo\Activity;
use AdminBolt\TawkTo\Settings;
use AdminBolt\TawkTo\Widget;

/**
 * Where a customer or a reseller starts a chat.
 *
 * The chat opens on tawk.to's own page. Its widget cannot run inside the
 * panel: the panel isolates a plugin's frame, and the widget draws itself in
 * frames of its own that it then may not reach.
 */
final class LiveChatPage
{
    public const DEFAULT_INTRO = 'Ask us anything about your hosting. We answer in the chat.';

    public function __construct(private readonly Plugin $plugin)
    {
    }

    public function render(UiRequest $request): Page
    {
        $settings = Settings::for($this->plugin);
        $widget = Widget::fromSettings($this->plugin);
        $page = Page::make('Live Chat');

        if (!$widget->isConfigured()) {
            return $page->add(Alert::info('Live chat is not available yet. Please contact your hosting provider another way.'));
        }

        $account = $request->hostingAccountUsername() ?? (string) ($request->viewer['username'] ?? '');

        (new Activity($this->plugin->store()))->opened($account, (string) $request->viewerName());

        $chat = Section::make('Talk to us')
            ->icon('heroicon-o-chat-bubble-left-right')
            ->add(
                Text::make($settings->text('intro') ?: self::DEFAULT_INTRO),
                Text::markdown(sprintf(
                    '### [Start a chat](%s)',
                    (string) $widget->chatUrl($settings->enabled('identify_visitors') ? $account : null)
                )),
                Text::make('The chat opens on tawk.to. Use your browser\'s Back button to return here.'),
            );

        $page->add($chat);

        if ($settings->text('hours') !== '') {
            $page->add(
                Section::make('When we are here')
                    ->icon('heroicon-o-clock')
                    ->add(Text::make($settings->text('hours')))
            );
        }

        foreach ($settings->answers() as $answer) {
            $page->add(
                Section::make($answer['question'])
                    ->icon('heroicon-o-question-mark-circle')
                    ->collapsed()
                    ->add(Text::markdown($answer['answer']))
            );
        }

        return $page;
    }
}
