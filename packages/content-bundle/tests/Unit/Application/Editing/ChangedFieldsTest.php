<?php

declare(strict_types=1);

namespace Phil\ContentBundle\Tests\Unit\Application\Editing;

use Phil\ContentBundle\Application\Editing\ChangedFields;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(ChangedFields::class)]
final class ChangedFieldsTest extends TestCase
{
    /**
     * @param array<string, mixed> $submitted
     * @param array<string, mixed> $draft
     * @param array<string, mixed> $changed
     */
    #[DataProvider('forms')]
    public function testOnlyTheFieldsThatSaySomethingElseAreKept(array $submitted, array $draft, array $changed): void
    {
        self::assertSame($changed, ChangedFields::of($submitted, $draft));
    }

    /**
     * @return iterable<string, array{array<string, mixed>, array<string, mixed>, array<string, mixed>}>
     */
    public static function forms(): iterable
    {
        yield 'nothing changed' => [
            ['slug' => 'ouverture', 'excerptTitle' => null, 'seoNoIndex' => false],
            ['slug' => 'ouverture', 'excerptTitle' => null, 'seoNoIndex' => false, 'seoTitle' => 'Titre'],
            [],
        ];
        yield 'a field changed, a field emptied, a flag unticked' => [
            ['slug' => 'ouverture', 'excerptTitle' => 'Nouveau', 'seoTitle' => null, 'seoNoIndex' => false],
            ['slug' => 'ouverture', 'excerptTitle' => 'Ancien', 'seoTitle' => 'Titre', 'seoNoIndex' => true],
            ['excerptTitle' => 'Nouveau', 'seoTitle' => null, 'seoNoIndex' => false],
        ];
        yield 'a null the draft does not have' => [['seoTitle' => null], [], ['seoTitle' => null]];
        yield 'the line ends of a browser' => [['bodySource' => "Un\r\ndeux\rtrois"], ['bodySource' => "Un\ndeux\ntrois"], []];
        yield 'the first line break, which HTML drops' => [['bodySource' => "Un\r\n"], ['bodySource' => "\nUn\n"], []];
        yield 'a second line break before the text' => [['bodySource' => 'Un'], ['bodySource' => "\n\nUn"], ['bodySource' => 'Un']];
        yield 'the source changed, with its format' => [
            ['bodyFormat' => 'html', 'bodySource' => '<p>Deux</p>', 'slug' => 'a'],
            ['bodyFormat' => 'html', 'bodySource' => '<p>Un</p>', 'slug' => 'a'],
            ['bodySource' => '<p>Deux</p>', 'bodyFormat' => 'html'],
        ];
        yield 'another field changed, beside a body' => [
            ['bodyFormat' => 'html', 'bodySource' => '<p>Un</p>', 'slug' => 'b'],
            ['bodyFormat' => 'html', 'bodySource' => '<p>Un</p>', 'slug' => 'a'],
            ['slug' => 'b'],
        ];
        yield 'the format changed, with its source' => [
            ['bodyFormat' => 'markdown', 'bodySource' => "Un\r\ndeux"],
            ['bodyFormat' => 'text', 'bodySource' => "Un\ndeux"],
            ['bodyFormat' => 'markdown', 'bodySource' => "Un\r\ndeux"],
        ];
    }
}
