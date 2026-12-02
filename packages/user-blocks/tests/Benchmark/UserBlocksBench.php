<?php

declare(strict_types=1);

namespace Phil\UserBlocks\Tests\Benchmark;

use Phil\UserBlocks\Content;
use Phil\UserBlocks\Context;
use Phil\UserBlocks\FilterAction;
use Phil\UserBlocks\FilterDefinition;
use Phil\UserBlocks\InMemoryUserBlocksStore;
use Phil\UserBlocks\Interaction;
use Phil\UserBlocks\Keyword;
use Phil\UserBlocks\RestrictionLevel;
use Phil\UserBlocks\Target;
use Phil\UserBlocks\UserBlocks;
use Phil\UserBlocks\ViewerFilter;
use Symfony\Component\Clock\MockClock;

/**
 * The paths a request takes: a viewer's measures compiled for a page, a piece of content judged against the most
 * filters a member keeps, a mention checked before it is sent, and a notification fanned out to a thousand recipients.
 *
 * @Groups({"user-blocks"})
 */
final readonly class UserBlocksBench
{
    private UserBlocks $blocks;

    private ViewerFilter $filter;

    private Content $post;

    /** @var list<string> */
    private array $recipients;

    public function __construct()
    {
        $this->blocks = new UserBlocks(new InMemoryUserBlocksStore(), new MockClock('2026-12-02 10:00:00'));

        // A heavy viewer: 1 000 members muted or ignored, 50 groups, 50 domains, and 50 filters of 30 keywords.
        for ($i = 0; $i < 1000; ++$i) {
            $this->blocks->restrict('viewer', Target::member('member-'.$i), 0 === $i % 2 ? RestrictionLevel::Mute : RestrictionLevel::Ignore);
        }

        for ($i = 0; $i < 50; ++$i) {
            $this->blocks->restrict('viewer', Target::group('group-'.$i), RestrictionLevel::Ignore);
            $this->blocks->restrict('viewer', Target::domain('site-'.$i.'.example'), RestrictionLevel::Ignore);
            $keywords = array_map(static fn (int $k): Keyword => new Keyword('word'.$i.'x'.$k), range(1, 30));
            $this->blocks->addFilter('viewer', new FilterDefinition('Filter '.$i, $keywords, [Context::Feed, Context::Notifications], 0 === $i % 2 ? FilterAction::Warn : FilterAction::Hide));
        }

        // A thousand recipients, one in ten muting the author.
        $recipients = [];

        for ($i = 0; $i < 1000; ++$i) {
            $recipients[] = 'recipient-'.$i;

            if (0 === $i % 10) {
                $this->blocks->mute('recipient-'.$i, 'author');
            }
        }

        $this->recipients = $recipients;
        $this->filter = $this->blocks->viewerFilter('viewer');
        $this->post = new Content('author', str_repeat('A plain sentence of a forum post that names nothing filtered. ', 32), ['general'], ['cdn.news.example.org']);
    }

    /**
     * @Revs(100)
     *
     * @Iterations(5)
     */
    public function benchCompileAHeavyViewer(): void
    {
        $this->blocks->viewerFilter('viewer');
    }

    /**
     * @Revs(1000)
     *
     * @Iterations(5)
     */
    public function benchJudgeTwoKilobytesAgainstFiftyFilters(): void
    {
        $this->filter->decide($this->post, Context::Feed);
    }

    /**
     * @Revs(1000)
     *
     * @Iterations(5)
     */
    public function benchCheckAMention(): void
    {
        $this->blocks->canInteract('author', 'viewer', Interaction::Mention);
    }

    /**
     * @Revs(20)
     *
     * @Iterations(5)
     */
    public function benchNotifyAThousandRecipients(): void
    {
        $this->blocks->recipientsToNotify($this->post, $this->recipients);
    }
}
