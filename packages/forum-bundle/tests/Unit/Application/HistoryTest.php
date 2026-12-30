<?php

declare(strict_types=1);

namespace Phil\ForumBundle\Tests\Unit\Application;

use Override;
use Phil\ForumBundle\Application\Board;
use Phil\ForumBundle\Application\ForumMaintenance;
use Phil\ForumBundle\Application\ForumPages;
use Phil\ForumBundle\Application\Replies;
use Phil\ForumBundle\Application\Splits;
use Phil\ForumBundle\Application\Threads;
use Phil\ForumBundle\Domain\Enum\Visibility;
use Phil\ForumBundle\Domain\Exception\ActionNotAllowed;
use Phil\ForumBundle\Domain\Exception\InvalidForum;
use Phil\ForumBundle\Domain\Exception\PostNotFound;
use Phil\ForumBundle\Domain\FormerText;
use Phil\ForumBundle\Domain\Model\Post;
use Phil\ForumBundle\Domain\Model\Thread;
use Phil\ForumBundle\Integration\Privacy\ForumPrivacy;
use Phil\ForumBundle\Tests\Unit\Fixture\AssertsThrown;
use Phil\ForumBundle\Tests\Unit\Fixture\World;
use Phil\PrivacyBundle\Domain\Retention\ErasureEffect;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The former texts of the posts: which revisions keep one, who reads them, what becomes of them.
 */
#[CoversClass(Board::class)]
#[CoversClass(ForumMaintenance::class)]
#[CoversClass(ForumPages::class)]
#[CoversClass(ForumPrivacy::class)]
#[CoversClass(FormerText::class)]
#[CoversClass(Replies::class)]
#[CoversClass(Splits::class)]
#[CoversClass(Threads::class)]
final class HistoryTest extends TestCase
{
    use AssertsThrown;

    private World $world;

    private Thread $thread;

    private Post $reply;

    #[Override]
    protected function setUp(): void
    {
        $this->world = new World();
        $this->thread = $this->world->thread();
        $this->reply = $this->world->replies->reply($this->thread->id(), 'bob', 'One.');
    }

    public function testACorrectionSoonAfterLeavesNothing(): void
    {
        $this->world->clock->modify('+299 seconds');
        self::assertNull($this->revise('Two.')->editedAt());
        self::assertSame(['Two.', []], [$this->world->freshPost($this->reply)->body(), $this->texts()]);

        $this->world->clock->modify('+1 second');
        $revised = $this->revise('Three.');
        self::assertSame(['bob', '10:06:00'], [$revised->editedBy(), $revised->editedAt()?->format('H:i:s')]);
        self::assertSame(['Two.'], $this->texts());
        self::assertSame('10:06:00', $this->world->pages->history($this->reply->id(), 'bob')[0]->replacedAt->format('H:i:s'));
    }

    public function testAnAnswerOrAModeratorEndsTheCorrections(): void
    {
        $this->world->replies->reply($this->thread->id(), 'cy', 'An answer.', $this->reply->id());
        $this->revise('Two.');
        self::assertSame(['One.'], $this->texts());

        $other = $this->world->replies->reply($this->thread->id(), 'cy', 'Mine.');
        $this->world->replies->revise($other->id(), 'mod', 'Moderated.');
        $this->world->replies->revise($other->id(), 'cy', 'Mine again.');

        $texts = $this->world->pages->history($other->id(), 'mod');
        self::assertSame([['mod', 'Moderated.'], ['cy', 'Mine.']], array_map(static fn (FormerText $text): array => [$text->author, $text->body], $texts));
    }

    public function testTheOpeningOfAThreadKeepsItsFormerTexts(): void
    {
        $this->world->threads->revise($this->thread->id(), 'ana', 'Another title', null, 'Its text.');
        self::assertSame(['A thread'], array_column($this->world->pages->history($this->thread->id(), 'ana'), 'title'), 'bob replied');

        $this->world->clock->modify('+1 hour');
        $this->world->threads->revise($this->thread->id(), 'ana', 'Another title', null, 'Its text.', ['help']);
        self::assertCount(1, $this->world->pages->history($this->thread->id(), 'ana'));
        self::assertSame(['help'], $this->world->fresh($this->thread)->tags());

        $alone = $this->world->thread();
        self::assertNull($this->world->threads->revise($alone->id(), 'ana', 'Corrected', null, 'Its text.')->editedAt());
        self::assertSame([], $this->world->pages->history($alone->id(), 'ana'));
    }

    public function testTheSameTextLeavesNothing(): void
    {
        $this->world->clock->modify('+1 hour');

        self::assertNull($this->revise(' One. ')->editedAt());
        self::assertSame([], $this->texts());
    }

    public function testOnlyTheAuthorAndTheModeratorsReadThem(): void
    {
        $this->world->clock->modify('+1 hour');
        $this->revise('Two.');
        $history = fn (string $viewer, ?string $id = null): array => $this->world->pages->history($id ?? $this->reply->id(), $viewer);

        self::assertSame(['One.'], array_column($history('mod'), 'body'));
        self::assertSame(['One.'], array_column($history('bob'), 'body'));
        self::assertThrown(ActionNotAllowed::class, 'Only its author or a moderator reads', static fn (): array => $history('ana'));
        self::assertThrown(ActionNotAllowed::class, 'You are banned.', static fn (): array => $history('banned'));
        self::assertThrown(PostNotFound::class, '', static fn (): array => $history('mod', '01JKP00000000000000000000Z'));
        self::assertThrown(InvalidForum::class, '', fn (): array => $this->world->pages->history($this->reply->id(), 'bob', 0));

        $this->world->replies->show($this->reply->id(), 'mod', Visibility::Hidden);
        self::assertSame(['One.'], array_column($history('mod'), 'body'));

        foreach (['ana', 'bob'] as $viewer) {
            self::assertThrown(PostNotFound::class, '', static fn (): array => $history($viewer));
        }

        $this->world->replies->show($this->reply->id(), 'mod', Visibility::Visible);
        $this->world->threads->show($this->thread->id(), 'mod', Visibility::Hidden);

        foreach (['ana' => $this->thread->id(), 'bob' => $this->reply->id()] as $viewer => $id) {
            self::assertThrown(PostNotFound::class, '', static fn (): array => $history($viewer, $id));
        }
    }

    public function testTheyFollowASplitThenAMerge(): void
    {
        $this->world->clock->modify('+1 hour');
        $this->revise('Two.');
        $split = $this->world->splits->split($this->thread->id(), [$this->reply->id()], 'Split off', 'mod');

        self::assertSame(['bob', '11:01:00'], [$split->editedBy(), $split->editedAt()?->format('H:i:s')]);
        self::assertSame(['One.'], $this->texts());
        $this->world->threads->revise($split->id(), 'bob', 'Split off', null, 'Three.');
        self::assertSame(['Two.', 'One.'], $this->texts());

        $this->world->splits->merge($split->id(), $this->thread->id(), 'mod');
        $opening = $this->world->freshPost($this->reply);
        self::assertSame(['Three.', 'bob', $this->thread->id()], [$opening->body(), $opening->editedBy(), $opening->threadId()]);
        self::assertSame(['Two.', 'One.'], $this->texts());

        $this->revise('Four.');
        self::assertSame([3, 2, 1], array_column($this->world->pages->history($this->reply->id(), 'bob'), 'number'));

        $this->world->replies->delete($this->reply->id(), 'bob');
        self::assertThrown(PostNotFound::class, '', $this->texts(...));
        self::assertSame([], $this->world->pages->history($this->reply->id(), 'mod'), 'the thread merged keeps none');
    }

    public function testAnAccessRequestGivesThemAndAnErasureDeletesThem(): void
    {
        $this->world->clock->modify('+1 hour');
        $this->revise('Two.');
        $this->world->replies->revise($this->reply->id(), 'mod', 'Three.');
        $this->world->threads->revise($this->thread->id(), 'ana', 'A thread', 'https://example.org/', null, ['help']);

        $privacy = new ForumPrivacy($this->world->maintenance);

        self::assertSame('forum', $privacy->module()->value);
        self::assertSame(['replies' => [[
            'id' => $this->reply->id(),
            'body' => 'Three.',
            'created_at' => '2026-12-02T10:01:00+00:00',
            'edited_at' => '2026-12-02T11:01:00+00:00',
            'former_texts' => [
                ['body' => 'Two.', 'written_by_member' => true, 'written_at' => '2026-12-02T11:01:00+00:00', 'replaced_at' => '2026-12-02T11:01:00+00:00'],
                ['body' => 'One.', 'written_by_member' => true, 'written_at' => '2026-12-02T10:01:00+00:00', 'replaced_at' => '2026-12-02T11:01:00+00:00'],
            ],
        ]]], $privacy->export(DataSubject::fromString('bob')));
        self::assertSame(['threads' => [[
            'id' => $this->thread->id(),
            'title' => 'A thread',
            'link' => 'https://example.org/',
            'body' => null,
            'created_at' => '2026-12-02T10:00:00+00:00',
            'edited_at' => '2026-12-02T11:01:00+00:00',
            'former_texts' => [['title' => 'A thread', 'body' => 'Its text.', 'written_by_member' => true, 'written_at' => '2026-12-02T10:00:00+00:00', 'replaced_at' => '2026-12-02T11:01:00+00:00']],
        ]]], $privacy->export(DataSubject::fromString('ana')));
        self::assertSame([], $privacy->export(DataSubject::fromString('ana@example.org')));
        self::assertSame([], $privacy->export(DataSubject::fromString('nobody')));

        $report = $privacy->erase(DataSubject::fromString('bob'));
        self::assertSame([], $this->texts('mod'));
        self::assertSame('ghost', $this->world->freshPost($this->reply)->author());
        self::assertEquals($report, $privacy->erase(DataSubject::fromString('bob')));
        self::assertEquals($report, $privacy->erase(DataSubject::fromString('ana@example.org')));
        self::assertSame([
            'phil_forum_thread.author' => ErasureEffect::Pseudonymised,
            'phil_forum_post.author' => ErasureEffect::Pseudonymised,
            'phil_record_version' => ErasureEffect::Deleted,
            'phil_forum_vote' => ErasureEffect::Deleted,
            'phil_forum_read_mark' => ErasureEffect::Deleted,
        ], $report->effects);
    }

    public function testAModeratorsTextIsNotSaidToBeTheMembers(): void
    {
        $this->world->clock->modify('+1 hour');
        $this->world->replies->revise($this->reply->id(), 'mod', 'Moderated.');
        $this->revise('Mine.');

        $formerTexts = $this->world->maintenance->exportMember('bob')['replies'][0]['former_texts'] ?? null;
        self::assertIsArray($formerTexts);
        self::assertSame([false, true], array_column($formerTexts, 'written_by_member'));
    }

    public function testAnExportHoldsTheFormerLinksAndTheTextsNeverRevised(): void
    {
        $this->world->clock->modify('+1 hour');
        self::assertSame(['threads' => [], 'replies' => []], $this->world->maintenance->exportMember('nobody'));
        self::assertNull($this->world->maintenance->exportMember('bob')['replies'][0]['edited_at'] ?? null);

        foreach (['https://example.org/1', 'https://example.org/2'] as $link) {
            $this->world->threads->revise($this->thread->id(), 'ana', 'A thread', $link, null);
        }

        $formerTexts = $this->world->maintenance->exportMember('ana')['threads'][0]['former_texts'] ?? null;
        self::assertIsArray($formerTexts);
        self::assertSame(['https://example.org/1'], array_column($formerTexts, 'link'));
    }

    private function revise(string $body): Post
    {
        return $this->world->replies->revise($this->reply->id(), 'bob', $body);
    }

    /**
     * @return list<?string>
     */
    private function texts(string $viewer = 'bob'): array
    {
        return array_column($this->world->pages->history($this->reply->id(), $viewer), 'body');
    }
}
