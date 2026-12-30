<?php

declare(strict_types=1);

namespace Phil\FormsAutosaveBundle\Tests\Unit\Infrastructure;

use Phil\FormsAutosaveBundle\Application\DraftKeys;
use Phil\FormsAutosaveBundle\Application\Drafts;
use Phil\FormsAutosaveBundle\Domain\Model\Draft;
use Phil\FormsAutosaveBundle\Domain\ValueObject\DraftContent;
use Phil\FormsAutosaveBundle\Domain\ValueObject\DraftKey;
use Phil\FormsAutosaveBundle\Infrastructure\Memory\InMemoryDraftStore;
use Phil\FormsAutosaveBundle\Infrastructure\Privacy\DataSubjectDraftOwner;
use Phil\FormsAutosaveBundle\Infrastructure\Privacy\DraftsPrivacy;
use Phil\FormsAutosaveBundle\Tests\Unit\Fixture\ContextSealer;
use Phil\PrivacyBundle\Application\Contract\CurrentDataSubject;
use Phil\PrivacyBundle\Domain\Retention\ErasureEffect;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(DraftsPrivacy::class)]
#[CoversClass(DataSubjectDraftOwner::class)]
final class DraftsPrivacyTest extends TestCase
{
    public function testThePersonsDraftsAreExportedThenErased(): void
    {
        $clock = new MockClock('2026-11-08 15:00:00 UTC');
        $store = new InMemoryDraftStore();
        $keys = new DraftKeys('secret');
        $drafts = new Drafts($store, new ContextSealer(), $keys, $clock, 60);
        $drafts->save('ada', DraftKey::of('abcdefghijklmnop'), null, DraftContent::of('v', ['title' => ['Hello']]));
        $drafts->save('bob', DraftKey::of('abcdefghijklmnop'), null, DraftContent::of('v', []));

        $store->insert(Draft::first($keys->owner('ada'), DraftKey::of('unreadable-draft'), 'moved|{}', $clock->now(), 120));
        $privacy = new DraftsPrivacy($drafts);
        $ada = DataSubject::fromString('ada');

        self::assertSame('forms_autosave', $privacy->module()->value);
        self::assertSame(['drafts' => [
            ['saved_at' => '2026-11-08T15:00:00+00:00', 'delete_after' => '2026-11-08T15:01:00+00:00', 'fields' => ['title' => ['Hello']]],
            ['saved_at' => '2026-11-08T15:00:00+00:00', 'delete_after' => '2026-11-08T15:02:00+00:00', 'unreadable' => true],
        ]], $privacy->export($ada));

        $report = $privacy->erase($ada);
        self::assertSame('forms_autosave', $report->module->value);
        self::assertSame(['phil_form_draft' => ErasureEffect::Deleted], $report->effects);
        self::assertSame([], $privacy->export($ada));
        self::assertCount(1, $drafts->ofUser('bob'));
        self::assertEquals($report, $privacy->erase($ada), 'an erasure can be replayed');
    }

    public function testTheOwnerIsTheIdentifierOfTheRequests(): void
    {
        $owner = static fn (?DataSubject $subject): ?string => new DataSubjectDraftOwner(new readonly class($subject) implements CurrentDataSubject {
            public function __construct(
                private ?DataSubject $subject,
            ) {
            }

            public function current(): ?DataSubject
            {
                return $this->subject;
            }
        })->current();

        self::assertSame('customer-7', $owner(DataSubject::fromString('customer-7')));
        self::assertNull($owner(null));
    }
}
