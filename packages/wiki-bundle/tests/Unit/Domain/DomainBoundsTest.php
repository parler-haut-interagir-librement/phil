<?php

declare(strict_types=1);

namespace Phil\WikiBundle\Tests\Unit\Domain;

use Phil\WikiBundle\Domain\Exception\InvalidWiki;
use Phil\WikiBundle\Domain\Identifier;
use Phil\WikiBundle\Domain\LinkSyntax;
use Phil\WikiBundle\Domain\Slugs;
use Phil\WikiBundle\Tests\Unit\Fixture\AssertsThrown;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\String\Slugger\AsciiSlugger;

/**
 * The bounds of the values, counted in characters and not in bytes, and read as UTF-8.
 */
#[CoversClass(Identifier::class)]
#[CoversClass(LinkSyntax::class)]
#[CoversClass(Slugs::class)]
final class DomainBoundsTest extends TestCase
{
    use AssertsThrown;

    public function testAMemberMayHoldACharacterWhoseBytesLookLikeControls(): void
    {
        self::assertSame('Āb', Identifier::member('Āb'));
        self::assertThrown(InvalidWiki::class, 'A member', static fn (): string => Identifier::member("a\u{0085}b"));
        self::assertThrown(InvalidWiki::class, 'A member', static fn (): string => Identifier::member('a@b'));
    }

    public function testASummaryIsCountedInCharacters(): void
    {
        self::assertSame(str_repeat('é', Identifier::MAX_SUMMARY_LENGTH), Identifier::summary(str_repeat('é', Identifier::MAX_SUMMARY_LENGTH)));
        self::assertThrown(InvalidWiki::class, 'A summary', static fn (): string => Identifier::summary(str_repeat('é', Identifier::MAX_SUMMARY_LENGTH + 1)));
        self::assertSame('Ā', Identifier::summary('Ā'));
        self::assertThrown(InvalidWiki::class, 'A summary', static fn (): string => Identifier::summary("a\u{0085}b"));
    }

    public function testACategoryIsCountedInCharacters(): void
    {
        self::assertSame(str_repeat('é', Identifier::MAX_CATEGORY_LENGTH), Identifier::category(str_repeat('é', Identifier::MAX_CATEGORY_LENGTH)));
        self::assertThrown(InvalidWiki::class, 'A category', static fn (): string => Identifier::category(str_repeat('é', Identifier::MAX_CATEGORY_LENGTH + 1)));
    }

    public function testTheRefusedIdentifierIsShownCutInCharacters(): void
    {
        self::assertThrown(InvalidWiki::class, '"'.str_repeat('é', 40).'" is not.', static fn (): string => Identifier::id(str_repeat('é', 50), 'page'));
    }

    public function testATitleWithNothingForASlugIsShownCutInCharacters(): void
    {
        $title = str_repeat('😀', 50);

        self::assertThrown(InvalidWiki::class, 'The title "'.str_repeat('😀', 40).'" leaves no letter or digit for its slug.', static fn (): string => Slugs::of($title));
    }

    public function testAnAsciiTitleGetsTheSlugTheSluggerGives(): void
    {
        $slugger = new AsciiSlugger();

        for ($byte = 0; $byte < 128; ++$byte) {
            foreach (['a'.\chr($byte).'B', \chr($byte).'Zz 9', 'x '.\chr($byte).\chr($byte)] as $title) {
                self::assertSame($slugger->slug($title)->lower()->toString(), Slugs::of($title), bin2hex($title));
            }
        }

        self::assertSame('l-ete-a-montreal', Slugs::of("L'Été à Montréal"));
        self::assertSame('cafe-tom-s', Slugs::of("Café — Tom's"));
        self::assertSame('page-1', Slugs::of("Page 1\n"));
    }

    public function testALongSlugIsCutAtTheLastHyphenThatFits(): void
    {
        $word = str_repeat('a', Identifier::MAX_SLUG_LENGTH - 4);

        self::assertSame($word.'-bbb', Slugs::of($word.' bbb ccc'));
        self::assertSame($word, Slugs::of($word.' bbbb ccc'));
        self::assertSame(str_repeat('a', Identifier::MAX_SLUG_LENGTH), Slugs::of(str_repeat('a', 250)));

        $slug = Slugs::of(str_repeat('abc ', 100));
        self::assertLessThanOrEqual(Identifier::MAX_SLUG_LENGTH, \strlen($slug));
        self::assertStringEndsWith('abc', $slug);
        self::assertStringStartsWith('abc-abc-abc', $slug);
    }

    public function testTheQuotesOfTheHtmlAreDecodedInALink(): void
    {
        $links = LinkSyntax::find('[[Tom&apos;s#a&quot;b|La&quot;bel&apos;]]', true);

        self::assertCount(1, $links);
        self::assertSame(["Tom's", 'a"b', 'La"bel\''], [$links[0]->title, $links[0]->anchor, $links[0]->label]);
        self::assertSame('Tom&apos;s', LinkSyntax::find('[[Tom&apos;s]]')[0]->title);
    }

    public function testTheAnchorAndTheLabelOfALinkAreCountedInCharacters(): void
    {
        self::assertCount(1, LinkSyntax::find('[[T#'.str_repeat('é', LinkSyntax::MAX_ANCHOR_LENGTH).']]'));
        self::assertSame([], LinkSyntax::find('[[T#'.str_repeat('é', LinkSyntax::MAX_ANCHOR_LENGTH + 1).']]'));
        self::assertCount(1, LinkSyntax::find('[[T|'.str_repeat('é', LinkSyntax::MAX_LABEL_LENGTH).']]'));
        self::assertSame([], LinkSyntax::find('[[T|'.str_repeat('é', LinkSyntax::MAX_LABEL_LENGTH + 1).']]'));
    }
}
