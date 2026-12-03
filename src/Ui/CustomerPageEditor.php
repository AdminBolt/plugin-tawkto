<?php

declare(strict_types=1);

namespace AdminBolt\TawkTo\Ui;

use AdminBolt\Plugin\Plugin;
use AdminBolt\Plugin\Ui\Field;
use AdminBolt\Plugin\Ui\Form;
use AdminBolt\Plugin\Ui\Page;
use AdminBolt\Plugin\Ui\Section;
use AdminBolt\Plugin\Ui\UiRequest;
use AdminBolt\Plugin\Ui\UiResponse;
use AdminBolt\TawkTo\Settings;

/**
 * What customers read on their Live Chat page, besides the chat itself.
 */
final class CustomerPageEditor
{
    private const MAX_ANSWERS = 20;

    public function __construct(private readonly Plugin $plugin)
    {
    }

    public function render(UiRequest $request): Page
    {
        $settings = Settings::for($this->plugin);

        return Page::make('Customer Page')
            ->subheading('What customers and resellers see under Live Chat')
            ->add(
                Section::make('Texts')
                    ->icon('heroicon-o-pencil-square')
                    ->add(
                        Form::make('save-customer-page')
                            ->fields(
                                Field::textarea('intro', 'Introduction')
                                    ->rows(3)
                                    ->value($settings->text('intro'))
                                    ->placeholder(LiveChatPage::DEFAULT_INTRO),
                                Field::text('hours', 'When you answer')
                                    ->value($settings->text('hours'))
                                    ->placeholder('Monday to Friday, 9:00 to 18:00')
                                    ->help('Leave it empty to show no hours.'),
                                Field::repeater(
                                    'answers',
                                    'Common questions',
                                    Field::text('question', 'Question'),
                                    Field::textarea('answer', 'Answer'),
                                )
                                    ->value($settings->answers())
                                    ->help('Shown under the chat, so a customer may not need to ask. Answers can have Markdown links.'),
                            )
                            ->submitLabel('Save')
                    )
            );
    }

    public function save(UiRequest $request): UiResponse
    {
        $answers = [];

        foreach ((array) $request->input('answers', []) as $row) {
            $question = self::text($row['question'] ?? null, 200);
            $answer = self::text($row['answer'] ?? null, 4000);

            if ($question === '' && $answer === '') {
                continue;
            }

            if ($question === '' || $answer === '') {
                return UiResponse::invalid(['answers' => ['Every question needs an answer, and every answer a question.']]);
            }

            $answers[] = ['question' => $question, 'answer' => $answer];
        }

        if (count($answers) > self::MAX_ANSWERS) {
            return UiResponse::invalid(['answers' => [sprintf('At most %d questions fit on the page.', self::MAX_ANSWERS)]]);
        }

        Settings::for($this->plugin)->save([
            'intro' => self::text($request->input('intro'), 1000),
            'hours' => self::text($request->input('hours'), 200),
            'answers' => $answers,
        ]);

        return UiResponse::notify('The customer page is saved.');
    }

    private static function text(mixed $value, int $length): string
    {
        return is_string($value) ? mb_substr(trim($value), 0, $length) : '';
    }
}
