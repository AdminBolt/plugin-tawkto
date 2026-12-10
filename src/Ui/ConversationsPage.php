<?php

declare(strict_types=1);

namespace AdminBolt\TawkTo\Ui;

use AdminBolt\Plugin\Plugin;
use AdminBolt\Plugin\Ui\Action;
use AdminBolt\Plugin\Ui\Alert;
use AdminBolt\Plugin\Ui\Column;
use AdminBolt\Plugin\Ui\Page;
use AdminBolt\Plugin\Ui\Table;
use AdminBolt\Plugin\Ui\Text;
use AdminBolt\Plugin\Ui\UiRequest;
use AdminBolt\Plugin\Ui\UiResponse;
use AdminBolt\TawkTo\Inbox;
use AdminBolt\TawkTo\Settings;

/**
 * Every conversation tawk.to reported, newest first.
 */
final class ConversationsPage
{
    private const SHOWN = 100;

    public function __construct(private readonly Plugin $plugin)
    {
    }

    public function render(UiRequest $request): Page
    {
        $chats = Inbox::for($this->plugin)->chats();

        return self::withWebhookNotice($this->plugin, Page::make('Conversations'))
            ->subheading('Chats your customers started')
            ->headerActions(
                Action::make('clear-conversations', 'Clear the list')
                    ->icon('heroicon-o-trash')
                    ->confirm('Removes the list from this panel. The conversations stay in tawk.to.')
                    ->disabled($chats === [])
            )
            ->add(Text::markdown('Read and answer them in the [tawk.to dashboard](https://dashboard.tawk.to).'))
            ->add(self::table(array_slice($chats, 0, self::SHOWN))->paginated(count($chats), self::SHOWN));
    }

    public function clear(UiRequest $request): UiResponse
    {
        Inbox::for($this->plugin)->clearChats();

        return UiResponse::notify('The list of conversations is cleared.');
    }

    /** @param list<array<string, mixed>> $chats */
    public static function table(array $chats): Table
    {
        return Table::make()
            ->columns(
                Column::make('status', 'Status')->badge([
                    'Open' => 'info',
                    'Answered' => 'success',
                    'Missed' => 'danger',
                    'Ended' => 'gray',
                ]),
                Column::make('name', 'Name'),
                Column::make('email', 'Email'),
                Column::make('message', 'First message')->wrap(),
                Column::make('country', 'Country'),
                Column::make('started_at', 'Started')->dateTime(),
            )
            ->rows($chats)
            ->keyedBy('id')
            ->emptyState('No conversations yet.', 'heroicon-o-chat-bubble-left-right');
    }

    /** Says why a list fed by the webhook is empty, while it is not set up. */
    public static function withWebhookNotice(Plugin $plugin, Page $page): Page
    {
        return Settings::for($plugin)->webhookSecret() !== '' ? $page : $page->add(
            Alert::info('Nothing is listed here until tawk.to is told to report to this panel. The steps and the secret key are in Chat Settings.')
                ->title('The webhook is not set up')
                ->action(Action::make('open-settings', 'Open settings')->primary())
        );
    }
}
