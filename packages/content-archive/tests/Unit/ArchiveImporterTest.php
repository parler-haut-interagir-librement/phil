<?php

declare(strict_types=1);

namespace Phil\ContentArchive\Tests\Unit;

use Override;
use Phil\ContentArchive\ArchiveImporter;
use Phil\ContentArchive\ArchivePreview;
use Phil\ContentArchive\ArchiveReader;
use Phil\ContentArchive\ArchiveWriter;
use Phil\ContentArchive\ChangeKind;
use Phil\ContentArchive\ContentModel;
use Phil\ContentArchive\ContentModels;
use Phil\ContentArchive\Contract\CurrentContentsInterface;
use Phil\ContentArchive\Contract\MatchPolicyInterface;
use Phil\ContentArchive\CurrentContent;
use Phil\ContentArchive\EditorialChanges;
use Phil\ContentArchive\Exception\InvalidConfiguration;
use Phil\ContentArchive\FieldChange;
use Phil\ContentArchive\Internal\MatchedIdentities;
use Phil\ContentArchive\Internal\RememberingSite;
use Phil\ContentArchive\Issue;
use Phil\ContentArchive\IssueCode;
use Phil\ContentArchive\Matches;
use Phil\ContentArchive\Outcome;
use Phil\ContentArchive\PreviewLine;
use Phil\ContentArchive\ReadArchive;
use Phil\ContentArchive\Tests\Unit\Fixture\MemorySite;
use Phil\ContentArchive\Tests\Unit\Fixture\Samples;
use Phil\ContentTransfer\Action;
use Phil\ContentTransfer\Contract\IdentityMapInterface;
use Phil\ContentTransfer\InMemoryIdentityMap;
use Phil\ContentTransfer\Item;
use Phil\ContentTransfer\ItemRef;
use Phil\ContentTransfer\RemainingLink;
use Phil\ContentTransfer\Rules;
use Phil\ContentTransfer\Step;
use Phil\ContentTransfer\Strategy;
use Phil\ContentTransfer\TransferPackage;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * An archive previewed then imported on another site, once and again.
 */
#[CoversClass(ArchiveImporter::class)]
#[CoversClass(ArchivePreview::class)]
#[CoversClass(PreviewLine::class)]
#[CoversClass(Outcome::class)]
#[CoversClass(Matches::class)]
#[CoversClass(MatchedIdentities::class)]
#[CoversClass(RememberingSite::class)]
#[CoversClass(CurrentContent::class)]
#[CoversClass(ReadArchive::class)]
final class ArchiveImporterTest extends TestCase
{
    private MemorySite $site;

    private InMemoryIdentityMap $identities;

    protected function setUp(): void
    {
        $this->site = new MemorySite();
        $this->identities = new InMemoryIdentityMap();
    }

    public function testAFirstImportCreatesEverything(): void
    {
        $archive = new ArchiveReader(Samples::models())->read(new ArchiveWriter(Samples::models())->write(Samples::package())->bytes);

        $preview = $this->importer()->preview($archive);

        self::assertSame([], $this->site->calls);
        self::assertSame(['page:42' => Outcome::Created, 'author:ana' => Outcome::Created, 'page:43' => Outcome::Created, 'media:plan' => Outcome::Created], $this->outcomes($preview));
        self::assertSame(['Les règles', 'Ana', 'Le combat', 'Plan'], array_map(static fn (PreviewLine $line): string => $line->title, $preview->lines));
        self::assertSame(4, $preview->count(Outcome::Created));
        self::assertSame(0, $preview->count(Outcome::Updated));
        self::assertSame([], $preview->remainingLinks);
        self::assertSame([], $preview->losingFormatting());

        $report = $this->importer()->import($preview);

        self::assertCount(4, $report->steps);
        self::assertStringContainsString('https://b.example/page/n43?x=1#top', $this->body('page:n42'));
        self::assertStringContainsString('https://b.example/media/nplan', $this->body('page:n43'));
    }

    public function testASecondImportLeavesAloneWhatDidNotChange(): void
    {
        $this->import($this->archive());
        $this->site->calls = [];

        $preview = $this->importer()->preview($this->archive());

        self::assertSame(['page:42' => Outcome::Unchanged, 'author:ana' => Outcome::Unchanged, 'page:43' => Outcome::Unchanged, 'media:plan' => Outcome::Updated], $this->outcomes($preview));
        self::assertSame('n42', $preview->line(Samples::ref('page:42'))?->targetId);
        self::assertNull($preview->line(Samples::ref('page:99')));

        $report = $this->importer()->import($preview);

        self::assertSame(['update media:nplan'], $this->site->calls);
        self::assertSame([Action::Keep, Action::Keep, Action::Keep, Action::Update], array_map(static fn (Step $step): Action => $step->action, $report->steps));
    }

    public function testACounterAloneChangesNothing(): void
    {
        $this->import($this->archive());

        self::assertSame(Outcome::Unchanged, $this->importer()->preview($this->archive([Samples::page('42', ['views' => 13]), Samples::combat(), Samples::picture(), Samples::author()]))->line(Samples::ref('page:42'))?->outcome);
    }

    public function testAnUpdateListsItsChanges(): void
    {
        $this->import($this->archive());

        $line = $this->importer()->preview($this->archive([Samples::page('42', ['title' => 'Autre', 'views' => 13]), Samples::combat(), Samples::picture(), Samples::author()]))->line(Samples::ref('page:42'));

        self::assertSame(Outcome::Updated, $line?->outcome);
        self::assertEquals([new FieldChange('title', ChangeKind::Changed, 'Les règles', 'Autre')], $line->changes);
    }

    public function testUnknownReferencesAlwaysUpdate(): void
    {
        $this->import($this->archive());
        $this->site->knowsReferences = false;

        $line = $this->importer()->preview($this->archive())->line(Samples::ref('page:42'));

        self::assertSame(Outcome::Updated, $line?->outcome);
        self::assertSame([], $line->changes);
    }

    public function testAnotherReferenceUpdates(): void
    {
        $this->import($this->archive());
        $page = Samples::page();
        $moved = new Item($page->ref, $page->fields, [Samples::ref('page:43')], $page->url);

        self::assertSame(Outcome::Updated, $this->importer()->preview($this->archive([$moved, Samples::combat(), Samples::picture()]))->line($page->ref)?->outcome);
    }

    public function testTheOrderAndTheRepetitionOfTheReferencesDoNotCount(): void
    {
        $this->import($this->archive());
        $this->site->records['page:n42']['references'] = ['page:n43', 'author:nana', 'page:n43'];

        self::assertSame(Outcome::Unchanged, $this->importer()->preview($this->archive())->line(Samples::ref('page:42'))?->outcome);
    }

    public function testAReferenceThatStaysUnresolvedIsNoReasonToUpdate(): void
    {
        $page = new Item(Samples::ref('page:42'), ['title' => 'T', 'body' => Samples::document('https://a.example/combat')], [Samples::ref('page:99'), Samples::ref('note:1'), Samples::ref('page:43')]);
        $archive = $this->archive([$page, new Item(Samples::ref('note:1'), ['title' => 'Sans adresse']), new Item(Samples::ref('page:43'), ['title' => 'Le combat'], [], 'https://a.example/combat')]);
        $this->import($archive);

        $preview = $this->importer()->preview($archive);

        self::assertSame(['page:42' => Outcome::Unchanged, 'page:99' => Outcome::Absent, 'note:1' => Outcome::Unchanged, 'page:43' => Outcome::Unchanged], $this->outcomes($preview));
    }

    public function testWithoutTheCurrentContentsEverythingIsUpdated(): void
    {
        $this->import($this->archive());

        $preview = new ArchiveImporter($this->site, $this->identities, Samples::models())->preview($this->archive());

        self::assertSame(4, $preview->count(Outcome::Updated));
        self::assertSame([], $preview->lines[0]->changes);
    }

    public function testAContentTheSiteDoesNotShowIsUpdated(): void
    {
        $this->import($this->archive());
        $hidden = new class implements CurrentContentsInterface {
            #[Override]
            public function current(string $kind, string $targetId): ?CurrentContent
            {
                return null;
            }
        };

        $preview = new ArchiveImporter($this->site, $this->identities, Samples::models(), $hidden)->preview($this->archive());

        self::assertSame(4, $preview->count(Outcome::Updated));
    }

    public function testAContentThatPointsToOneTheImportCreatesIsUpdatedOnce(): void
    {
        $page = Samples::page('42', ['body' => Samples::document('<a href="https://a.example/combat">x</a>')]);
        $alone = new Item($page->ref, $page->fields, [], $page->url);
        $root = new Item(Samples::ref('page:1'), ['title' => 'Racine'], [$alone->ref, Samples::ref('page:43')]);
        $this->import($this->archive([new Item($root->ref, $root->fields, [$alone->ref]), $alone]));
        self::assertStringContainsString('https://a.example/combat', $this->body('page:n42'));
        $archive = $this->archive([$root, $alone, new Item(Samples::ref('page:43'), ['title' => 'Combat'], [], 'https://a.example/combat')]);

        $preview = $this->importer()->preview($archive);

        self::assertSame(['page:1' => Outcome::Updated, 'page:42' => Outcome::Updated, 'page:43' => Outcome::Created], $this->outcomes($preview));
        self::assertSame([], $preview->line($alone->ref)?->changes);
        self::assertSame([], $preview->remainingLinks);

        $this->importer()->import($preview);

        self::assertStringContainsString('https://b.example/page/n43', $this->body('page:n42'));
        self::assertSame(3, $this->importer()->preview($archive)->count(Outcome::Unchanged));
    }

    public function testTheRemainingLinksOfWhatIsLeftAloneAreNotTold(): void
    {
        $item = static fn (string $id, string $title, string ...$references): Item => new Item(Samples::ref('page:'.$id), ['title' => $title, 'body' => Samples::document('https://a.example/absent-'.$id)], array_map(Samples::ref(...), array_values($references)));
        $first = $this->importer()->preview($this->archive([$item('1', 'Un', 'page:2'), $item('2', 'Deux')]));
        self::assertEquals([new RemainingLink(Samples::ref('page:1'), 'https://a.example/absent-1'), new RemainingLink(Samples::ref('page:2'), 'https://a.example/absent-2')], $first->remainingLinks);
        $this->importer()->import($first);

        $preview = $this->importer()->preview($this->archive([$item('1', 'Un', 'page:2'), $item('2', 'Autre')]));

        self::assertSame(['page:1' => Outcome::Unchanged, 'page:2' => Outcome::Updated], $this->outcomes($preview));
        self::assertEquals([new RemainingLink(Samples::ref('page:2'), 'https://a.example/absent-2')], $preview->remainingLinks);
        self::assertSame($preview->remainingLinks, $preview->plan?->remainingLinks);
    }

    public function testEachRuleHasItsOutcome(): void
    {
        $this->site->has('author', '7', ['handle' => 'ana']);
        $root = new Item(Samples::ref('page:1'), ['title' => 'Racine'], [Samples::ref('author:ana'), Samples::ref('author:bob'), Samples::ref('term:x'), Samples::ref('page:9')]);
        $archive = $this->archive([$root, Samples::author(), new Item(Samples::ref('author:bob'), ['name' => 'Bob', 'handle' => 'bob']), new Item(Samples::ref('term:x')), new Item(Samples::ref('page:seule'), ['title' => 'Seule'])]);
        $rules = Rules::defaults()->withKind('author', Strategy::Attach)->withKind('term', Strategy::Skip);

        $preview = $this->importer()->preview($archive, $rules);

        self::assertSame(['page:1' => Outcome::Created, 'author:ana' => Outcome::Linked, 'author:bob' => Outcome::Missing, 'term:x' => Outcome::Skipped, 'page:9' => Outcome::Absent, 'page:seule' => Outcome::Unreached], $this->outcomes($preview));
        self::assertSame('7', $preview->line(Samples::ref('author:ana'))?->targetId);
        self::assertSame([], $preview->line(Samples::ref('author:ana'))->pointedBy);
        self::assertEquals([$root->ref], $preview->line(Samples::ref('author:bob'))?->pointedBy);
        self::assertEquals([$root->ref], $preview->line(Samples::ref('page:9'))?->pointedBy);
        self::assertSame('', $preview->line(Samples::ref('page:9'))->title ?? null);
        self::assertSame('Seule', $preview->line(Samples::ref('page:seule'))?->title);
        self::assertSame(['author:bob', 'page:9'], array_map(static fn (PreviewLine $line): string => $line->ref->key(), $preview->having(Outcome::Missing, Outcome::Absent)));
    }

    public function testWhatTheRulesKeepIsKept(): void
    {
        $this->import($this->archive());

        $preview = $this->importer()->preview($this->archive(), Rules::defaults()->keepingExisting());

        self::assertSame(['page:42' => Outcome::Kept, 'page:43' => Outcome::Unreached, 'media:plan' => Outcome::Unreached, 'author:ana' => Outcome::Unreached], $this->outcomes($preview));
    }

    public function testAMatchIsRemembered(): void
    {
        $this->site->has('author', '7');
        $archive = $this->archive();
        $rules = Rules::defaults()->withKind('author', Strategy::Attach);
        self::assertSame(Outcome::Missing, $this->importer()->preview($archive, $rules)->line(Samples::ref('author:ana'))?->outcome);
        $matches = Matches::none()->with(Samples::ref('author:ana'), '7');

        $preview = $this->importer()->preview($archive, $rules, $matches);

        self::assertSame(Outcome::Linked, $preview->line(Samples::ref('author:ana'))?->outcome);
        self::assertNull($this->identities->targetOf('a.example', Samples::ref('author:ana')));

        $this->importer()->import($preview);

        self::assertSame(['author:7', 'page:n43'], $this->site->records['page:n42']['references']);
        self::assertSame([], $this->site->records['author:7']['fields']);
        self::assertSame('7', $this->importer()->preview($archive, $rules)->line(Samples::ref('author:ana'))?->targetId);
    }

    public function testAnItemTheArchiveDoesNotHoldIsMatched(): void
    {
        $this->site->has('page', '9');
        $archive = $this->archive([new Item(Samples::ref('page:1'), ['title' => 'T'], [Samples::ref('page:99')])]);

        $this->import($archive, Matches::none()->with(Samples::ref('page:99'), '9'));

        self::assertSame(['page:9'], $this->site->records['page:n1']['references']);
        self::assertSame(Outcome::Linked, $this->importer()->preview($archive)->line(Samples::ref('page:99'))?->outcome);
    }

    public function testAMatchedRootIsUpdatedAndRemembered(): void
    {
        $this->site->has('page', '5', ['title' => 'Vieux']);
        $archive = $this->archive([new Item(Samples::ref('page:1'), ['title' => 'Neuf'])]);

        $preview = $this->importer()->preview($archive, null, Matches::none()->with(Samples::ref('page:1'), '5'));

        self::assertSame(Outcome::Updated, $preview->lines[0]->outcome);
        $this->importer()->import($preview);
        self::assertSame(['update page:5'], $this->site->calls);
        self::assertSame('Neuf', $this->site->records['page:5']['fields']['title']);
        self::assertSame(Outcome::Unchanged, $this->importer()->preview($archive)->lines[0]->outcome);
        self::assertSame('5', $this->importer()->preview($archive)->lines[0]->targetId);
    }

    public function testAMatchedRootIsNotRememberedWhenTheSiteRefusesIt(): void
    {
        $this->site->has('page', '5', ['title' => 'Vieux']);
        $archive = $this->archive([new Item(Samples::ref('page:1'), ['title' => 'Neuf'])]);
        $this->site->failsAfter = 0;

        try {
            $this->import($archive, Matches::none()->with(Samples::ref('page:1'), '5'));
            self::fail('The site takes everything.');
        } catch (RuntimeException) {
            self::assertNull($this->identities->targetOf('a.example', Samples::ref('page:1')));
        }
    }

    public function testAMatchedRootIsRememberedEvenWhenTheImportStopsAfterIt(): void
    {
        $this->site->has('page', '5', ['title' => 'Vieux']);
        $this->site->has('page', '6', ['title' => 'Ancien']);

        $package = Samples::package([new Item(Samples::ref('page:1'), ['title' => 'Un']), new Item(Samples::ref('page:2'), ['title' => 'Deux'])]);
        $archive = new ReadArchive(new TransferPackage($package->origin, $package->exportedAt, [Samples::ref('page:1'), Samples::ref('page:2')], $package->items()), []);
        $this->site->failsAfter = 1;

        try {
            $this->import($archive, Matches::none()->with(Samples::ref('page:1'), '5')->with(Samples::ref('page:2'), '6'));
            self::fail('The site takes everything.');
        } catch (RuntimeException) {
            self::assertSame('5', $this->identities->targetOf('a.example', Samples::ref('page:1')));
            self::assertNull($this->identities->targetOf('a.example', Samples::ref('page:2')));
        }
    }

    public function testAMatchedRootThatIsTheSameIsRemembered(): void
    {
        $this->site->has('page', '5', ['title' => 'Neuf']);
        $archive = $this->archive([new Item(Samples::ref('page:1'), ['title' => 'Neuf'])]);

        $this->import($archive, Matches::none()->with(Samples::ref('page:1'), '5'));

        self::assertSame([], $this->site->calls);
        self::assertSame('5', $this->identities->targetOf('a.example', Samples::ref('page:1')));
    }

    #[DataProvider('matchedTitles')]
    public function testAMatchedRootIsRememberedOnce(string $title): void
    {
        $this->site->has('page', '5', ['title' => 'Vieux']);
        $identities = $this->createMock(IdentityMapInterface::class);
        $identities->expects(self::once())->method('remember')->with('a.example', Samples::ref('page:1'), '5');
        $importer = new ArchiveImporter($this->site, $identities, Samples::models(), $this->site);

        $importer->import($importer->preview($this->archive([new Item(Samples::ref('page:1'), ['title' => $title])]), null, Matches::none()->with(Samples::ref('page:1'), '5')));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function matchedTitles(): iterable
    {
        yield 'updated' => ['Neuf'];
        yield 'already the same' => ['Vieux'];
    }

    public function testOnlyWhatIsMatchedIsRememberedAgain(): void
    {
        $this->site->has('page', '5', ['title' => 'Vieux']);
        $identities = $this->createMock(IdentityMapInterface::class);
        $identities->method('targetOf')->willReturn('5');
        $identities->expects(self::never())->method('remember');
        $importer = new ArchiveImporter($this->site, $identities, Samples::models(), $this->site);

        foreach (['Neuf', 'Neuf'] as $title) {
            $importer->import($importer->preview($this->archive([new Item(Samples::ref('page:1'), ['title' => $title])])));
        }

        self::assertSame(['update page:5'], $this->site->calls);
    }

    /**
     * @param list<string> $allowed
     */
    #[DataProvider('refusedMatches')]
    public function testAMatchThePolicyRefuses(string $ref, array $allowed): void
    {
        $this->site->has('page', '5', ['title' => 'Vieux']);
        $this->site->has('author', '7');

        $policy = new class($allowed) implements MatchPolicyInterface {
            /**
             * @param list<string> $allowed
             */
            public function __construct(public array $allowed)
            {
            }

            #[Override]
            public function canMatch(string $kind, string $targetId): bool
            {
                return \in_array($kind.':'.$targetId, $this->allowed, true);
            }
        };
        $importer = new ArchiveImporter($this->site, $this->identities, Samples::models(), $this->site, matchPolicy: $policy);
        $matches = Matches::none()->with(Samples::ref('page:42'), '5')->with(Samples::ref('author:ana'), '7');
        $refused = InvalidConfiguration::because(\sprintf('The match of "%s" with a record of the target site is refused.', $ref));

        try {
            $importer->preview($this->archive(), null, $matches);
            self::fail('The match is accepted.');
        } catch (InvalidConfiguration $invalidConfiguration) {
            self::assertSame($refused->getMessage(), $invalidConfiguration->getMessage());
        }

        $policy->allowed = ['page:5', 'author:7'];
        $preview = $importer->preview($this->archive(), null, $matches);
        $policy->allowed = $allowed;

        try {
            $importer->import($preview);
            self::fail('The match is accepted.');
        } catch (InvalidConfiguration $invalidConfiguration) {
            self::assertSame($refused->getMessage(), $invalidConfiguration->getMessage());
        }

        self::assertSame([], $this->site->calls);
        self::assertNull($this->identities->targetOf('a.example', Samples::ref('page:42')));
        self::assertNull($this->identities->targetOf('a.example', Samples::ref('author:ana')));
        $policy->allowed = ['page:5', 'author:7'];
        $importer->import($preview);
        self::assertSame('5', $this->identities->targetOf('a.example', Samples::ref('page:42')));
        self::assertSame('7', $this->identities->targetOf('a.example', Samples::ref('author:ana')));
    }

    /**
     * @return iterable<string, array{string, list<string>}>
     */
    public static function refusedMatches(): iterable
    {
        yield 'a root' => ['page:42', ['author:7']];
        yield 'an item attached' => ['author:ana', ['page:5']];
    }

    public function testAMatchThePolicyRefusesDoesNotSayWhetherTheRecordExists(): void
    {
        $policy = self::createStub(MatchPolicyInterface::class);
        $policy->method('canMatch')->willReturn(false);
        $this->expectExceptionObject(InvalidConfiguration::because('The match of "author:ana" with a record of the target site is refused.'));

        new ArchiveImporter($this->site, $this->identities, matchPolicy: $policy)->preview($this->archive(), null, Matches::none()->with(Samples::ref('author:ana'), '7'));
    }

    public function testAMatchWithARecordThatDoesNotExist(): void
    {
        $this->expectExceptionObject(InvalidConfiguration::because('The target site has no record "7" to match with "author:ana".'));

        $this->importer()->preview($this->archive(), null, Matches::none()->with(Samples::ref('author:ana'), '7'));
    }

    public function testMatchesAreImmutableAndChecked(): void
    {
        $none = Matches::none();
        $one = $none->with(Samples::ref('author:ana'), '7')->with(Samples::ref('author:bob'), '8')->with(Samples::ref('author:ana'), '9');

        self::assertSame([], $none->refs());
        self::assertSame(['author:ana', 'author:bob'], array_map(static fn (ItemRef $ref): string => $ref->key(), $one->refs()));
        self::assertSame('9', $one->targetOf(Samples::ref('author:ana')));
        self::assertNull($one->targetOf(Samples::ref('author:eve')));
        $this->expectException(InvalidConfiguration::class);
        $this->expectExceptionMessageIsOrContains('The identifier of an item is');

        $none->with(Samples::ref('author:ana'), "7\u{0}");
    }

    public function testAMatchComesBeforeWhatIsRemembered(): void
    {
        $this->site->has('author', '7');
        $this->site->has('author', '8');

        $this->identities->remember('a.example', Samples::ref('author:ana'), '7');
        $archive = $this->archive();

        $preview = $this->importer()->preview($archive, null, Matches::none()->with(Samples::ref('author:ana'), '8'));

        self::assertSame('8', $preview->line(Samples::ref('author:ana'))?->targetId);
        $this->importer()->import($preview);
        self::assertSame('8', $this->identities->targetOf('a.example', Samples::ref('author:ana')));
    }

    public function testTwoAuthorsMatchedWithOneRecord(): void
    {
        $this->site->has('author', '7');
        $archive = $this->archive([new Item(Samples::ref('page:1'), ['title' => 'T'], [Samples::ref('term:z'), Samples::ref('author:bob'), Samples::ref('author:ana')]), new Item(Samples::ref('term:z'), ['title' => 'Z'])]);
        $this->import($archive, Matches::none()->with(Samples::ref('author:ana'), '7')->with(Samples::ref('author:bob'), '7'));

        self::assertSame(Outcome::Unchanged, $this->importer()->preview($archive)->line(Samples::ref('page:1'))?->outcome);
    }

    public function testATargetSiteWithoutAddress(): void
    {
        $this->site->hasAddresses = false;
        $this->import($this->archive());

        self::assertSame(Outcome::Unchanged, $this->importer()->preview($this->archive())->line(Samples::ref('page:42'))?->outcome);
    }

    public function testTheChangesOfAnApplication(): void
    {
        $this->import($this->archive());
        $changes = new EditorialChanges(new ContentModels(new ContentModel('page', parent: 'parent')));
        $importer = new ArchiveImporter($this->site, $this->identities, Samples::models(), $this->site, $changes);

        $line = $importer->preview($this->archive([Samples::page('42', ['views' => 13]), Samples::combat(), Samples::picture(), Samples::author()]))->line(Samples::ref('page:42'));

        self::assertEquals([new FieldChange('views', ChangeKind::Changed, 12, 13)], $line->changes ?? null);
    }

    public function testAnIdentityIsForgottenThroughTheMatches(): void
    {
        $this->identities->remember('a.example', Samples::ref('page:1'), '1');
        $matched = new MatchedIdentities($this->identities, Matches::none()->with(Samples::ref('page:2'), '2'));

        self::assertSame('1', $matched->targetOf('a.example', Samples::ref('page:1')));
        self::assertSame('2', $matched->targetOf('a.example', Samples::ref('page:2')));
        $matched->remember('a.example', Samples::ref('page:3'), '3');
        $matched->forget('a.example', Samples::ref('page:1'));
        self::assertNull($this->identities->targetOf('a.example', Samples::ref('page:1')));
        self::assertSame('3', $this->identities->targetOf('a.example', Samples::ref('page:3')));
    }

    public function testAnItemInErrorStaysOut(): void
    {
        $archive = $this->archive([Samples::page(), Samples::combat(), Samples::picture(), Samples::author()], ['page:43', 'author:ana']);

        $preview = $this->importer()->preview($archive);

        self::assertSame(['page:42' => Outcome::Created, 'author:ana' => Outcome::Invalid, 'page:43' => Outcome::Invalid, 'media:plan' => Outcome::Unreached], $this->outcomes($preview));
        self::assertCount(1, $preview->line(Samples::ref('page:43'))->issues ?? []);
        self::assertEquals([Samples::ref('page:42')], $preview->line(Samples::ref('page:43'))->pointedBy ?? []);
        self::assertSame('Le combat', $preview->line(Samples::ref('page:43'))->title ?? null);
        $this->importer()->import($preview);
        self::assertSame(['create page:n42'], $this->site->calls);
    }

    public function testAMediaPointedToKeepsItsBytesBesideAnItemInError(): void
    {
        $root = new Item(Samples::ref('page:1'), ['title' => 'T'], [Samples::ref('media:plan'), Samples::ref('author:ana')]);

        $preview = $this->importer()->preview($this->archive([$root, Samples::picture(), Samples::author()], ['author:ana']));

        self::assertSame(['page:1' => Outcome::Created, 'media:plan' => Outcome::Created, 'author:ana' => Outcome::Invalid], $this->outcomes($preview));
        self::assertSame([Samples::PICTURE], array_values($preview->plan?->package->media() ?? []));
    }

    public function testAMediaInErrorStaysOutWithItsBytes(): void
    {
        $preview = $this->importer()->preview($this->archive([Samples::combat(), Samples::picture()], ['media:plan']));

        self::assertSame(['page:43' => Outcome::Created, 'media:plan' => Outcome::Invalid], $this->outcomes($preview));
        self::assertSame([], $preview->plan?->package->media());
    }

    public function testARootInErrorStaysOutAndTheOtherComesIn(): void
    {
        $one = new Item(Samples::ref('page:1'), ['title' => 'Un']);
        $two = new Item(Samples::ref('page:2'), ['title' => 'Deux']);
        $package = Samples::package([$one, $two]);
        $archive = new ReadArchive(new TransferPackage($package->origin, $package->exportedAt, [$one->ref, $two->ref], [$one, $two]), [new Issue($one->ref, IssueCode::InvalidField, 'Non.')]);

        self::assertSame(['page:2' => Outcome::Created, 'page:1' => Outcome::Invalid], $this->outcomes($this->importer()->preview($archive)));
    }

    public function testTheItemsUnderAnItemInErrorAreHeldAtAnyDepth(): void
    {
        $page = static fn (string $id, ?string $parent, string ...$links): Item => new Item(Samples::ref('page:'.$id), ['title' => 'P'.$id] + (null === $parent ? [] : ['parent' => $parent]), array_map(Samples::ref(...), array_values($links)));
        $items = [
            $page('5', '4'),
            $page('1', null, 'page:3'),
            $page('2', '1'),
            $page('3', '2'),
            $page('4', '3'),
            $page('6', '1'),
            $page('7', null),
            $page('8', '7'),
        ];
        $package = Samples::package($items);
        $roots = array_map(static fn (Item $item): ItemRef => $item->ref, $items);
        $archive = new ReadArchive(
            new TransferPackage($package->origin, $package->exportedAt, $roots, $items),
            array_map(static fn (string $key): Issue => new Issue(Samples::ref($key), IssueCode::InvalidField, 'Non.'), ['page:2', 'page:4']),
        );

        $preview = $this->importer()->preview($archive);
        $outcomes = $this->outcomes($preview);
        ksort($outcomes);

        self::assertSame([
            'page:1' => Outcome::Created,
            'page:2' => Outcome::Invalid,
            'page:3' => Outcome::Held,
            'page:4' => Outcome::Invalid,
            'page:5' => Outcome::Held,
            'page:6' => Outcome::Created,
            'page:7' => Outcome::Created,
            'page:8' => Outcome::Created,
        ], $outcomes);
        self::assertEquals(
            ['page:2', 'page:4', null, null],
            array_map(static fn (string $key): ?string => $preview->line(Samples::ref($key))?->heldBy?->key(), ['page:3', 'page:5', 'page:4', 'page:1']),
        );
        self::assertEquals([Samples::ref('page:1')], $preview->line(Samples::ref('page:3'))->pointedBy ?? []);

        $this->importer()->import($preview);
        $created = $this->site->calls;
        sort($created);
        self::assertCount(4, $created);
        self::assertSame([], array_filter($created, static fn (string $call): bool => 1 === preg_match('/n[2345]$/', $call)));
    }

    public function testNothingIsImportedWhenEveryRootIsInErrorOrUnderOne(): void
    {
        $parent = new Item(Samples::ref('page:1'), ['title' => 'Un']);
        $child = new Item(Samples::ref('page:2'), ['title' => 'Deux', 'parent' => '1']);
        $package = Samples::package([$parent, $child]);
        $preview = $this->importer()->preview(new ReadArchive(new TransferPackage($package->origin, $package->exportedAt, [$parent->ref, $child->ref], [$parent, $child]), [new Issue($parent->ref, IssueCode::InvalidField, 'Non.')]));

        self::assertNull($preview->plan);
        self::assertSame(['page:1' => Outcome::Invalid, 'page:2' => Outcome::Held], $this->outcomes($preview));
        self::assertEquals($parent->ref, $preview->line($child->ref)?->heldBy);
        self::assertNull($preview->line($parent->ref)?->heldBy);
    }

    public function testNothingIsImportedWhenEveryRootIsInError(): void
    {
        $preview = $this->importer()->preview($this->archive(blocked: ['page:42']));

        self::assertNull($preview->plan);
        self::assertSame([], $preview->remainingLinks);
        self::assertCount(1, $preview->lines[0]->issues);
        self::assertSame(['page:42' => Outcome::Invalid, 'page:43' => Outcome::Held, 'media:plan' => Outcome::Unreached, 'author:ana' => Outcome::Unreached], $this->outcomes($preview));

        $report = $this->importer()->import($preview);

        self::assertSame([[], []], [$report->steps, $report->remainingLinks]);
        self::assertSame([], $this->site->calls);
    }

    public function testAnImportThatStopsHalfwayCarriesOn(): void
    {
        $this->site->failsAfter = 2;

        try {
            $this->import($this->archive());
            self::fail('The site takes everything.');
        } catch (RuntimeException $runtimeException) {
            self::assertSame('The disk is full.', $runtimeException->getMessage());
        }

        self::assertCount(2, $this->site->calls);
        $this->site->failsAfter = null;
        $this->import($this->archive());

        self::assertCount(4, $this->site->records);
        self::assertSame(3, $this->importer()->preview($this->archive())->count(Outcome::Unchanged));
    }

    public function testAnItemWithAnIssueThatDoesNotBlockIsImported(): void
    {
        $archive = new ReadArchive(Samples::package(), [
            new Issue(Samples::ref('page:42'), IssueCode::ReadFromMarkdown, 'Lu.'),
            new Issue(Samples::ref('page:43'), IssueCode::Simplified, 'Simplifié.', 'inline.u'),
            new Issue(Samples::ref('page:43'), IssueCode::UnresolvedLink, 'Absent.'),
        ]);

        $preview = $this->importer()->preview($archive);

        self::assertSame(4, $preview->count(Outcome::Created));
        self::assertSame(['page:43'], array_map(static fn (PreviewLine $line): string => $line->ref->key(), $preview->losingFormatting()));
        $this->importer()->import($preview);
        self::assertSame([], $this->importer()->preview($archive)->losingFormatting());
    }

    public function testEachActionHasItsOutcome(): void
    {
        self::assertSame(
            [Outcome::Created, Outcome::Updated, Outcome::Kept, Outcome::Linked, Outcome::Skipped, Outcome::Missing, Outcome::Absent],
            array_map(Outcome::of(...), [Action::Create, Action::Update, Action::Keep, Action::Link, Action::Skip, Action::Missing, Action::Unresolved]),
        );
    }

    private function importer(): ArchiveImporter
    {
        return new ArchiveImporter($this->site, $this->identities, Samples::models(), $this->site);
    }

    private function import(ReadArchive $archive, ?Matches $matches = null): void
    {
        $this->importer()->import($this->importer()->preview($archive, null, $matches));
    }

    private function body(string $key): string
    {
        return json_encode($this->site->records[$key]['fields']['body'] ?? null, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES);
    }

    /**
     * @param list<Item>   $items
     * @param list<string> $blocked
     */
    private function archive(array $items = [], array $blocked = []): ReadArchive
    {
        return new ReadArchive(Samples::package($items), array_map(static fn (string $key): Issue => new Issue(Samples::ref($key), IssueCode::InvalidField, 'Non.'), $blocked));
    }

    /**
     * @return array<string, Outcome>
     */
    private function outcomes(ArchivePreview $preview): array
    {
        $outcomes = [];

        foreach ($preview->lines as $line) {
            $outcomes[$line->ref->key()] = $line->outcome;
        }

        return $outcomes;
    }
}
