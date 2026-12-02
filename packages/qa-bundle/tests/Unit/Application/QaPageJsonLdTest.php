<?php

declare(strict_types=1);

namespace Phil\QaBundle\Tests\Unit\Application;

use Phil\QaBundle\Application\QaPageJsonLd;
use Phil\QaBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(QaPageJsonLd::class)]
final class QaPageJsonLdTest extends TestCase
{
    public function testTheStructuredDataOfAPage(): void
    {
        $world = new World();
        $question = $world->questions->ask('ana', 'course-1', 'How do I read a stack trace?', 'The body.');
        $accepted = $world->answers->answer($question->id(), 'bob', 'From the bottom.');
        $world->clock->modify('+1 hour');
        $other = $world->answers->answer($question->id(), 'cy', 'From the top.');
        $world->votes->vote($question->id(), 'dee');
        $world->votes->vote($accepted->id(), 'dee');
        $world->answers->accept($accepted->id(), 'ana');

        $names = static fn (string $member): string => ucfirst($member);

        $data = QaPageJsonLd::of($world->pages->page($question->id()), $names, 'https://example.org/q/1');

        self::assertSame([
            '@context' => 'https://schema.org',
            '@type' => 'QAPage',
            'url' => 'https://example.org/q/1',
            'mainEntity' => [
                '@type' => 'Question',
                'name' => 'How do I read a stack trace?',
                'text' => 'The body.',
                'answerCount' => 2,
                'upvoteCount' => 1,
                'dateCreated' => '2026-12-02T10:00:00+00:00',
                'author' => ['@type' => 'Person', 'name' => 'Ana'],
                'acceptedAnswer' => [
                    '@type' => 'Answer',
                    'text' => 'From the bottom.',
                    'upvoteCount' => 1,
                    'dateCreated' => '2026-12-02T10:00:00+00:00',
                    'author' => ['@type' => 'Person', 'name' => 'Bob'],
                    'url' => 'https://example.org/q/1#answer-'.$accepted->id(),
                ],
                'suggestedAnswer' => [[
                    '@type' => 'Answer',
                    'text' => 'From the top.',
                    'upvoteCount' => 0,
                    'dateCreated' => '2026-12-02T11:00:00+00:00',
                    'author' => ['@type' => 'Person', 'name' => 'Cy'],
                    'url' => 'https://example.org/q/1#answer-'.$other->id(),
                ]],
            ],
        ], $data);
    }

    public function testWithoutAddressNorAnswers(): void
    {
        $world = new World();
        $question = $world->questions->ask('ana', 'course-1', 'How do I read a stack trace?', 'The body.');

        $data = QaPageJsonLd::of($world->pages->page($question->id()), static fn (string $member): string => $member);

        self::assertSame(['@context', '@type', 'mainEntity'], array_keys($data));
        self::assertIsArray($data['mainEntity']);
        self::assertArrayNotHasKey('acceptedAnswer', $data['mainEntity']);
        self::assertArrayNotHasKey('suggestedAnswer', $data['mainEntity']);
    }

    public function testAtMostSoManySuggestedAnswers(): void
    {
        $world = new World(oneAnswerPerMember: false);
        $question = $world->questions->ask('ana', 'course-1', 'How do I read a stack trace?', 'The body.');

        for ($i = 0; $i <= QaPageJsonLd::MAX_SUGGESTED; ++$i) {
            $world->answers->answer($question->id(), 'bob', 'Answer '.$i);
        }

        $data = QaPageJsonLd::of($world->pages->page($question->id()), static fn (string $member): string => $member);

        self::assertIsArray($data['mainEntity']);
        self::assertIsArray($data['mainEntity']['suggestedAnswer']);
        self::assertCount(QaPageJsonLd::MAX_SUGGESTED, $data['mainEntity']['suggestedAnswer']);
        self::assertSame(21, $data['mainEntity']['answerCount']);
    }

    public function testTheEncodingClosesNoElement(): void
    {
        $json = QaPageJsonLd::encode(['text' => '</script><b>\'a\' & "b" é/']);

        self::assertSame('{"text":"\u003C/script\u003E\u003Cb\u003E\u0027a\u0027 \u0026 \u0022b\u0022 é/"}', $json);
    }
}
