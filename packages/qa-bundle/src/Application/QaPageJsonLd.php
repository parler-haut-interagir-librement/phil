<?php

declare(strict_types=1);

namespace Phil\QaBundle\Application;

use Closure;
use DateTimeInterface;
use Phil\QaBundle\Domain\Model\Answer;

/**
 * The structured data of the page of a question, a schema.org `QAPage`, for search engines: the question, its answer
 * count and votes, the accepted answer and the others as suggested answers. The application names the authors, since
 * the package keeps only their identifiers, and gives the address of the page when it has one.
 */
final class QaPageJsonLd
{
    /** The most suggested answers the data names; the page shows the others. */
    public const int MAX_SUGGESTED = 20;

    private function __construct()
    {
    }

    /**
     * @param Closure(string): string $authorName the name shown for a member identifier
     *
     * @return array<string, mixed>
     */
    public static function of(QuestionPage $page, Closure $authorName, ?string $url = null): array
    {
        $question = $page->question;
        $main = [
            '@type' => 'Question',
            'name' => $question->title(),
            'text' => $question->body(),
            'answerCount' => $question->answerCount(),
            'upvoteCount' => $question->upvotes(),
            'dateCreated' => $question->createdAt()->format(DateTimeInterface::ATOM),
            'author' => ['@type' => 'Person', 'name' => $authorName($question->author())],
        ];

        if ($page->accepted instanceof Answer) {
            $main['acceptedAnswer'] = self::answer($page->accepted, $authorName, $url);
        }

        $suggested = \array_slice($page->answers, 0, self::MAX_SUGGESTED);

        if ([] !== $suggested) {
            $main['suggestedAnswer'] = array_map(static fn (Answer $answer): array => self::answer($answer, $authorName, $url), $suggested);
        }

        $data = ['@context' => 'https://schema.org', '@type' => 'QAPage'];

        if (null !== $url) {
            $data['url'] = $url;
        }

        return [...$data, 'mainEntity' => $main];
    }

    /**
     * The data as the text of a `<script type="application/ld+json">`: "<", ">", "&" and quotes escaped, so that no
     * post closes the element.
     *
     * @param array<string, mixed> $data
     */
    public static function encode(array $data): string
    {
        return json_encode($data, \JSON_HEX_TAG | \JSON_HEX_AMP | \JSON_HEX_APOS | \JSON_HEX_QUOT | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE | \JSON_THROW_ON_ERROR);
    }

    /**
     * @param Closure(string): string $authorName
     *
     * @return array<string, mixed>
     */
    private static function answer(Answer $answer, Closure $authorName, ?string $url): array
    {
        $data = [
            '@type' => 'Answer',
            'text' => $answer->body(),
            'upvoteCount' => $answer->upvotes(),
            'dateCreated' => $answer->createdAt()->format(DateTimeInterface::ATOM),
            'author' => ['@type' => 'Person', 'name' => $authorName($answer->author())],
        ];

        if (null !== $url) {
            $data['url'] = $url.'#answer-'.$answer->id();
        }

        return $data;
    }
}
