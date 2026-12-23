<?php

declare(strict_types=1);

namespace Phil\UserBlocksBundle\Tests\Benchmark;

use Doctrine\DBAL\DriverManager;
use Phil\Bench\Attribute\Groups;
use Phil\Bench\Attribute\Iterations;
use Phil\Bench\Attribute\Revs;
use Phil\UserBlocks\Content;
use Phil\UserBlocks\Context;
use Phil\UserBlocks\FilterAction;
use Phil\UserBlocks\FilterDefinition;
use Phil\UserBlocks\Interaction;
use Phil\UserBlocks\Keyword;
use Phil\UserBlocks\RestrictionLevel;
use Phil\UserBlocks\Target;
use Phil\UserBlocks\UserBlocks;
use Phil\UserBlocksBundle\Infrastructure\Doctrine\DbalUserBlocksStore;
use Phil\UserBlocksBundle\Infrastructure\Doctrine\UserBlocksTables;
use Symfony\Component\Clock\MockClock;

/**
 * The three questions of phil/user-blocks over the Doctrine store on SQLite in memory, among 1,000 members who each
 * hold ten measures and five filters: a mention checked, a notification sent to 1,000 recipients, and the page of a
 * member compiled.
 */
#[Groups('user-blocks-bundle')]
final readonly class UserBlocksBundleBench
{
    private UserBlocks $blocks;

    /** @var list<string> */
    private array $recipients;

    private Content $content;

    public function __construct()
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);

        foreach (UserBlocksTables::configure($connection->createSchemaManager()->introspectSchema())->toSql($connection->getDatabasePlatform()) as $sql) {
            $connection->executeStatement($sql);
        }

        $this->blocks = new UserBlocks(new DbalUserBlocksStore($connection), new MockClock('2026-12-05 10:00:00 UTC'));
        $this->recipients = array_map(static fn (int $n): string => 'member-'.$n, range(0, 999));

        $connection->transactional(function (): void {
            foreach ($this->recipients as $n => $member) {
                for ($i = 1; $i <= 10; ++$i) {
                    $this->blocks->mute($member, 'member-'.(($n + $i * 37) % 1000));
                }

                $this->blocks->restrict($member, Target::domain('example'.($n % 50).'.com'), RestrictionLevel::Ignore);

                for ($i = 0; $i < 5; ++$i) {
                    $this->blocks->addFilter($member, new FilterDefinition('Filter '.$i, [new Keyword('word'.$n.'-'.$i), new Keyword('spoiler'.$i, false)], [Context::Feed, Context::Notifications], FilterAction::Hide));
                }
            }
        });

        $this->content = new Content('member-500', 'A new reply about the finale', ['forum/general'], ['news.example7.com']);
    }

    #[Revs(1000)]
    #[Iterations(5)]
    public function benchCanInteract(): void
    {
        $this->blocks->canInteract('member-1', 'member-2', Interaction::Mention);
    }

    #[Revs(20)]
    #[Iterations(5)]
    public function benchRecipientsToNotify(): void
    {
        $this->blocks->recipientsToNotify($this->content, $this->recipients);
    }

    #[Revs(1000)]
    #[Iterations(5)]
    public function benchViewerFilter(): void
    {
        $this->blocks->viewerFilter('member-1')->decide($this->content, Context::Feed);
    }
}
