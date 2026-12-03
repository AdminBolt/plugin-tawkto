<?php

declare(strict_types=1);

namespace AdminBolt\TawkTo\Ui;

use AdminBolt\Plugin\Plugin;
use AdminBolt\Plugin\Ui\Action;
use AdminBolt\Plugin\Ui\Chart;
use AdminBolt\Plugin\Ui\Column;
use AdminBolt\Plugin\Ui\Page;
use AdminBolt\Plugin\Ui\Section;
use AdminBolt\Plugin\Ui\Stat;
use AdminBolt\Plugin\Ui\Table;
use AdminBolt\Plugin\Ui\UiRequest;
use AdminBolt\Plugin\Ui\UiResponse;
use AdminBolt\TawkTo\Activity;
use AdminBolt\TawkTo\Days;
use AdminBolt\TawkTo\Inbox;
use AdminBolt\TawkTo\Settings;
use AdminBolt\TawkTo\Widget;

/**
 * How live chat is doing, and what is left to set up.
 */
final class OverviewPage
{
    public function __construct(private readonly Plugin $plugin)
    {
    }

    public function render(UiRequest $request): Page
    {
        $activity = new Activity($this->plugin->store());
        $inbox = Inbox::for($this->plugin);
        $today = gmdate('Y-m-d');
        $missed = $inbox->missed(7);

        $page = Page::make('Live Chat')
            ->subheading('Chats and tickets from your customers, through tawk.to')
            ->stats(
                Stat::make('Chats today', $inbox->chatsByDay()[$today] ?? 0)->icon('heroicon-o-chat-bubble-left-right'),
                Stat::make('Missed chats', $missed)
                    ->description('Last 7 days')
                    ->icon('heroicon-o-bell-alert')
                    ->color($missed > 0 ? 'warning' : 'success'),
                Stat::make('Tickets today', $inbox->ticketsByDay()[$today] ?? 0)->icon('heroicon-o-ticket'),
                Stat::make('Page visits today', $activity->byDay()[$today] ?? 0)
                    ->description('Customers who opened Live Chat')
                    ->icon('heroicon-o-eye'),
            );

        $steps = $this->steps($inbox);

        if (in_array(false, array_column($steps, 'done'), true)) {
            $page->headerActions(Action::make('open-settings', 'Open settings')->icon('heroicon-o-cog-6-tooth')->primary());
            $page->add(
                Section::make('Finish setting up')
                    ->icon('heroicon-o-clipboard-document-check')
                    ->add(Table::make()
                        ->columns(
                            Column::make('done', 'Done')->boolean(),
                            Column::make('step', 'Step')->wrap(),
                            Column::make('why', 'What it gives you')->wrap(),
                        )
                        ->rows($steps))
            );
        }

        return $page
            ->add(
                Chart::line('Last 14 days')
                    ->labels(array_map(static fn (string $day): string => gmdate('j M', (int) strtotime($day)), Days::recent()))
                    ->dataset('Chats', Days::series($inbox->chatsByDay()))
                    ->dataset('Tickets', Days::series($inbox->ticketsByDay()))
                    ->dataset('Page visits', Days::series($activity->byDay()))
                    ->height(260)
            )
            ->add(
                Section::make('Latest conversations')
                    ->icon('heroicon-o-chat-bubble-left-right')
                    ->add(ConversationsPage::table(array_slice($inbox->chats(), 0, 5)))
            )
            ->add(
                Section::make('Who opened Live Chat')
                    ->icon('heroicon-o-eye')
                    ->description('The last ten visits to the customer\'s page.')
                    ->add(Table::make()
                        ->columns(
                            Column::make('account', 'Account'),
                            Column::make('name', 'Name'),
                            Column::make('at', 'Opened')->dateTime(),
                        )
                        ->rows($activity->recent())
                        ->emptyState('Nobody has opened the page yet.', 'heroicon-o-eye'))
            )
            ->headerActions(
                Action::make('clear-visits', 'Clear visits')
                    ->icon('heroicon-o-trash')
                    ->confirm('Removes the list of who opened Live Chat. The daily numbers stay.')
                    ->disabled($activity->recent() === [])
            );
    }

    public function clearVisits(UiRequest $request): UiResponse
    {
        (new Activity($this->plugin->store()))->forgetRecent();

        return UiResponse::notify('The list of visits is cleared.');
    }

    /** @return list<array{done: bool, step: string, why: string}> */
    private function steps(Inbox $inbox): array
    {
        $settings = Settings::for($this->plugin);

        return [
            [
                'done' => Widget::fromSettings($this->plugin)->isConfigured(),
                'step' => 'Add your tawk.to property ID',
                'why' => 'Customers can start a chat.',
            ],
            [
                'done' => $settings->webhookSecret() !== '',
                'step' => 'Add a webhook in tawk.to and its secret key here',
                'why' => 'Conversations and tickets are listed in the panel.',
            ],
            [
                'done' => $inbox->lastEventAt() !== null,
                'step' => 'Receive the first event from tawk.to',
                'why' => 'Start a test chat to see that the webhook works.',
            ],
        ];
    }
}
