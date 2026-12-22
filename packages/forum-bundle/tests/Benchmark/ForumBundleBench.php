<?php

declare(strict_types=1);

namespace Phil\ForumBundle\Tests\Benchmark;

use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\SchemaTool;
use Phil\Bench\Attribute\Groups;
use Phil\Bench\Attribute\Iterations;
use Phil\Bench\Attribute\Revs;
use Phil\ForumBundle\Application\Board;
use Phil\ForumBundle\Application\ForumPages;
use Phil\ForumBundle\Application\Forums;
use Phil\ForumBundle\Application\PostingRules;
use Phil\ForumBundle\Application\Replies;
use Phil\ForumBundle\Application\Threads;
use Phil\ForumBundle\Application\Votes;
use Phil\ForumBundle\Domain\Enum\PostSort;
use Phil\ForumBundle\Domain\Enum\ThreadSort;
use Phil\ForumBundle\Infrastructure\Defaults\AllInteractions;
use Phil\ForumBundle\Infrastructure\Defaults\NoNewcomers;
use Phil\ForumBundle\Infrastructure\Doctrine\DoctrineForumRepository;
use Phil\ForumBundle\Infrastructure\Policy\OpenForumPolicy;
use Phil\Ranking\Ranker;
use Symfony\Component\Clock\MockClock;

/**
 * The paths a request takes, over the Doctrine store on SQLite in memory: the Hot listing of a forum of 1,000 threads,
 * a thread of 200 replies sorted by votes, and a reply posted under the posting rules. The setup clears the entity
 * manager after each thread and reply, as the end of a request does.
 */
#[Groups('forum-bundle')]
final readonly class ForumBundleBench
{
    private ForumPages $pages;

    private Replies $replies;

    private EntityManager $entityManager;

    private string $busy;

    public function __construct()
    {
        $configuration = ORMSetup::createAttributeMetadataConfig([\dirname(__DIR__, 2).'/src/Domain/Model'], true);
        $configuration->enableNativeLazyObjects(true);

        $this->entityManager = new EntityManager(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]), $configuration);
        new SchemaTool($this->entityManager)->createSchema($this->entityManager->getMetadataFactory()->getAllMetadata());

        $repository = new DoctrineForumRepository($this->entityManager);
        $clock = new MockClock('2026-12-02 10:00:00 UTC');
        $ranker = new Ranker();
        $board = new Board($repository, new OpenForumPolicy(['mod']), $ranker);
        $rules = new PostingRules($repository, new NoNewcomers(), new AllInteractions());
        $threads = new Threads($board, $rules, $clock);
        $this->replies = new Replies($board, $rules, $clock);
        $votes = new Votes($board, $clock);
        $this->pages = new ForumPages($board, $ranker, $clock);
        new Forums($board)->create('general', 'General');

        for ($i = 0; $i < 1000; ++$i) {
            $thread = $threads->start('member-'.($i % 50), 'general', 'Thread '.$i, null, 'Text.');
            $clock->modify('+1 minute');

            for ($v = 0; $v < $i % 7; ++$v) {
                $votes->vote($thread->id(), 'voter-'.$v);
            }

            $this->entityManager->clear();
        }

        $this->busy = $threads->start('member-1', 'general', 'A busy thread', null, 'Text.')->id();

        for ($i = 0; $i < 200; ++$i) {
            $reply = $this->replies->reply($this->busy, 'member-'.($i % 40 + 2), 'Reply '.$i);

            for ($v = 0; $v < $i % 5; ++$v) {
                $votes->vote($reply->id(), 'voter-'.$v);
            }

            $this->entityManager->clear();
        }
    }

    #[Revs(100)]
    #[Iterations(5)]
    public function benchHotListing(): void
    {
        $this->pages->threads('general', ThreadSort::Hot, 'member-3');
        $this->entityManager->clear();
    }

    #[Revs(20)]
    #[Iterations(5)]
    public function benchThreadByVotes(): void
    {
        $this->pages->page($this->busy, 'member-3', PostSort::Votes);
        $this->entityManager->clear();
    }

    #[Revs(100)]
    #[Iterations(5)]
    public function benchReply(): void
    {
        $this->replies->reply($this->busy, 'member-99', 'One more.');
        $this->entityManager->clear();
    }
}
