<?php

declare(strict_types=1);

namespace AdminBolt\TawkTo\Ui;

use AdminBolt\Plugin\Plugin;
use AdminBolt\Plugin\Ui\Action;
use AdminBolt\Plugin\Ui\Alert;
use AdminBolt\Plugin\Ui\Column;
use AdminBolt\Plugin\Ui\Page;
use AdminBolt\Plugin\Ui\Section;
use AdminBolt\Plugin\Ui\Stat;
use AdminBolt\Plugin\Ui\Table;
use AdminBolt\Plugin\Ui\Text;
use AdminBolt\Plugin\Ui\UiRequest;
use AdminBolt\Plugin\Ui\UiResponse;
use AdminBolt\TawkTo\Activity;
use AdminBolt\TawkTo\Widget;

/**
 * The operator's view of a chat widget that mostly lives somewhere else.
 *
 * The conversations are in tawk.to and belong there. What an operator cannot
 * answer from the tawk.to dashboard is whether this panel is wired to it
 * correctly and whether customers are finding the page, so that is what this
 * page is for.
 *
 * It does not edit the credentials. Those are the plugin's settings, the
 * panel already renders a form for them and stores them encrypted, and a
 * second place to type a property ID is one place too many.
 */
final class AdminPage
{
    public function __construct(private readonly Plugin $plugin)
    {
    }

    public function render(UiRequest $request): Page
    {
        $widget = Widget::fromSettings($this->plugin);
        $activity = new Activity($this->plugin->store());

        $page = Page::make('Tawk.to Live Chat')
            ->subheading('How customers reach you, and whether this panel is connected')
            ->headerActions(
                Action::make('check-widget', 'Check the widget')
                    ->icon('heroicon-o-signal')
                    ->primary()
                    ->disabled(!$widget->isConfigured(), 'There is no property ID to check yet.'),
                Action::make('forget-activity', 'Clear the list')
                    ->icon('heroicon-o-trash')
                    ->confirm('The counts are kept. Only the rows below go.'),
            )
            ->stats(
                Stat::make('Opened today', $activity->openedToday())
                    ->icon('heroicon-o-chat-bubble-left-right')
                    ->color($activity->openedToday() > 0 ? 'success' : 'gray'),
                Stat::make('Opened in total', $activity->total())
                    ->description('Since the plugin was installed'),
                Stat::make('Customer identity', $this->identityLabel($widget))
                    ->description($this->identityDescription($widget))
                    ->color($widget->isSecure() ? 'success' : ($widget->identifiesVisitors() ? 'info' : 'gray')),
            );

        foreach ($widget->problems() as $problem) {
            $page->add(
                Alert::warning($problem . ' Nothing is shown to customers until it is fixed, in this plugin\'s settings.')
                    ->title('Live chat is not running')
            );
        }

        return $page
            ->add($this->connection($widget, $activity))
            ->add($this->reach($widget))
            ->add($this->recentlyOpened($activity));
    }

    /**
     * What this panel is connected to, and what tawk.to said about it.
     */
    private function connection(Widget $widget, Activity $activity): Section
    {
        $section = Section::make('The connection')
            ->icon('heroicon-o-link')
            ->description('Set in this plugin\'s settings. The API key is write-only: it can be replaced here but never read back.');

        $lines = [];

        if ($widget->isConfigured()) {
            $lines[] = sprintf(
                'Property `%s`, widget `%s`. The customer panel loads it from `%s`.',
                $widget->propertyId(),
                $widget->widgetId(),
                (string) $widget->embedUrl()
            );
        } else {
            $lines[] = 'No usable property is configured, so the Live Chat page tells customers that chat is not set up.';
        }

        $lines[] = $widget->isSecure()
            ? 'Secure mode is on: each customer\'s email address is signed with your API key before the widget sees it, so tawk.to can tell a real customer from someone claiming to be one. Secure Mode has to be switched on in tawk.to as well for the signature to be checked.'
            : 'Secure mode is off. Agents still see a name and an email address, but tawk.to takes the browser\'s word for them. Add the API key in settings to have the panel sign them.';

        $section->add(Text::markdown(implode("\n\n", $lines)));

        $check = $activity->lastCheck();

        if ($check !== null) {
            $alert = $check['reachable']
                ? Alert::success($check['message'])
                : Alert::warning($check['message']);

            $section->add($alert->title('Checked ' . $this->when($check['at'])));
        }

        return $section;
    }

    /**
     * The two ways a customer gets to a conversation.
     */
    private function reach(Widget $widget): Section
    {
        $lines = [
            'Customers open **Live Chat** under Support in their own panel. The widget loads there with their name and email already filled in, so nobody has to introduce themselves before they can ask a question.',
        ];

        $lines[] = $this->plugin->setting('sidebar_link', true)
            ? 'A line under their navigation links to that page from everywhere else in the panel.'
            : 'The link under their navigation is switched off in settings, so the page is only reachable from the Support menu.';

        if ($widget->directChatUrl() !== null) {
            $lines[] = sprintf(
                'The same conversation is also on tawk.to\'s own page at [%s](%s), which needs no panel login. Worth having in your signature or on a status page, for a customer who cannot sign in.',
                (string) $widget->directChatUrl(),
                (string) $widget->directChatUrl()
            );
        }

        return Section::make('Where customers find it')
            ->icon('heroicon-o-map')
            ->add(Text::markdown(implode("\n\n", $lines)));
    }

    private function recentlyOpened(Activity $activity): Section
    {
        return Section::make('Recently opened')
            ->description('The last ten customers to open the chat page, newest first. Kept in this plugin\'s own store; what was said is in tawk.to.')
            ->add(
                Table::make()
                    ->columns(
                        Column::make('account', 'Account'),
                        Column::make('name', 'Customer'),
                        Column::make('identified', 'Introduced')->boolean(),
                        Column::make('at', 'Opened')->dateTime(),
                    )
                    ->rows($activity->recent())
                    ->keyedBy('id')
                    ->emptyState('Nobody has opened the chat page yet.', 'heroicon-o-chat-bubble-left-right')
            );
    }

    /**
     * Ask tawk.to whether this property really is one of theirs.
     *
     * The one thing an operator cannot check by reading the settings back:
     * whether the two identifiers that were pasted in name a property that
     * exists. It costs one request to tawk.to and answers that.
     */
    public function check(UiRequest $request): UiResponse
    {
        $widget = Widget::fromSettings($this->plugin);
        $activity = new Activity($this->plugin->store());
        $url = $widget->embedUrl();

        if ($url === null) {
            return UiResponse::error('There is no usable property ID to check. Add one in this plugin\'s settings.');
        }

        try {
            // Short, because an operator is watching this happen: a widget
            // that takes ten seconds to answer has already answered.
            $response = $this->plugin->http(timeout: 8)->send('GET', $url);
        } catch (\Throwable $e) {
            $message = 'This server could not reach tawk.to: ' . $this->short($e->getMessage());
            $activity->recordCheck(false, $message);

            return UiResponse::error($message);
        }

        [$reachable, $message] = $this->judge($response->status, $response->body);

        $activity->recordCheck($reachable, $message);

        return $reachable ? UiResponse::notify($message) : UiResponse::warning($message);
    }

    /**
     * What the answer means, in the operator's terms rather than a status code.
     *
     * @return array{0: bool, 1: string}
     */
    private function judge(int $status, string $body): array
    {
        if ($status === 404) {
            return [false, 'tawk.to does not have a widget with those two IDs. Check the property and widget IDs against the widget code in your tawk.to dashboard.'];
        }

        if ($status < 200 || $status >= 300) {
            return [false, sprintf('tawk.to answered %d rather than serving the widget. That is usually temporary; try again shortly.', $status)];
        }

        if (stripos($body, 'tawk') === false) {
            return [false, 'tawk.to answered, but what it sent back is not a chat widget. Check the property and widget IDs.'];
        }

        return [true, 'tawk.to served the widget for this property, so the customer panel can load it too.'];
    }

    public function forget(UiRequest $request): UiResponse
    {
        (new Activity($this->plugin->store()))->forget();

        return UiResponse::notify('Cleared the list. The counts are kept.');
    }

    private function identityLabel(Widget $widget): string
    {
        return match (true) {
            !$widget->identifiesVisitors() => 'Anonymous',
            $widget->isSecure() => 'Verified',
            default => 'Named',
        };
    }

    private function identityDescription(Widget $widget): string
    {
        return match (true) {
            !$widget->identifiesVisitors() => 'Customers introduce themselves',
            $widget->isSecure() => 'Signed with your API key',
            default => 'Sent, but not signed',
        };
    }

    /** A timestamp an operator can read without doing arithmetic. */
    private function when(string $iso): string
    {
        $at = strtotime($iso);

        if ($at === false) {
            return 'recently';
        }

        $seconds = max(0, time() - $at);

        return match (true) {
            $seconds < 90 => 'just now',
            $seconds < 3600 => sprintf('%d minutes ago', intdiv($seconds, 60)),
            $seconds < 86400 => sprintf('%d hours ago', intdiv($seconds, 3600)),
            default => 'on ' . gmdate('j F Y', $at),
        };
    }

    private function short(string $message): string
    {
        $message = trim($message);

        return strlen($message) > 160 ? substr($message, 0, 157) . '...' : $message;
    }
}
