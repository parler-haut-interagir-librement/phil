<?php

declare(strict_types=1);

namespace Phil\WebmentionBundle\Tests\Unit\Domain;

use DateTimeImmutable;
use DateTimeZone;
use Phil\Url\Exception\UrlException;
use Phil\Url\Url;
use Phil\WebmentionBundle\Domain\Exception\InvalidStoredMention;
use Phil\WebmentionBundle\Domain\Mention;
use Phil\WebmentionBundle\Domain\MentionKind;
use Phil\WebmentionBundle\Domain\MentionStatus;
use Phil\WebmentionBundle\Domain\ValueObject\Author;
use Phil\WebmentionBundle\Domain\ValueObject\CommentLink;
use Phil\WebmentionBundle\Tests\Fixtures\Web;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[CoversClass(Mention::class)]
#[CoversClass(InvalidStoredMention::class)]
#[CoversClass(CommentLink::class)]
final class MentionTest extends TestCase
{
    public function testAMentionIsReceivedPendingAndDue(): void
    {
        $mention = Web::mention();

        self::assertSame(Web::ID, $mention->id);
        self::assertSame(Web::SOURCE, $mention->source->toString());
        self::assertSame(Web::TARGET, $mention->target->toString());
        self::assertSame(MentionStatus::Pending, $mention->status);
        self::assertTrue($mention->due);
        self::assertEquals(Web::at(), $mention->receivedAt);
        self::assertNull($mention->verifiedAt);
        self::assertSame(MentionKind::Mention, $mention->kind);
        self::assertNull($mention->author);
        self::assertSame('', $mention->content);
        self::assertNull($mention->published);
        self::assertNull($mention->replyTo);
        self::assertNull($mention->comment);
    }

    public function testAReplyToAnotherReplyNamesItsParent(): void
    {
        $parent = Web::url('https://other.example/notes/9');
        $reply = Web::mention()->verified(MentionKind::Reply, null, '', null, true, Web::at(), $parent);

        self::assertSame($parent, $reply->replyTo);
        self::assertSame($parent, $reply->resent()->unreachable()->replyTo);
        self::assertSame($parent, $reply->decided(false)->replyTo);
        self::assertNull(Web::mention()->verified(MentionKind::Reply, null, '', null, true, Web::at(), Web::url(Web::SOURCE))->replyTo);
        self::assertNull($reply->verified(MentionKind::Reply, null, '', null, true, Web::at())->replyTo);
    }

    public function testAMentionAnswersThePageOfItsParent(): void
    {
        $parent = Web::mention('https://other.example/notes/9', id: str_repeat('a', 32));
        $reply = Web::mention()->verified(MentionKind::Reply, null, '', null, true, Web::at(), Web::url('https://other.example/notes/9'));

        self::assertTrue($reply->answers($parent));
        self::assertFalse($parent->answers($reply));
        self::assertFalse($reply->answers(Web::mention('https://other.example/notes/8', id: str_repeat('b', 32))));
        self::assertFalse($reply->answers(Mention::fromArray(['source' => 'https://other.example/notes/9'] + $reply->toArray())));
    }

    public function testTheCommentOfAReplyIsKeptAcrossItsChanges(): void
    {
        $link = CommentLink::of('thread-1', 'comment-1');
        $linked = Web::mention()->verified(MentionKind::Reply, null, 'Hi', null, true, Web::at())->linkedTo($link);

        self::assertSame($link, $linked->comment);
        self::assertSame('Hi', $linked->content);
        self::assertSame(MentionStatus::Approved, $linked->status);
        self::assertSame($link, $linked->resent()->comment);
        self::assertSame($link, $linked->resent()->verified(MentionKind::Reply, null, 'Hey', null, true, Web::at())->comment);
        self::assertSame($link, $linked->decided(false)->comment);
        self::assertNull($linked->linkedTo(null)->comment);
        self::assertSame(['thread' => 'thread-1', 'comment' => 'comment-1'], $link->toArray());
    }

    public function testEveryValueIsKeptWhenTheCommentIsLinked(): void
    {
        $mention = Web::mention()->verified(MentionKind::Like, Author::of('Ada', null), 'Text', Web::at('2026-12-01 08:00:00'), true, Web::at('2026-12-05 11:00:00'), Web::url('https://other.example/9'))->resent();

        self::assertSame(
            array_replace($mention->toArray(), ['comment' => ['thread' => 't', 'comment' => 'c']]),
            $mention->linkedTo(CommentLink::of('t', 'c'))->toArray(),
        );
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function brokenLinks(): iterable
    {
        yield 'empty thread' => ['', 'c'];
        yield 'empty comment' => ['t', ''];
        yield 'long thread' => [str_repeat('t', 37), 'c'];
        yield 'long comment' => ['t', str_repeat('c', 37)];
    }

    #[DataProvider('brokenLinks')]
    public function testACommentIsLinkedByShortIdentifiers(string $thread, string $comment): void
    {
        $this->expectExceptionObject(InvalidStoredMention::because('a comment is linked by identifiers of 1 to 36 characters.'));

        CommentLink::of($thread, $comment);
    }

    public function testTheLongestIdentifiersAreAccepted(): void
    {
        self::assertSame(str_repeat('t', 36), CommentLink::of(str_repeat('t', 36), str_repeat('c', 36))->thread);
    }

    public function testAMentionSettlesAtItsLastVerification(): void
    {
        self::assertEquals(Web::at(), Web::mention()->settledAt());
        self::assertEquals(Web::at('2026-12-06 09:00:00'), Web::mention()->unlinked(false, Web::at('2026-12-06 09:00:00'))->settledAt());
    }

    public function testTheIdentifierIsThirtyTwoHexadecimalDigits(): void
    {
        $this->expectExceptionObject(InvalidStoredMention::because('the identifier is not 32 hexadecimal digits.'));

        Web::mention(id: strtoupper(Web::ID));
    }

    public function testAVerifiedMentionKeepsItsFactsAndAsksThePolicy(): void
    {
        $author = Author::of('Ada', 'https://source.example/');
        $verified = Web::mention()->verified(MentionKind::Reply, $author, "  Nice\n post  ", Web::at('2026-12-01 08:00:00'), true, Web::at('2026-12-05 11:00:00'));

        self::assertSame(MentionStatus::Approved, $verified->status);
        self::assertFalse($verified->due);
        self::assertEquals(Web::at('2026-12-05 11:00:00'), $verified->verifiedAt);
        self::assertEquals(Web::at(), $verified->receivedAt);
        self::assertSame(MentionKind::Reply, $verified->kind);
        self::assertSame($author, $verified->author);
        self::assertSame('Nice post', $verified->content);
        self::assertEquals(Web::at('2026-12-01 08:00:00'), $verified->published);
        self::assertSame(Web::ID, $verified->id);
        self::assertSame(MentionStatus::Held, Web::mention()->verified(MentionKind::Mention, null, '', null, false, Web::at())->status);
    }

    public function testTheExcerptIsCut(): void
    {
        $verified = Web::mention()->verified(MentionKind::Mention, null, str_repeat('é', 600), null, true, Web::at());

        self::assertSame(str_repeat('é', Mention::MAX_CONTENT), $verified->content);
    }

    public function testAModeratorsDecisionIsKeptByLaterVerifications(): void
    {
        $approved = Web::mention()->decided(true);
        $refused = Web::mention()->decided(false);

        self::assertSame(MentionStatus::Approved, $approved->status);
        self::assertSame(MentionStatus::Refused, $refused->status);
        self::assertSame(MentionStatus::Approved, $approved->resent()->verified(MentionKind::Mention, null, '', null, false, Web::at())->status);
        self::assertSame(MentionStatus::Refused, $refused->resent()->verified(MentionKind::Mention, null, '', null, true, Web::at())->status);
    }

    public function testASentAgainMentionIsDueWithItsStatusKept(): void
    {
        $held = Web::mention()->verified(MentionKind::Like, null, 'x', null, false, Web::at('2026-12-05 11:00:00'));
        $resent = $held->resent();

        self::assertTrue($resent->due);
        self::assertSame(MentionStatus::Held, $resent->status);
        self::assertSame(MentionKind::Like, $resent->kind);
        self::assertSame('x', $resent->content);
        self::assertEquals(Web::at('2026-12-05 11:00:00'), $resent->verifiedAt);
    }

    public function testAnUnlinkedMentionIsRejectedThenGone(): void
    {
        $rejected = Web::mention()->unlinked(false, Web::at('2026-12-05 11:00:00'));

        self::assertSame(MentionStatus::Rejected, $rejected->status);
        self::assertFalse($rejected->due);
        self::assertEquals(Web::at('2026-12-05 11:00:00'), $rejected->verifiedAt);
        self::assertSame(MentionStatus::Gone, Web::mention()->unlinked(true, Web::at())->status);

        $shown = Web::mention()->verified(MentionKind::Mention, null, '', null, true, Web::at());
        $gone = $shown->resent()->unlinked(false, Web::at('2026-12-06 09:00:00'));
        self::assertSame(MentionStatus::Gone, $gone->status);
        self::assertEquals(Web::at('2026-12-06 09:00:00'), $gone->verifiedAt);
    }

    public function testAnUnreachableSourceRejectsOnlyAMentionNeverVerified(): void
    {
        $rejected = Web::mention()->unreachable();

        self::assertSame(MentionStatus::Rejected, $rejected->status);
        self::assertFalse($rejected->due);
        self::assertNull($rejected->verifiedAt);

        $shown = Web::mention()->verified(MentionKind::Mention, null, '', null, true, Web::at())->resent()->unreachable();
        self::assertSame(MentionStatus::Approved, $shown->status);
        self::assertFalse($shown->due);
    }

    #[TestWith([true])]
    #[TestWith([false])]
    public function testARefusedMentionStaysRefusedWithoutWhatItsPageSaid(bool $deleted): void
    {
        $refused = Web::mention()->verified(MentionKind::Reply, Author::of('Ada', null), 'Hello', Web::at(), true, Web::at(), Web::url('https://other.example/9'))
            ->linkedTo(CommentLink::of('t', 'c'))->decided(false)->resent();

        $unlinked = $refused->unlinked($deleted, Web::at('2026-12-05 11:00:00'));

        self::assertEquals(
            ['status' => 'refused', 'due' => false, 'verified_at' => '2026-12-05T11:00:00+00:00', 'comment' => ['thread' => 't', 'comment' => 'c']] + Web::mention()->toArray(),
            $unlinked->toArray(),
        );
        self::assertSame(MentionStatus::Refused, $unlinked->resent()->verified(MentionKind::Reply, null, '', null, true, Web::at())->status);
    }

    public function testAMentionRefusedBeforeItsVerificationStaysRefusedWithoutAnswer(): void
    {
        $refused = Web::mention()->decided(false)->unreachable();

        self::assertSame(MentionStatus::Refused, $refused->status);
        self::assertFalse($refused->due);
    }

    #[TestWith(['0000-00-00', null])]
    #[TestWith(['0001-01-01T00:00+05:00', null])]
    #[TestWith(['0001-01-01T00:00', '0001-01-01T00:00:00+00:00'])]
    #[TestWith(['9999-12-31T23:59-05:00', null])]
    #[TestWith(['9999-12-31T23:59', '9999-12-31T23:59:00+00:00'])]
    #[TestWith(['2026-12-05T10:00-05:00', '2026-12-05T15:00:00+00:00'])]
    public function testOnlyADateThatIsReadBackIsKept(string $published, ?string $kept): void
    {
        $mention = Web::mention()->verified(MentionKind::Mention, null, '', new DateTimeImmutable($published, new DateTimeZone('UTC')), true, Web::at());

        self::assertSame($kept, $mention->toArray()['published']);
        self::assertEquals($mention, Mention::fromArray($mention->toArray()));
    }

    #[TestWith(['-0001-11-30T00:00:00+00:00'])]
    #[TestWith(['10000-01-01T04:59:00+00:00'])]
    public function testAnUnreadableDateOfAFormerVersionIsLeftOut(string $published): void
    {
        $mention = Mention::fromArray(['published' => $published] + Web::mention()->toArray());

        self::assertEquals(Web::mention(), $mention);
    }

    public function testAMentionIsWrittenAndReadBack(): void
    {
        $mention = Web::mention()->verified(MentionKind::Repost, Author::of('Ada', 'https://source.example/ada'), 'Text', Web::at('2026-12-01 08:00:00'), true, Web::at('2026-12-05 11:00:00'));

        self::assertSame([
            'id' => Web::ID,
            'source' => Web::SOURCE,
            'target' => Web::TARGET,
            'status' => 'approved',
            'due' => false,
            'received_at' => '2026-12-05T10:00:00+00:00',
            'verified_at' => '2026-12-05T11:00:00+00:00',
            'kind' => 'repost',
            'author' => ['name' => 'Ada', 'url' => 'https://source.example/ada'],
            'content' => 'Text',
            'published' => '2026-12-01T08:00:00+00:00',
            'reply_to' => null,
            'comment' => null,
        ], $mention->toArray());
        self::assertEquals($mention, Mention::fromArray($mention->toArray()));
        self::assertEquals(Web::mention(), Mention::fromArray(Web::mention()->toArray()));
        self::assertEquals(Web::mention(target: 'http://localhost:8000/post'), Mention::fromArray(Web::mention(target: 'http://localhost:8000/post')->toArray()));

        $reply = $mention->verified(MentionKind::Reply, null, '', null, true, Web::at(), Web::url('https://other.example/9'))->linkedTo(CommentLink::of('t', 'c'));
        self::assertSame('https://other.example/9', $reply->toArray()['reply_to']);
        self::assertEquals($reply, Mention::fromArray($reply->toArray()));
        self::assertEquals($mention, Mention::fromArray(array_diff_key($mention->toArray(), ['reply_to' => true, 'comment' => true])));
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function brokenRows(): iterable
    {
        $row = Web::mention()->toArray();

        yield 'no id' => [['id' => null] + $row, '"id" is not text.'];
        yield 'bad id' => [['id' => 'x'] + $row, 'the identifier is not 32 hexadecimal digits.'];
        yield 'id after a prefix' => [['id' => 'x'.Web::ID] + $row, 'the identifier is not 32 hexadecimal digits.'];
        yield 'id before a suffix' => [['id' => Web::ID.'x'] + $row, 'the identifier is not 32 hexadecimal digits.'];
        yield 'id before a newline' => [['id' => Web::ID."\n"] + $row, 'the identifier is not 32 hexadecimal digits.'];
        yield 'bad source' => [['source' => 'http://10.0.0.1/'] + $row, 'an address is not valid: '.self::urlError('http://10.0.0.1/')];
        yield 'bad status' => [['status' => 'lost'] + $row, 'the status is unknown.'];
        yield 'bad due' => [['due' => 1] + $row, '"due" is not a boolean.'];
        yield 'no due' => [array_diff_key($row, ['due' => true]), '"due" is not a boolean.'];
        yield 'bad date' => [['received_at' => '2026-12-05'] + $row, '"2026-12-05" is not a date.'];
        yield 'bad verified date' => [['verified_at' => 'soon'] + $row, '"soon" is not a date.'];
        yield 'bad kind' => [['kind' => 'poke'] + $row, 'the kind is unknown.'];
        yield 'bad author' => [['author' => 'Ada'] + $row, 'the author is not an object.'];
        yield 'author without name' => [['author' => ['url' => null]] + $row, '"name" is not text.'];
        yield 'author url not text' => [['author' => ['name' => 'Ada', 'url' => 3]] + $row, '"url" is not text.'];
        yield 'bad content' => [['content' => null] + $row, '"content" is not text.'];
        yield 'bad published' => [['published' => 12] + $row, '"published" is not text.'];
        yield 'bad parent' => [['reply_to' => 'http://10.0.0.1/'] + $row, 'an address is not valid: '.self::urlError('http://10.0.0.1/')];
        yield 'parent not text' => [['reply_to' => 3] + $row, '"reply_to" is not text.'];
        yield 'bad comment' => [['comment' => 'c'] + $row, 'the comment is not an object.'];
        yield 'comment without thread' => [['comment' => ['comment' => 'c']] + $row, '"thread" is not text.'];
        yield 'comment without identifier' => [['comment' => ['thread' => 't']] + $row, '"comment" is not text.'];
    }

    private static function urlError(string $url): string
    {
        try {
            Url::fromString($url);
        } catch (UrlException $urlException) {
            return $urlException->getMessage();
        }

        return '';
    }

    /**
     * @param array<string, mixed> $row
     */
    #[DataProvider('brokenRows')]
    public function testABrokenRowIsRefused(array $row, string $reason): void
    {
        try {
            Mention::fromArray($row);
            self::fail('The row was read.');
        } catch (InvalidStoredMention $invalidStoredMention) {
            self::assertSame('A stored mention cannot be read: '.$reason, $invalidStoredMention->getMessage());
        }
    }

    public function testAStoredRowIsCheckedAgain(): void
    {
        $mention = Mention::fromArray(['content' => " A\u{0007}  b ", 'author' => ['name' => ' Ada ', 'url' => 'not a url'], 'verified_at' => null, 'published' => null] + Web::mention()->toArray());

        self::assertSame('A b', $mention->content);
        self::assertSame(['name' => 'Ada', 'url' => null], $mention->author?->toArray());
    }
}
