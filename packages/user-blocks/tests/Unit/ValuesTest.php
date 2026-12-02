<?php

declare(strict_types=1);

namespace Phil\UserBlocks\Tests\Unit;

use DateTimeImmutable;
use Phil\Url\Url;
use Phil\UserBlocks\Content;
use Phil\UserBlocks\Exception\InvalidUserBlock;
use Phil\UserBlocks\Exception\RestrictionLimitReached;
use Phil\UserBlocks\Exception\SelfRestrictionRefused;
use Phil\UserBlocks\HiddenBecause;
use Phil\UserBlocks\Interaction;
use Phil\UserBlocks\Restriction;
use Phil\UserBlocks\RestrictionLevel;
use Phil\UserBlocks\Target;
use Phil\UserBlocks\TargetKind;
use Phil\UserBlocks\Verdict;
use Phil\UserBlocks\Visibility;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[CoversClass(Target::class)]
#[CoversClass(Restriction::class)]
#[CoversClass(RestrictionLevel::class)]
#[CoversClass(Content::class)]
#[CoversClass(Verdict::class)]
#[CoversClass(InvalidUserBlock::class)]
#[CoversClass(SelfRestrictionRefused::class)]
#[CoversClass(RestrictionLimitReached::class)]
final class ValuesTest extends TestCase
{
    public function testATargetIsCheckedAndKeyed(): void
    {
        $member = Target::member('bob');
        $group = Target::group('forum/general');
        $domain = Target::domain('News.Example.com.');

        self::assertSame(TargetKind::Member, $member->kind);
        self::assertSame('bob', $member->value);
        self::assertSame('member:bob', $member->key());
        self::assertSame(TargetKind::Group, $group->kind);
        self::assertSame('group:forum/general', $group->key());
        self::assertSame(TargetKind::Domain, $domain->kind);
        self::assertSame('news.example.com', $domain->value);
        self::assertSame('domain:news.example.com', $domain->key());
    }

    public function testATargetIsBuiltFromItsKind(): void
    {
        self::assertTrue(Target::of(TargetKind::Member, 'bob')->equals(Target::member('bob')));
        self::assertTrue(Target::of(TargetKind::Group, 'g')->equals(Target::group('g')));
        self::assertTrue(Target::of(TargetKind::Domain, 'EXAMPLE.com')->equals(Target::domain('example.com')));
        self::assertFalse(Target::member('g')->equals(Target::group('g')));
        self::assertFalse(Target::member('bob')->equals(Target::member('cyd')));
    }

    public function testTheDomainOfAnAddressIsItsAsciiHost(): void
    {
        self::assertSame('xn--bcher-kva.example', Target::domainOf(Url::fromString('https://Bücher.example/shop?q=1'))->value);
    }

    public function testATargetOfAKindIsCheckedAsThatKind(): void
    {
        $this->expectException(InvalidUserBlock::class);

        Target::of(TargetKind::Domain, 'not a host');
    }

    #[TestWith(['2026-12-02 09:59:59', true])]
    #[TestWith(['2026-12-02 10:00:00', false])]
    #[TestWith(['2026-12-02 10:00:01', false])]
    public function testARestrictionHoldsUntilItEnds(string $moment, bool $active): void
    {
        $restriction = new Restriction('ada', Target::member('bob'), RestrictionLevel::Mute, new DateTimeImmutable('2026-12-01'), new DateTimeImmutable('2026-12-02 10:00:00'));

        self::assertSame($active, $restriction->isActiveAt(new DateTimeImmutable($moment)));
    }

    public function testARestrictionWithoutEndHoldsForGood(): void
    {
        self::assertTrue(new Restriction('ada', Target::member('bob'), RestrictionLevel::Mute, new DateTimeImmutable('2026-12-01'))->isActiveAt(new DateTimeImmutable('2999-01-01')));
    }

    public function testOnlyIgnoringAndBlockingHide(): void
    {
        self::assertFalse(RestrictionLevel::Mute->hides());
        self::assertTrue(RestrictionLevel::Ignore->hides());
        self::assertTrue(RestrictionLevel::Block->hides());
    }

    /**
     * @return iterable<string, array{RestrictionLevel, Interaction, bool, bool}>
     */
    public static function refusals(): iterable
    {
        foreach (Interaction::cases() as $interaction) {
            yield 'mute, '.$interaction->value.' from the target' => [RestrictionLevel::Mute, $interaction, true, false];
            yield 'mute, '.$interaction->value.' toward the target' => [RestrictionLevel::Mute, $interaction, false, false];
            yield 'block, '.$interaction->value.' from the target' => [RestrictionLevel::Block, $interaction, true, true];
            yield 'block, '.$interaction->value.' toward the target' => [RestrictionLevel::Block, $interaction, false, true];
            yield 'ignore, '.$interaction->value.' toward the target' => [RestrictionLevel::Ignore, $interaction, false, false];
            yield 'ignore, '.$interaction->value.' from the target' => [RestrictionLevel::Ignore, $interaction, true, Interaction::Message === $interaction];
        }
    }

    #[DataProvider('refusals')]
    public function testEachLevelRefusesItsInteractions(RestrictionLevel $level, Interaction $interaction, bool $fromTarget, bool $refused): void
    {
        self::assertSame($refused, $level->refuses($interaction, $fromTarget));
    }

    public function testContentIsCheckedAndItsGroupsAndDomainsReadOnce(): void
    {
        $content = new Content('bob', 'Hello', ['g1', 'g1', 'g2', 'g1'], ['Example.com', 'example.com', Url::fromString('https://news.example.org/a'), 'example.org']);

        self::assertSame('bob', $content->author);
        self::assertSame('Hello', $content->text);
        self::assertSame(['g1', 'g2'], $content->groups);
        self::assertSame(['example.com', 'news.example.org', 'example.org'], $content->domains);
    }

    public function testContentWithoutTextGroupsOrDomains(): void
    {
        $content = new Content('bob');

        self::assertSame('', $content->text);
        self::assertSame([], $content->groups);
        self::assertSame([], $content->domains);
    }

    public function testBytesThatAreNotUtf8AreReplaced(): void
    {
        self::assertSame('spoil?er', new Content('bob', "spoil\xFFer")->text);
    }

    public function testTheBoundsOfContentAreKept(): void
    {
        $content = new Content(
            'bob',
            str_repeat('a', Content::MAX_TEXT_BYTES),
            array_map(static fn (int $i): string => 'g'.$i, range(1, 32)),
            array_map(static fn (int $i): string => 'd'.$i.'.example', range(1, 64)),
        );

        self::assertSame(Content::MAX_TEXT_BYTES, \strlen($content->text));
        self::assertCount(32, $content->groups);
        self::assertCount(64, $content->domains);
    }

    public function testTextOverOneMebibyteIsRefused(): void
    {
        $this->expectException(InvalidUserBlock::class);
        $this->expectExceptionMessageIsOrContains('The text of a piece of content is at most 1048576 bytes.');

        new Content('bob', str_repeat('a', Content::MAX_TEXT_BYTES + 1));
    }

    public function testThirtyThreeGroupsAreRefused(): void
    {
        $this->expectExceptionMessageIsOrContains('A piece of content is posted in 32 groups and names 64 domains at most.');

        new Content('bob', '', array_map(static fn (int $i): string => 'g'.$i, range(1, 33)));
    }

    public function testSixtyFiveDomainsAreRefused(): void
    {
        $this->expectExceptionMessageIsOrContains('A piece of content is posted in 32 groups and names 64 domains at most.');

        new Content('bob', '', [], array_map(static fn (int $i): string => 'd'.$i.'.example', range(1, 65)));
    }

    public function testTheGroupsOfContentAreChecked(): void
    {
        $this->expectExceptionMessageIsOrContains('A group is 1 to 191 letters');

        new Content('bob', '', ['general', 'not a group']);
    }

    public function testTheAuthorOfContentIsAMember(): void
    {
        $this->expectExceptionMessageIsOrContains('A member is a stable identifier');

        new Content('bob@example.org');
    }

    public function testAVerdictSaysWhatItIs(): void
    {
        $shown = Verdict::show();
        $warned = Verdict::warn(['Spoilers', 'Politics']);
        $hidden = Verdict::hide(HiddenBecause::Keyword, 'Spoilers');
        $ignored = Verdict::hide(HiddenBecause::Member);

        self::assertSame([Visibility::Show, null, []], [$shown->visibility, $shown->because, $shown->filters]);
        self::assertTrue($shown->isShown());
        self::assertFalse($shown->isHidden());
        self::assertSame([Visibility::Warn, null, ['Spoilers', 'Politics']], [$warned->visibility, $warned->because, $warned->filters]);
        self::assertFalse($warned->isShown());
        self::assertFalse($warned->isHidden());
        self::assertSame([Visibility::Hide, HiddenBecause::Keyword, ['Spoilers']], [$hidden->visibility, $hidden->because, $hidden->filters]);
        self::assertTrue($hidden->isHidden());
        self::assertSame([Visibility::Hide, HiddenBecause::Member, []], [$ignored->visibility, $ignored->because, $ignored->filters]);
    }

    public function testTheExceptionsNameTheMember(): void
    {
        self::assertSame('The member "ada" cannot block, ignore or mute themselves.', SelfRestrictionRefused::for('ada')->getMessage());
        self::assertSame('The member "ada" holds 3 restrictions, the most one member keeps: lift one, or purge the expired ones.', RestrictionLimitReached::restrictions('ada', 3)->getMessage());
        self::assertSame('The member "ada" holds 3 keyword filters, the most one member keeps.', RestrictionLimitReached::filters('ada', 3)->getMessage());
    }
}
