<?php

declare(strict_types=1);

namespace Phil\ContentBundle\Tests\Functional;

use Closure;
use Phil\ContentBundle\Application\ContentManager;
use Phil\ContentBundle\Application\Editing\DraftRevisions;
use Phil\ContentBundle\Application\Editing\WorkingCopies;
use Phil\ContentBundle\Domain\Exception\DraftChanged;
use Phil\ContentBundle\Domain\ValueObject\ContentReference;
use Phil\ContentBundle\Infrastructure\Doctrine\DoctrineContentRootRepository;
use Phil\ContentBundle\Infrastructure\Doctrine\DoctrineDimensionContentRepository;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Process\PhpExecutableFinder;
use Symfony\Component\Process\Process;

/**
 * Two requests on one draft, on the database: the revision is compared with what the store holds, under a lock. The
 * test of the lock needs a server that has row locks (`PHIL_CONTENT_TEST_DATABASE_URL`).
 */
#[CoversClass(ContentManager::class)]
#[CoversClass(DraftRevisions::class)]
#[CoversClass(DoctrineContentRootRepository::class)]
#[CoversClass(DoctrineDimensionContentRepository::class)]
final class TwoEditorsTest extends FunctionalTestCase
{
    /**
     * @return iterable<string, array{Closure(ContentManager, WorkingCopies, ContentReference, string): void}>
     */
    public static function writes(): iterable
    {
        yield 'edit' => [static fn (ContentManager $contents, WorkingCopies $copies, ContentReference $news, string $revision) => $contents->edit($news, 'fr', ['excerptTitle' => 'Late'], $revision)];
        yield 'edit and publish' => [static fn (ContentManager $contents, WorkingCopies $copies, ContentReference $news, string $revision) => $contents->editAndPublish($news, 'fr', ['excerptTitle' => 'Late'], revision: $revision)];
        yield 'publish' => [static fn (ContentManager $contents, WorkingCopies $copies, ContentReference $news, string $revision) => $contents->publish($news, 'fr', revision: $revision)];
        yield 'remove the draft' => [static fn (ContentManager $contents, WorkingCopies $copies, ContentReference $news, string $revision) => $contents->removeDraft($news, 'fr', $revision)];
        yield 'apply a named draft' => [static fn (ContentManager $contents, WorkingCopies $copies, ContentReference $news, string $revision) => $copies->applyNamed($news, 'fr', 'Late', $revision)];
        yield 'apply an autosave' => [static fn (ContentManager $contents, WorkingCopies $copies, ContentReference $news, string $revision) => $copies->applyAutosave($news, 'fr', 'bob', $revision)];
    }

    /**
     * @param Closure(ContentManager, WorkingCopies, ContentReference, string): void $write
     */
    #[DataProvider('writes')]
    public function testADraftAlreadyLoadedIsComparedWithTheStoredOne(Closure $write): void
    {
        $news = $this->news();
        $revision = $this->contents()->draftRevision($news, 'fr');
        $this->entityManager()->getConnection()->executeStatement("UPDATE test_news_dimension SET excerpt_title = 'Saved meanwhile' WHERE locale_key = 'fr' AND version = 2");

        $this->assertRefused($write, $news, $revision);
    }

    /**
     * @param Closure(ContentManager, WorkingCopies, ContentReference, string): void $write
     */
    #[DataProvider('writes')]
    public function testAWriteWaitsForTheOneUnderWayThenIsRefused(Closure $write): void
    {
        $url = getenv('PHIL_CONTENT_TEST_DATABASE_URL');

        if (!\is_string($url) || '' === $url || str_starts_with($url, 'sqlite')) {
            self::markTestSkipped('Set PHIL_CONTENT_TEST_DATABASE_URL to a server that locks rows.');
        }

        $news = $this->news();
        $revision = $this->contents()->draftRevision($news, 'fr');
        $this->entityManager()->clear();
        $php = new PhpExecutableFinder()->find(false);
        self::assertIsString($php);
        $other = new Process([$php, __DIR__.'/App/other_editor.php', $url]);
        $other->start();
        $other->waitUntil(static fn (string $type, string $output): bool => "held\n" === $output);

        $this->assertRefused($write, $news, $revision);
        self::assertSame(0, $other->wait(), $other->getErrorOutput());
    }

    public function testTheRevisionSaysWhetherTheDraftSaysTheSame(): void
    {
        $news = $this->news();
        $revision = $this->contents()->draftRevision($news, 'fr');

        $this->contents()->edit($news, 'fr', ['excerptTitle' => 'Changes'], $revision);
        self::assertSame($revision, $this->contents()->draftRevision($news, 'fr'), 'Saving the same text changes nothing.');

        $this->contents()->publish($news, 'fr', revision: $revision);
        $this->contents()->edit($news, 'fr', [], $revision);
        $this->entityManager()->clear();
        self::assertSame($revision, $this->contents()->draftRevision($news, 'fr'), 'Neither does publishing it, nor the next version.');

        $this->contents()->edit($news, 'fr', ['seoNoIndex' => true]);
        self::assertNotSame($revision, $this->contents()->draftRevision($news, 'fr'));
        self::assertNotSame($revision, $this->contents()->draftRevision($news, 'en'));
    }

    public function testTheValuesOfATemplateKeepTheirRevisionInTheStore(): void
    {
        $news = $this->contents()->create('news', 'fr', ['slug' => 'modele', 'templateKey' => 'news', 'templateData' => ['zone' => ['b' => 1, 'a' => [3, 1.0]], 'alpha' => 'É']]);
        $revision = $this->contents()->draftRevision($news, 'fr');
        $this->entityManager()->clear();

        self::assertSame($revision, $this->contents()->draftRevision($news, 'fr'), 'MySQL gives the keys of an object back in another order.');
        $this->contents()->publish($news, 'fr', revision: $revision);
        self::assertSame('published', $this->contents()->status($news)[0]->place);
    }

    /**
     * Published once, then changed: version 2 is a draft, with a named draft and an autosave of bob beside it.
     */
    private function news(): ContentReference
    {
        $news = $this->contents()->create('news', 'fr', ['slug' => 'equipe', 'excerptTitle' => 'Online']);
        $this->contents()->publish($news, 'fr');
        $this->contents()->edit($news, 'fr', ['excerptTitle' => 'Changes']);
        $this->service(WorkingCopies::class)->saveNamed($news, 'fr', 'Late', 'bob', ['excerptTitle' => 'Late']);
        $this->service(WorkingCopies::class)->autosave($news, 'fr', 'bob', ['excerptTitle' => 'Late']);

        return $news;
    }

    /**
     * @param Closure(ContentManager, WorkingCopies, ContentReference, string): void $write
     */
    private function assertRefused(Closure $write, ContentReference $news, string $revision): void
    {
        try {
            $write($this->contents(), $this->service(WorkingCopies::class), $news, $revision);
            self::fail('The write was not refused.');
        } catch (DraftChanged $draftChanged) {
            self::assertSame(\sprintf('The draft of "%s" in the locale "fr" changed since it was read: read it again first.', $news->toString()), $draftChanged->getMessage());
        }

        $this->entityManager()->clear();
        self::assertSame('Saved meanwhile', $this->contents()->draft($news, 'fr')['excerptTitle']);
        self::assertSame('Online', $this->contents()->live($news, 'fr')['excerptTitle']);
        self::assertNotNull($this->service(WorkingCopies::class)->autosaved($news, 'fr', 'bob'));
    }
}
