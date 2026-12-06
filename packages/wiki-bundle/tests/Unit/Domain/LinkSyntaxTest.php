<?php

declare(strict_types=1);

namespace Phil\WikiBundle\Tests\Unit\Domain;

use Phil\WikiBundle\Domain\Exception\InvalidWiki;
use Phil\WikiBundle\Domain\LinkSyntax;
use Phil\WikiBundle\Domain\Slugs;
use Phil\WikiBundle\Domain\ValueObject\WikiLink;
use Phil\WikiBundle\Tests\Unit\Fixture\AssertsThrown;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(LinkSyntax::class)]
#[CoversClass(WikiLink::class)]
#[CoversClass(Slugs::class)]
final class LinkSyntaxTest extends TestCase
{
    use AssertsThrown;

    public function testEveryFormOfLink(): void
    {
        $text = 'See [[Économie]], [[Algebra|the algebra]], [[Proofs#Induction]] and [[ Proofs # Lemma | a lemma ]].';
        $links = LinkSyntax::find($text);

        self::assertEquals([
            new WikiLink('Économie', 'economie', null, null, 4, 13),
            new WikiLink('Algebra', 'algebra', null, 'the algebra', 19, 23),
            new WikiLink('Proofs', 'proofs', 'Induction', null, 44, 20),
            new WikiLink('Proofs', 'proofs', 'Lemma', 'a lemma', 69, 30),
        ], $links);
        self::assertSame('[[Algebra|the algebra]]', substr($text, $links[1]->offset, $links[1]->length));
        self::assertSame('Économie', $links[0]->text());
        self::assertSame('the algebra', $links[1]->text());
    }

    public function testNoLinkWithoutBrackets(): void
    {
        self::assertSame([], LinkSyntax::find('Plain [text] and [[unclosed'));
    }

    public function testWhatStaysPlainText(): void
    {
        self::assertSame([], LinkSyntax::find("[[#Anchor]] [[]] [[ ]] [[a\nb]] [[???]] [[a{b]] x"));
        self::assertSame([], LinkSyntax::find('[['.str_repeat('a', 192).']]'));
        self::assertSame([], LinkSyntax::find('[[Title#'.str_repeat('a', 192).']]'));
        self::assertSame([], LinkSyntax::find('[[Title|'.str_repeat('a', 501).']]'));
    }

    public function testTheBoundsOfTheAnchorAndTheLabel(): void
    {
        $links = LinkSyntax::find('[[Title#'.str_repeat('a', 191).'|'.str_repeat('b', 500).']]');

        self::assertCount(1, $links);
        self::assertSame(str_repeat('a', 191), $links[0]->anchor);
        self::assertSame(str_repeat('b', 500), $links[0]->label);
    }

    public function testAnEmptyLabelOrAnchorIsNone(): void
    {
        $links = LinkSyntax::find('[[Title#|]]');

        self::assertCount(1, $links);
        self::assertNull($links[0]->anchor);
        self::assertNull($links[0]->label);
    }

    public function testCharacterReferencesAreDecodedInHtml(): void
    {
        $links = LinkSyntax::find('<p>[[R&amp;D|R &amp; D]]</p>', true);

        self::assertSame('R&D', $links[0]->title);
        self::assertSame('r-d', $links[0]->slug);
        self::assertSame('R & D', $links[0]->label);
        self::assertSame(3, $links[0]->offset);
        self::assertSame('R&amp;D', LinkSyntax::find('[[R&amp;D]]')[0]->title);
        self::assertSame([], LinkSyntax::find('[[a&lt;b]]', true));
    }

    public function testTheMostLinks(): void
    {
        self::assertCount(500, LinkSyntax::find(str_repeat('[[Page]] ', 600)));
        self::assertCount(500, LinkSyntax::find('[[#x]] '.str_repeat('[[Page]] ', 500)));
    }

    public function testTheLongestText(): void
    {
        self::assertSame([], LinkSyntax::find(str_repeat('a', 1_048_576)));
        self::assertThrown(InvalidWiki::class, 'at most 1048576 bytes of UTF-8', static fn (): array => LinkSyntax::find(str_repeat('a', 1_048_577)));
        self::assertThrown(InvalidWiki::class, 'at most 1048576 bytes of UTF-8', static fn (): array => LinkSyntax::find("[[\xff]]"));
    }

    public function testASlug(): void
    {
        self::assertSame('economie-du-savoir', Slugs::of('Économie du SAVOIR!'));
        self::assertSame(str_repeat('a', 191), Slugs::of(str_repeat('a', 191)));
        self::assertSame(str_repeat('a', 100), Slugs::of(str_repeat('a', 100).' '.str_repeat('b', 100)));
        self::assertSame(str_repeat('a', 191), Slugs::of(str_repeat('a', 300)));
        self::assertSame(str_repeat('a', 95).'-'.str_repeat('b', 95), Slugs::of(str_repeat('a', 95).' '.str_repeat('b', 95)));
        self::assertThrown(InvalidWiki::class, 'The title "???" leaves no letter or digit', static fn (): string => Slugs::of('???'));
    }
}
