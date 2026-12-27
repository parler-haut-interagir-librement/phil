<?php

declare(strict_types=1);

namespace Phil\TranslationUi\Tests\Unit\Application;

use Phil\TranslationMemory\LanguageTag;
use Phil\TranslationUi\Application\DocumentReader;
use Phil\TranslationUi\Domain\Enum\Standing;
use Phil\TranslationUi\Domain\ValueObject\SegmentView;
use Phil\TranslationUi\Tests\Unit\Fixture\Documents;
use Phil\TranslationUi\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(DocumentReader::class)]
final class DocumentReaderTest extends TestCase
{
    public function testAContentNobodyPreparedIsReadWithoutStoringAnything(): void
    {
        $world = new World();
        $reading = $world->read($world->page('Hello', 'World'), 'fr');

        self::assertSame([[0, 'Hello', Standing::Missing, 'en', 'Hello', false], [1, 'World', Standing::Missing, 'en', 'World', false]], array_map(static fn (SegmentView $view): array => [$view->position, $view->segment->source, $view->standing, $view->servedIn->value, $view->servedText, $view->isMachine], $reading->views));
        self::assertSame([], $world->translations->records('page:1', LanguageTag::of('fr')));
    }

    public function testACanadianReadsTheFrenchOfFrance(): void
    {
        $world = new World();
        $page = $world->page('Hello', 'World', 'Bye');
        $world->translate($page, 'fr', 'Bonjour');
        $world->suggest($page, 'fr', 'Monde', 'p2/text');
        $world->translate($page, 'fr-CA', 'Salut', 'p3/text');

        $views = $world->read($page, 'fr-CA')->views;

        self::assertSame(['fr', 'en', 'fr-CA'], array_map(static fn (SegmentView $view): string => $view->servedIn->value, $views));
        self::assertSame(['Bonjour', 'World', 'Salut'], array_map(static fn (SegmentView $view): string => $view->servedText, $views));
        self::assertSame([true, true, false], array_map(static fn (SegmentView $view): bool => $view->isFallback(), $views));

        $rewritten = $world->rewrite($page, Documents::page('Hello!', 'World', 'Bye'));
        self::assertSame('en', $world->view($rewritten, 'fr-CA')->servedIn->value, 'a parent written for another source is not served');
        self::assertSame(Standing::Stale, $world->view($rewritten, 'fr')->standing);
    }

    public function testThreeLanguagesInARow(): void
    {
        $world = new World(variants: ['zh-Hant-TW', 'zh-Hant']);
        $page = $world->page('Hello', 'World', 'Bye');
        $world->translate($page, 'zh', '你好');
        $world->translate($page, 'zh', '世界', 'p2/text');
        $world->translate($page, 'zh-Hant', '妳好');

        self::assertSame(['zh-Hant', 'zh', 'en'], array_map(static fn (SegmentView $view): string => $view->servedIn->value, $world->read($page, 'zh-Hant-TW')->views));
    }

    /**
     * What a `fr-CA` reader sees of a French content is its source, in French, not an inherited translation.
     */
    public function testTheParentThatIsTheSource(): void
    {
        $world = new World();
        $page = $world->documents->add('page:1', Documents::page('Bonjour'), 'fr');
        $view = $world->view($page, 'fr-CA');

        self::assertSame(['fr', 'Bonjour'], [$view->servedIn->value, $view->servedText]);
    }

    public function testATextThatMovedKeepsItsTranslation(): void
    {
        $world = new World();
        $page = $world->page('Hello', 'World');
        $world->translate($page, 'fr', 'Bonjour');
        $moved = $world->rewrite($page, Documents::page('New', 'Hello'));

        self::assertSame('Bonjour', $world->view($moved, 'fr', 'p2/text')->segment->target);
        self::assertSame(Standing::Missing, $world->view($moved, 'fr')->standing);
    }

    public function testTheFlagsAndTheMachineAreRead(): void
    {
        $world = new World();
        $page = $world->page('Hello');
        $world->translate($page, 'fr', 'Hello');
        $world->translations->dismiss('page:1', LanguageTag::of('fr'), 'p1/text', 'same');
        self::assertSame(Standing::Kept, $world->view($page, 'fr')->standing);
        self::assertFalse($world->view($page, 'fr')->isMachine);

        $record = $world->record('page:1', 'fr');
        $record->attribute(null, null, true);

        $world->segments->save($record);
        self::assertTrue($world->view($page, 'fr')->isMachine);
    }
}
