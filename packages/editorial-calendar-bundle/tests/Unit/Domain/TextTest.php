<?php

declare(strict_types=1);

namespace Phil\EditorialCalendarBundle\Tests\Unit\Domain;

use DateTimeImmutable;
use LogicException;
use Phil\EditorialCalendar\AuthorId;
use Phil\EditorialCalendar\Exception\InvalidItem;
use Phil\EditorialCalendar\PlannedItem;
use Phil\EditorialCalendarBundle\Domain\Enum\Refusal;
use Phil\EditorialCalendarBundle\Domain\Exception\InputRefused;
use Phil\EditorialCalendarBundle\Domain\Model\EditorialItem;
use Phil\EditorialCalendarBundle\Domain\Model\FeedToken;
use Phil\EditorialCalendarBundle\Domain\Text;
use Phil\EditorialCalendarBundle\Tests\Unit\Fixture\AssertsRefusal;
use Phil\EditorialCalendarBundle\Tests\Unit\Fixture\World;
use Phil\Resource\InvalidResource;
use Phil\Resource\ResourceReference;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(EditorialItem::class)]
#[CoversClass(FeedToken::class)]
#[CoversClass(InputRefused::class)]
#[CoversClass(Refusal::class)]
#[CoversClass(Text::class)]
final class TextTest extends TestCase
{
    use AssertsRefusal;

    private const string ID = '0197a000-0000-7000-8000-00000000000a';

    public function testATitleIsOneLine(): void
    {
        self::assertSame('Un titre', Text::title("  Un\r\n\ttitre\u{2028} "));
        self::assertSame('a b c', Text::title("a\u{202E}\u{202A}b\u{2066}\u{2069}\u{7F}c"));
        self::assertSame("\u{200F}é", Text::title("\u{200F}é"), 'a mark of a language written from right to left');
        self::assertSame(str_repeat('é', 500), Text::title(' '.str_repeat('é', 500)));

        foreach (['', '   ', "\u{202E}\n", str_repeat('é', 501), "a\xFF"] as $wrong) {
            self::assertRefused(Refusal::Line, static fn (): mixed => Text::title($wrong), ['%max%' => 500]);
        }
    }

    public function testALanguage(): void
    {
        foreach (['fr', 'fr-CA', ' zh-Hant-TW ', 'gsw'] as $tag) {
            self::assertSame(trim($tag), Text::language($tag));
        }

        foreach (['', 'f', 'fr_CA', 'FR', 'fr-', 'fr-CA-1', 'français', "fr\n-", 'xfrench-CA'] as $wrong) {
            self::assertRefused(Refusal::Language, static fn (): mixed => Text::language($wrong));
        }
    }

    public function testAnAuthorIsNeverAnEmailAddress(): void
    {
        self::assertSame('user-42', Text::author(' user-42 ')->value);
        $refused = self::assertRefused(Refusal::Author, static fn (): mixed => Text::author('ada@site.example'));
        self::assertInstanceOf(InvalidItem::class, $refused->getPrevious());
        self::assertSame('Refused: author.', $refused->getMessage());
        self::assertSame(0, $refused->getCode());
    }

    public function testASection(): void
    {
        self::assertSame([null, null, 'news', str_repeat('a', 128)], [Text::section(null), Text::section('  '), Text::section(' news '), Text::section(str_repeat('a', 128))]);

        foreach (['À la une', 'a b', str_repeat('a', 129), 'a/b'] as $wrong) {
            self::assertRefused(Refusal::Section, static fn (): mixed => Text::section($wrong));
        }
    }

    public function testAContent(): void
    {
        self::assertNull(Text::content(null));
        self::assertNull(Text::content(' '));
        self::assertSame(['article:42', 'article:É'], [Text::content(' article:42 ')?->toString(), Text::content('article:É')?->toString()]);
        self::assertInstanceOf(InvalidResource::class, self::assertRefused(Refusal::Content, static fn (): mixed => Text::content('article'))->getPrevious());
        self::assertRefused(Refusal::Content, static fn (): mixed => Text::content("article:4\x072"));
        self::assertRefused(Refusal::Content, static fn (): mixed => Text::content("article:4\n2"));
    }

    public function testAnInstantIsKeptInUtcToTheSecond(): void
    {
        self::assertSame('2026-05-06 12:00:01.000000 UTC', Text::utc(new DateTimeImmutable('2026-05-06 08:00:01.75 America/Toronto'))->format('Y-m-d H:i:s.u T'));
    }

    public function testAnIdentifier(): void
    {
        self::assertSame(self::ID, Text::uuid(strtoupper(self::ID)));
        self::assertRefused(Refusal::Identifier, static fn (): mixed => Text::uuid('42'));
    }

    public function testADigestTakesThePlaceOfASha256(): void
    {
        $digest = new World()->entityManager->getClassMetadata(FeedToken::class)->getFieldMapping('digest');
        self::assertSame([64, ['fixed' => true]], [$digest->length, $digest->options]);
    }

    public function testTheKeyOfEachRefusal(): void
    {
        self::assertSame('refusal.batch_full', Refusal::BatchFull->translationKey());
    }

    public function testAnItemIsReplacedOnlyByItself(): void
    {
        $item = static fn (string $id): PlannedItem => PlannedItem::plan($id, ResourceReference::of('article', '1'), 'One', 'en', new AuthorId('ada'));
        $entity = new EditorialItem($item(strtoupper(self::ID)));
        self::assertSame(self::ID, $entity->id);
        $entity->replace($item(self::ID));
        self::assertSame(2, $entity->revision());
        $entity->joinBatch(self::ID, 1);
        self::assertSame([3, 0], [$entity->revision(), $entity->attempts()]);
        $entity->leaveBatch();
        self::assertSame([4, 0], [$entity->revision(), $entity->attempts()]);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessageIsOrContains('An item is replaced only by itself.');
        $entity->replace($item('0197a000-0000-7000-8000-00000000000b'));
    }

    #[DataProvider('people')]
    public function testTheAccountOfAnAddress(string $person, bool $accepted): void
    {
        if (!$accepted) {
            self::assertRefused(Refusal::Identifier, static fn (): mixed => new FeedToken($person, 'digest', World::at('2026-05-06')));

            return;
        }

        $token = new FeedToken($person, 'digest', World::at('2026-05-06 12:00:00.5'));
        self::assertSame([$person, hash('sha256', $person), 'digest', '000', 36], [$token->person, $token->personHash, $token->digest, $token->issuedAt->format('v'), \strlen($token->id)]);
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function people(): iterable
    {
        yield 'none' => ['', false];
        yield 'an address' => ['ada@site.example', true];
        yield '255 bytes' => [str_repeat('a', 255), true];
        yield '256 bytes' => [str_repeat('é', 128), false];
    }
}
