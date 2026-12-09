<?php

declare(strict_types=1);

namespace Phil\ContentTransfer\Tests\Unit;

use DateTimeImmutable;
use Phil\ContentTransfer\Action;
use Phil\ContentTransfer\Exception\InvalidTransfer;
use Phil\ContentTransfer\Importer;
use Phil\ContentTransfer\InMemoryIdentityMap;
use Phil\ContentTransfer\Item;
use Phil\ContentTransfer\ItemRef;
use Phil\ContentTransfer\Planner;
use Phil\ContentTransfer\RemainingLink;
use Phil\ContentTransfer\Rules;
use Phil\ContentTransfer\Step;
use Phil\ContentTransfer\Strategy;
use Phil\ContentTransfer\Tests\Unit\Fixture\MemoryTargetSite;
use Phil\ContentTransfer\Tests\Unit\Fixture\Samples;
use Phil\ContentTransfer\TransferPackage;
use Phil\ContentTransfer\TransferPlan;
use Phil\ContentTransfer\TransferReport;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Planner::class)]
#[CoversClass(Importer::class)]
#[CoversClass(TransferPlan::class)]
#[CoversClass(TransferReport::class)]
#[CoversClass(RemainingLink::class)]
final class TransferTest extends TestCase
{
    private MemoryTargetSite $target;

    private InMemoryIdentityMap $identities;

    protected function setUp(): void
    {
        $this->target = new MemoryTargetSite();
        $this->identities = new InMemoryIdentityMap();
    }

    private function plan(?Rules $rules = null, ?TransferPackage $package = null): TransferPlan
    {
        return new Planner($this->target, $this->identities)->plan($package ?? Samples::package(), $rules);
    }

    private function apply(TransferPlan $plan): TransferReport
    {
        return new Importer($this->target, $this->identities)->apply($plan);
    }

    /**
     * @param list<Step> $steps
     *
     * @return list<string>
     */
    private function lines(array $steps): array
    {
        return array_map(static fn (Step $step): string => $step->ref->key().' '.$step->action->value.(null === $step->targetId ? '' : ' '.$step->targetId), $steps);
    }

    /**
     * @param list<RemainingLink> $links
     *
     * @return list<string>
     */
    private function remaining(array $links): array
    {
        return array_map(static fn (RemainingLink $link): string => $link->in->key().' '.$link->address, $links);
    }

    public function testTheFirstTransferPreviewsEveryItemAsCreated(): void
    {
        $plan = $this->plan();

        self::assertSame(['page:1 create', 'media:plan create', 'author:ana create', 'page:2 create'], $this->lines($plan->steps));
        self::assertSame(['page:1 https://site.example/p/9'], $this->remaining($plan->remainingLinks));
        self::assertSame(4, $plan->count(Action::Create));
        self::assertSame(0, $plan->count(Action::Update));
        self::assertSame(Action::Create, $plan->step(new ItemRef('author', 'ana'))?->action);
        self::assertNull($plan->step(new ItemRef('author', 'bob')));
        self::assertSame([], $this->target->calls);
    }

    public function testTheImportCreatesThePointedToFirstThenUpdatesWhatChanged(): void
    {
        $report = $this->apply($this->plan());

        self::assertSame(['create page:2', 'create author:ana', 'create media:plan', 'create page:1', 'update t1'], $this->target->calls);
        self::assertSame(['page:1 create t4', 'media:plan create t3', 'author:ana create t2', 'page:2 create t1'], $this->lines($report->steps));
        self::assertSame(['page:1 https://site.example/p/9'], $this->remaining($report->remainingLinks));
        self::assertSame(4, $report->count(Action::Create));
        self::assertSame('t3', $report->targetOf(new ItemRef('media', 'plan')));
        self::assertNull($report->targetOf(new ItemRef('media', 'other')));

        $page = $this->target->record('page', 't4');
        self::assertNotNull($page);
        self::assertSame([
            'title' => 'Le donjon',
            'body' => '<img src="https://target.example/media/t3"> Voir https://target.example/page/t1 et https://site.example/p/9.',
        ], $page->fields);
        self::assertSame(['media:plan' => 't3', 'author:ana' => 't2', 'page:2' => 't1'], $page->references);
        self::assertNull($page->bytes);
        self::assertSame(Samples::PICTURE, $this->target->record('media', 't3')?->bytes);
        self::assertSame(['title' => 'La crypte', 'body' => 'Retour : https://target.example/page/t4'], $this->target->record('page', 't1')?->fields);
        self::assertSame(['page:1' => 't4'], $this->target->record('page', 't1')->references);

        foreach (['page:1' => 't4', 'media:plan' => 't3', 'author:ana' => 't2', 'page:2' => 't1'] as $key => $id) {
            self::assertSame($id, $this->identities->targetOf('site.example', ItemRef::fromKey($key)));
        }
    }

    public function testASecondTransferUpdatesInsteadOfCopyingTwice(): void
    {
        $this->apply($this->plan());
        $this->target->calls = [];
        $plan = $this->plan();

        self::assertSame(['page:1 update t4', 'media:plan update t3', 'author:ana update t2', 'page:2 update t1'], $this->lines($plan->steps));
        self::assertSame(['page:1 https://site.example/p/9'], $this->remaining($plan->remainingLinks));

        $report = $this->apply($plan);
        self::assertSame(['update t4', 'update t3', 'update t2', 'update t1'], $this->target->calls);
        self::assertSame(['page:1 update t4', 'media:plan update t3', 'author:ana update t2', 'page:2 update t1'], $this->lines($report->steps));
        self::assertSame(4, $report->count(Action::Update));
        self::assertSame('<img src="https://target.example/media/t3"> Voir https://target.example/page/t1 et https://site.example/p/9.', $this->target->record('page', 't4')?->fields['body']);
    }

    public function testItemsReceivedBeforeCanBeKept(): void
    {
        $this->apply($this->plan());
        $this->target->calls = [];
        $this->identities->forget('site.example', new ItemRef('page', '2'));
        $plan = $this->plan(Rules::defaults()->keepingExisting());

        self::assertSame(['page:1 keep t4'], $this->lines($plan->steps));
        self::assertSame([], $plan->remainingLinks);
        self::assertSame(['page:1 keep t4'], $this->lines($this->apply($plan)->steps));
        self::assertSame([], $this->target->calls);
    }

    public function testAnItemDeletedOnTheTargetIsCreatedAgain(): void
    {
        $this->identities->remember('site.example', new ItemRef('page', '1'), 'old');
        $plan = $this->plan();

        self::assertSame('page:1 create', $this->lines($plan->steps)[0]);
        $this->apply($plan);
        self::assertSame('t4', $this->identities->targetOf('site.example', new ItemRef('page', '1')));
    }

    public function testAuthorsAreAttachedToThoseTheTargetHas(): void
    {
        $this->target->has('author', 'u9', 'ana');
        $plan = $this->plan(Rules::defaults()->withKind('author', Strategy::Attach));

        self::assertSame(['page:1 create', 'media:plan create', 'author:ana link u9', 'page:2 create'], $this->lines($plan->steps));

        $report = $this->apply($plan);
        self::assertSame(['create page:2', 'create media:plan', 'create page:1', 'update t1'], $this->target->calls);
        self::assertSame('author:ana link u9', $this->lines($report->steps)[2]);
        self::assertSame('u9', $this->target->record('page', 't3')?->references['author:ana']);
        self::assertSame('u9', $this->identities->targetOf('site.example', new ItemRef('author', 'ana')));

        // The next time, the identity map attaches it, even if the target site no longer finds it by its handle.
        $other = new MemoryTargetSite();
        $other->has('author', 'u9');
        self::assertSame('author:ana link u9', $this->lines(new Planner($other, $this->identities)->plan(Samples::package(), Rules::defaults()->withKind('author', Strategy::Attach))->steps)[2]);
    }

    public function testTheIdentityMapWinsOverWhatTheTargetFinds(): void
    {
        $this->target->has('author', 'u7', 'ana');
        $this->target->has('author', 'u9');

        $this->identities->remember('site.example', new ItemRef('author', 'ana'), 'u9');

        self::assertSame('author:ana link u9', $this->lines($this->plan(Rules::defaults()->withKind('author', Strategy::Attach))->steps)[2]);
    }

    public function testAnItemIsWrittenAgainWhenOnlyItsReferencesChanged(): void
    {
        $package = new TransferPackage(Samples::origin(), new DateTimeImmutable('2026-12-05T10:00:00+00:00'), [new ItemRef('page', '1')], [
            new Item(new ItemRef('page', '1'), ['title' => 'Un'], [new ItemRef('page', '2')]),
            new Item(new ItemRef('page', '2'), ['title' => 'Deux'], [new ItemRef('page', '1')]),
        ]);
        $this->apply($this->plan(null, $package));

        self::assertSame(['create page:2', 'create page:1', 'update t1'], $this->target->calls);
        self::assertSame(['page:1' => 't2'], $this->target->record('page', 't1')?->references);
    }

    public function testAnItemIsWrittenAgainWhenOnlyItsLinksChanged(): void
    {
        $package = new TransferPackage(Samples::origin(), new DateTimeImmutable('2026-12-05T10:00:00+00:00'), [new ItemRef('page', '1')], [
            new Item(new ItemRef('page', '1'), [], [new ItemRef('page', '3'), new ItemRef('page', '2')]),
            new Item(new ItemRef('page', '2'), ['body' => 'https://site.example/p/3']),
            new Item(new ItemRef('page', '3'), [], [], 'https://site.example/p/3'),
        ]);
        $this->apply($this->plan(null, $package));

        self::assertSame(['create page:2', 'create page:3', 'create page:1', 'update t1'], $this->target->calls);
        self::assertSame(['body' => 'https://target.example/page/t2'], $this->target->record('page', 't1')?->fields);
    }

    public function testAnAuthorTheTargetDoesNotHaveIsMissingOrCopied(): void
    {
        $plan = $this->plan(Rules::defaults()->withKind('author', Strategy::Attach));
        self::assertSame(['page:1 create', 'media:plan create', 'author:ana missing', 'page:2 create'], $this->lines($plan->steps));

        $report = $this->apply($plan);
        self::assertSame('author:ana missing', $this->lines($report->steps)[2]);
        self::assertNull($report->targetOf(new ItemRef('author', 'ana')));
        self::assertSame(['media:plan' => 't2', 'author:ana' => null, 'page:2' => 't1'], $this->target->record('page', 't3')?->references);

        $copied = new Planner(new MemoryTargetSite(), new InMemoryIdentityMap())->plan(Samples::package(), Rules::defaults()->withKind('author', Strategy::AttachOrCopy));
        self::assertSame('author:ana create', $this->lines($copied->steps)[2]);
    }

    public function testAnItemFoundWithAMalformedIdentifierIsRefused(): void
    {
        $site = new MemoryTargetSite();
        $site->has('author', "u\n9", 'ana');

        $this->expectException(InvalidTransfer::class);

        new Planner($site, $this->identities)->plan(Samples::package(), Rules::defaults()->withKind('author', Strategy::Attach));
    }

    public function testAnIdentifierCreatedMalformedIsRefused(): void
    {
        $this->expectException(InvalidTransfer::class);

        new Importer(new MemoryTargetSite([], ''), $this->identities)->apply($this->plan());
    }

    public function testSkippedItemsAreNotFollowedAndTheirLinksAreReported(): void
    {
        $plan = $this->plan(Rules::defaults()->withKind('media', Strategy::Skip)->withItem(new ItemRef('page', '2'), Strategy::Skip));

        self::assertSame(['page:1 create', 'media:plan skip', 'author:ana create', 'page:2 skip'], $this->lines($plan->steps));
        self::assertSame(['page:1 https://site.example/media/plan.png', 'page:1 https://site.example/p/2', 'page:1 https://site.example/p/9'], $this->remaining($plan->remainingLinks));

        $report = $this->apply($plan);
        self::assertSame(['create author:ana', 'create page:1'], $this->target->calls);
        self::assertSame(['page:1 create t2', 'media:plan skip', 'author:ana create t1', 'page:2 skip'], $this->lines($report->steps));
        self::assertSame($this->remaining($plan->remainingLinks), $this->remaining($report->remainingLinks));
        self::assertSame(2, $report->count(Action::Create));
        self::assertSame(2, $report->count(Action::Skip));
    }

    public function testTheRootsAreAlwaysCopied(): void
    {
        $plan = $this->plan(Rules::defaults(Strategy::Skip)->withItem(new ItemRef('page', '1'), Strategy::Attach));

        self::assertSame(['page:1 create', 'media:plan skip', 'author:ana skip', 'page:2 skip'], $this->lines($plan->steps));
    }

    public function testAReferenceThePackageDoesNotHoldIsLinkedIfReceivedBeforeElseUnresolved(): void
    {
        $package = new TransferPackage(Samples::origin(), new DateTimeImmutable('2026-12-05T10:00:00+00:00'), [new ItemRef('page', '1')], [
            new Item(new ItemRef('page', '1'), ['body' => 'https://site.example/p/7'], [new ItemRef('page', '7'), new ItemRef('page', '8')], 'https://site.example/p/1'),
        ]);
        $this->identities->remember('site.example', new ItemRef('page', '7'), 'p7');
        $this->target->has('page', 'p7');
        $plan = $this->plan(null, $package);

        self::assertSame(['page:1 create', 'page:7 link p7', 'page:8 unresolved'], $this->lines($plan->steps));
        self::assertSame(['page:1 https://site.example/p/7'], $this->remaining($plan->remainingLinks));

        $report = $this->apply($plan);
        self::assertSame(['page:7' => 'p7', 'page:8' => null], $this->target->record('page', 't1')?->references);
        self::assertSame(['create page:1'], $this->target->calls);
        self::assertSame(['page:1 create t1', 'page:7 link p7', 'page:8 unresolved'], $this->lines($report->steps));
    }

    public function testATargetWithoutAnAddressLeavesTheLinksAsWritten(): void
    {
        $this->target = new MemoryTargetSite(['media']);
        $plan = $this->plan();

        self::assertSame(['page:1 https://site.example/p/9'], $this->remaining($plan->remainingLinks));
        self::assertSame(['page:1 https://site.example/media/plan.png', 'page:1 https://site.example/p/9'], $this->remaining($this->apply($plan)->remainingLinks));
    }

    public function testAnUpdatedItemPointsToTheAddressOfAnItemKept(): void
    {
        $this->apply($this->plan());
        $this->target->calls = [];
        $plan = $this->plan(Rules::defaults()->withKind('media', Strategy::Attach));

        self::assertSame(['page:1 update t4', 'media:plan link t3', 'author:ana update t2', 'page:2 update t1'], $this->lines($plan->steps));
        $this->apply($plan);
        self::assertSame(['update t4', 'update t2', 'update t1'], $this->target->calls);
        $body = $this->target->record('page', 't4')?->fields['body'];
        self::assertIsString($body);
        self::assertStringContainsString('https://target.example/media/t3', $body);
    }

    public function testAPlanWritingAnItemItsPackageDoesNotHoldIsRefused(): void
    {
        $plan = new TransferPlan(Samples::package(), [new Step(new ItemRef('page', 'x'), Action::Create)], []);

        $this->expectException(InvalidTransfer::class);
        $this->expectExceptionMessageIsOrContains('The plan writes the item "page:x", which its package does not hold.');

        $this->apply($plan);
    }

    public function testAnUpdateStepOfAHandBuiltPlanIsCarriedOut(): void
    {
        $plan = new TransferPlan(Samples::package(), [new Step(new ItemRef('author', 'ana'), Action::Update, 'a1'), new Step(new ItemRef('media', 'plan'), Action::Skip, 'ignored')], []);
        $report = $this->apply($plan);

        self::assertSame(['update a1'], $this->target->calls);
        self::assertSame(['author:ana update a1', 'media:plan skip ignored'], $this->lines($report->steps));
        self::assertNull($this->identities->targetOf('site.example', new ItemRef('media', 'plan')));
        self::assertNull($this->identities->targetOf('site.example', new ItemRef('author', 'ana')));
    }
}
