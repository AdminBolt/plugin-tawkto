<?php

declare(strict_types=1);

namespace AdminBolt\TawkTo\Ui;

use AdminBolt\Plugin\Plugin;
use AdminBolt\Plugin\Ui\Action;
use AdminBolt\Plugin\Ui\Column;
use AdminBolt\Plugin\Ui\Page;
use AdminBolt\Plugin\Ui\Table;
use AdminBolt\Plugin\Ui\Text;
use AdminBolt\Plugin\Ui\UiRequest;
use AdminBolt\Plugin\Ui\UiResponse;
use AdminBolt\TawkTo\Inbox;

/**
 * Every ticket tawk.to reported, newest first.
 */
final class TicketsPage
{
    private const SHOWN = 100;

    public function __construct(private readonly Plugin $plugin)
    {
    }

    public function render(UiRequest $request): Page
    {
        $tickets = Inbox::for($this->plugin)->tickets();

        return ConversationsPage::withWebhookNotice($this->plugin, Page::make('Tickets'))
            ->subheading('Messages customers left for you to answer later')
            ->headerActions(
                Action::make('clear-tickets', 'Clear the list')
                    ->icon('heroicon-o-trash')
                    ->confirm('Removes the list from this panel. The tickets stay in tawk.to.')
                    ->disabled($tickets === [])
            )
            ->add(Text::markdown('Answer them in the [tawk.to dashboard](https://dashboard.tawk.to).'))
            ->add(
                Table::make()
                    ->columns(
                        Column::make('number', 'Ticket'),
                        Column::make('subject', 'Subject')->wrap(),
                        Column::make('name', 'From'),
                        Column::make('email', 'Email'),
                        Column::make('created_at', 'Created')->dateTime(),
                    )
                    ->rows(array_slice($tickets, 0, self::SHOWN))
                    ->keyedBy('id')
                    ->emptyState('No tickets yet.', 'heroicon-o-ticket')
                    ->paginated(count($tickets), self::SHOWN)
            );
    }

    public function clear(UiRequest $request): UiResponse
    {
        Inbox::for($this->plugin)->clearTickets();

        return UiResponse::notify('The list of tickets is cleared.');
    }
}
