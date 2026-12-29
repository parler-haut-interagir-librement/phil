<?php

declare(strict_types=1);

namespace Phil\ContentBundle\Tests\Unit\Application\Editing;

use Closure;
use Override;
use Phil\ContentBundle\Application\ContentManager;
use Phil\ContentBundle\Application\Editing\DraftRevisions;
use Phil\ContentBundle\Application\Pipeline\ContentNormalizer;
use Phil\ContentBundle\Application\Pipeline\Normalizer;
use Phil\ContentBundle\Domain\Content\ContentRoot;
use Phil\ContentBundle\Domain\Content\DimensionContent;
use Phil\ContentBundle\Domain\Exception\DraftChanged;
use Phil\ContentBundle\Domain\ValueObject\ContentReference;
use Phil\ContentBundle\Tests\Unit\Fixture\InMemoryContents;
use Phil\LocaleDimensions\Locale;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(DraftRevisions::class)]
#[CoversClass(DraftChanged::class)]
#[CoversClass(ContentManager::class)]
final class DraftRevisionsTest extends TestCase
{
    private InMemoryContents $contents;

    private ContentManager $manager;

    #[Override]
    protected function setUp(): void
    {
        $this->contents = new InMemoryContents();
        $this->manager = $this->contents->manager;
    }

    public function testARevisionFollowsWhatPublishingWouldPutOnline(): void
    {
        $news = $this->manager->create('example', 'fr', ['templateKey' => 'news', 'excerptTitle' => 'Un']);
        $first = $this->manager->draftRevision($news, 'fr');
        self::assertMatchesRegularExpression('/^[0-9a-f]{64}$/D', $first);
        self::assertSame($first, $this->manager->draftRevision($news, Locale::fromString('fr')));

        $this->manager->publish($news, 'fr');
        self::assertSame($first, $this->manager->draftRevision($news, 'fr'), 'Neither the place nor the date counts.');
        $this->manager->edit($news, 'fr', ['excerptTitle' => 'Un']);
        self::assertSame($first, $this->manager->draftRevision($news, 'fr'), 'Nor the version.');

        $this->manager->edit($news, 'fr', ['excerptTitle' => 'Deux']);
        self::assertNotSame($first, $this->manager->draftRevision($news, 'fr'));

        $this->manager->edit($news, 'fr', ['excerptTitle' => 'Un']);
        self::assertSame($first, $this->manager->draftRevision($news, 'fr'));
        $this->manager->edit($news, 'en', ['templateKey' => 'other']);
        self::assertNotSame($first, $this->manager->draftRevision($news, 'fr'), 'A value the locales share counts in each.');
    }

    public function testALocaleOrAContentWithoutDraftHasARevisionToo(): void
    {
        $news = $this->manager->create('example', 'fr', ['excerptTitle' => 'Un']);
        $none = $this->manager->draftRevision($news, 'en');

        $this->manager->edit($news, 'en', ['excerptTitle' => 'One'], $none);

        $this->expectException(DraftChanged::class);
        $this->expectExceptionMessageIs('The draft of "example:1" in the locale "en" changed since it was read: read it again first.');
        $this->manager->edit($news, 'en', ['excerptTitle' => 'Uno'], $none);
    }

    public function testTheOrderOfTheKeysAndTheCompiledHtmlDoNotCountButTheOrderOfAListDoes(): void
    {
        $revision = $this->revisionOf(['data' => ['b' => ['d' => 1, 'c' => 2], 'a' => [3, 4]], 'bodyHtml' => '<p>1</p>', 'title' => 'É']);

        self::assertSame($revision, $this->revisionOf(['title' => 'É', 'bodyHtml' => '<p>2</p>', 'data' => ['a' => [3, 4], 'b' => ['c' => 2, 'd' => 1]]]));
        self::assertNotSame($revision, $this->revisionOf(['title' => 'É', 'data' => ['a' => [4, 3], 'b' => ['c' => 2, 'd' => 1]]]));
        self::assertNotSame($this->revisionOf(['title' => "a\xFF"]), $this->revisionOf(['title' => 'a']), 'What is not UTF-8 has a revision.');
    }

    /**
     * @return iterable<string, array{Closure(ContentManager, ContentReference, string): void}>
     */
    public static function writes(): iterable
    {
        yield 'edit' => [static fn (ContentManager $manager, ContentReference $news, string $revision) => $manager->edit($news, 'fr', ['excerptTitle' => 'Trois'], $revision)];
        yield 'edit and publish' => [static fn (ContentManager $manager, ContentReference $news, string $revision) => $manager->editAndPublish($news, 'fr', ['excerptTitle' => 'Trois'], revision: $revision)];
        yield 'publish' => [static fn (ContentManager $manager, ContentReference $news, string $revision) => $manager->publish($news, 'fr', revision: $revision)];
        yield 'remove the draft' => [static fn (ContentManager $manager, ContentReference $news, string $revision) => $manager->removeDraft($news, 'fr', $revision)];
    }

    /**
     * @param Closure(ContentManager, ContentReference, string): void $write
     */
    #[DataProvider('writes')]
    public function testAWriteFromAnotherRevisionIsRefusedOnceTheStoredRowsAreReadAgain(Closure $write): void
    {
        $news = $this->manager->create('example', 'fr', ['excerptTitle' => 'Un']);
        $this->manager->publish($news, 'fr');
        $this->manager->edit($news, 'fr', ['excerptTitle' => 'Deux']);

        $revision = $this->manager->draftRevision($news, 'fr');
        $this->manager->edit($news, 'fr', ['excerptTitle' => 'Deux et demi']);
        $locked = \count($this->contents->roots->locked);

        foreach ([$revision, ''] as $stale) {
            $this->contents->rows->refreshed = [];

            try {
                $write($this->manager, $news, $stale);
                self::fail('The write was not refused.');
            } catch (DraftChanged) {
                self::assertSame(['*/draft/2', 'fr/draft/2'], $this->contents->rows->refreshed);
            }
        }

        self::assertCount($locked + 2, $this->contents->roots->locked);
        self::assertSame(['Deux et demi', 'draft'], [$this->manager->draft($news, 'fr')['excerptTitle'], $this->manager->status($news)[0]->place]);

        $write($this->manager, $news, $this->manager->draftRevision($news, 'fr'));
        self::assertContains($this->manager->draft($news, 'fr')['excerptTitle'], ['Un', 'Trois', 'Deux et demi']);
    }

    public function testTheStoredRevisionCountsWhatTheTransactionHasNotWrittenYet(): void
    {
        $news = $this->manager->create('example', 'fr', ['excerptTitle' => 'Un']);
        $root = $this->contents->roots->find($news);
        self::assertInstanceOf(ContentRoot::class, $root);
        $english = Locale::fromString('en');

        $this->contents->editor->edit($root, $news, $english, ['excerptTitle' => 'One']);
        $stored = $this->contents->revisions->stored($root, $english);

        $this->contents->transaction->flush();
        self::assertSame($this->manager->draftRevision($news, 'en'), $stored);
    }

    public function testEveryWriteHoldsTheRoot(): void
    {
        $news = $this->manager->create('example', 'fr', ['excerptTitle' => 'Un']);
        $root = $this->contents->roots->find($news);
        self::assertInstanceOf(ContentRoot::class, $root);
        self::assertSame([], $this->contents->roots->locked, 'Nobody else knows a content being created.');

        $this->manager->editAndPublish($news, 'fr', ['excerptTitle' => 'Deux']);
        self::assertSame('Deux', $this->manager->live($news, 'fr')['excerptTitle']);
        $this->manager->unpublish($news, 'fr');
        $this->manager->delete($news);

        self::assertSame([$root, $root, $root], $this->contents->roots->locked);
        self::assertSame([], $this->contents->rows->refreshed, 'Without a revision, nothing is compared.');
    }

    /**
     * @param array<string, mixed> $values
     */
    private function revisionOf(array $values): string
    {
        $normalizer = new readonly class($values) implements Normalizer {
            /**
             * @param array<string, mixed> $values
             */
            public function __construct(private array $values)
            {
            }

            #[Override]
            public function normalize(DimensionContent $content): array
            {
                return $this->values;
            }
        };
        $contents = new InMemoryContents();
        $root = $contents->roots->find($contents->manager->create('example', 'fr'));
        self::assertInstanceOf(ContentRoot::class, $root);

        return new DraftRevisions($contents->versions, $contents->rows, new ContentNormalizer([$normalizer]), $contents->transaction)->of($root, Locale::fromString('fr'));
    }
}
