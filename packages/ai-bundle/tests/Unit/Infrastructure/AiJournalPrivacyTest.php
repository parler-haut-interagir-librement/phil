<?php

declare(strict_types=1);

namespace Phil\AiBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Override;
use Phil\AiBundle\Application\Quota;
use Phil\AiBundle\Domain\Journal\Decision;
use Phil\AiBundle\Domain\Journal\JournalTotals;
use Phil\AiBundle\Domain\Journal\KeySource;
use Phil\AiBundle\Domain\Journal\Output;
use Phil\AiBundle\Domain\Model\JournalEntry;
use Phil\AiBundle\Domain\Repository\JournalRepository;
use Phil\AiBundle\Domain\ValueObject\Cost;
use Phil\AiBundle\Domain\ValueObject\Subject;
use Phil\AiBundle\Domain\ValueObject\TaskKind;
use Phil\AiBundle\Domain\ValueObject\Tokens;
use Phil\AiBundle\Infrastructure\Memory\InMemoryJournalRepository;
use Phil\AiBundle\Infrastructure\Privacy\AiJournalPrivacy;
use Phil\PrivacyBundle\Domain\Retention\ErasureEffect;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use Phil\UsageMeter\InMemoryUsageStore;
use Phil\UsageMeter\Limit;
use Phil\UsageMeter\Meter;
use Phil\UsageMeter\Meters;
use Phil\UsageMeter\Period\CalendarPeriod;
use Phil\UsageMeter\UsageMeter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(AiJournalPrivacy::class)]
final class AiJournalPrivacyTest extends TestCase
{
    public function testTheExportListsEachTaskWithoutContent(): void
    {
        $journal = new InMemoryJournalRepository();
        $kind = TaskKind::fromString('draft.rewrite');
        $decided = JournalEntry::succeeded('t-1', $kind, Subject::fromString('member-1'), 'main', 'model-a', KeySource::User, new Tokens(12, 5), new Cost(111, 'USD'), new DateTimeImmutable('1970-01-01 00:00:00 UTC'), 250);
        $decided->decide(Decision::Edited, new DateTimeImmutable('2026-11-06 10:05:00 UTC'));

        $journal->save($decided);
        $journal->save(JournalEntry::failed('t-2', TaskKind::fromString('cover.draw'), Subject::fromString('member-1'), 'images', 'model-b', KeySource::Application, 'USD', new DateTimeImmutable('9999-12-31 23:59:58 UTC'), 30, Output::Image));
        $journal->save(JournalEntry::failed('t-3', $kind, Subject::fromString('member-2'), 'main', 'model-a', KeySource::Application, 'USD', new DateTimeImmutable('2026-11-06 10:00:00 UTC'), 30));

        $privacy = new AiJournalPrivacy($journal);

        self::assertSame('ai', $privacy->module()->value);
        self::assertSame(['tasks' => [
            [
                'id' => 't-1', 'kind' => 'draft.rewrite', 'output' => 'text', 'platform' => 'main', 'model' => 'model-a', 'key' => 'user', 'outcome' => 'succeeded',
                'input_tokens' => 12, 'output_tokens' => 5, 'cost_micros' => 111, 'currency' => 'USD', 'started_at' => '1970-01-01T00:00:00+00:00', 'duration_ms' => 250,
                'decision' => 'edited', 'decided_at' => '2026-11-06T10:05:00+00:00',
            ],
            [
                'id' => 't-2', 'kind' => 'cover.draw', 'output' => 'image', 'platform' => 'images', 'model' => 'model-b', 'key' => 'application', 'outcome' => 'failed',
                'input_tokens' => 0, 'output_tokens' => 0, 'cost_micros' => 0, 'currency' => 'USD', 'started_at' => '9999-12-31T23:59:58+00:00', 'duration_ms' => 30,
                'decision' => 'pending', 'decided_at' => null,
            ],
        ]], $privacy->export(DataSubject::fromString('member-1')));
        self::assertSame([], $privacy->export(DataSubject::fromString('member-3')));
    }

    public function testAnEntryHandedOutForAnotherSubjectIsNeverExported(): void
    {
        $entry = static fn (string $id, string $subject): JournalEntry => JournalEntry::failed($id, TaskKind::fromString('k'), Subject::fromString($subject), 'main', 'm', KeySource::Application, 'USD', new DateTimeImmutable('2026-11-06 10:00:00 UTC'), 30);
        $folding = new readonly class([$entry('t-1', 'Member-1'), $entry('t-2', 'member-1')]) implements JournalRepository {
            /**
             * @param list<JournalEntry> $entries
             */
            public function __construct(private array $entries)
            {
            }

            #[Override]
            public function get(string $id): ?JournalEntry
            {
                return null;
            }

            #[Override]
            public function save(JournalEntry $entry): void
            {
            }

            #[Override]
            public function finish(JournalEntry $entry): bool
            {
                return false;
            }

            #[Override]
            public function ofSubject(Subject $subject, DateTimeImmutable $from, DateTimeImmutable $before): array
            {
                return $this->entries;
            }

            #[Override]
            public function totals(Subject $subject, DateTimeImmutable $from, DateTimeImmutable $before): JournalTotals
            {
                return JournalTotals::of();
            }

            #[Override]
            public function eraseSubject(Subject $subject): int
            {
                return 0;
            }
        };

        $tasks = new AiJournalPrivacy($folding)->export(DataSubject::fromString('member-1'))['tasks'] ?? [];

        self::assertIsArray($tasks);
        self::assertSame([0], array_keys($tasks));
        self::assertIsArray($tasks[0]);
        self::assertSame('t-2', $tasks[0]['id']);
    }

    public function testTheCountersOfTheCurrentWindowsAreExportedAndKeptUntilTheyEnd(): void
    {
        $clock = new MockClock('2026-11-06 10:00:00 UTC');
        $meter = new UsageMeter(new Meters(new Meter('ai_tokens', CalendarPeriod::month(), Limit::of(100)), new Meter('ai_tasks', CalendarPeriod::month(), Limit::of(10)), new Meter('ai_ceiling', CalendarPeriod::month(), Limit::of(100))), new InMemoryUsageStore(), $clock);
        $privacy = new AiJournalPrivacy(new InMemoryJournalRepository(), new Quota($meter, 'ai_tokens', 'ai_tasks', ceilingMeter: 'ai_ceiling'));
        $member = DataSubject::fromString('member-1');
        self::assertSame([], $privacy->export($member));

        $meter->record('member-1', 'ai_tasks', 3);

        $quotas = [['meter' => 'ai_tasks', 'used' => 3, 'from' => '2026-11-01T00:00:00+00:00', 'until' => '2026-12-01T00:00:00+00:00']];
        self::assertSame(['quotas' => $quotas], $privacy->export($member));
        self::assertSame([JournalEntry::TABLE => ErasureEffect::Deleted, AiJournalPrivacy::COUNTERS => ErasureEffect::AwaitsExpiry], $privacy->erase($member)->effects);
        self::assertSame(['quotas' => $quotas], $privacy->export($member), 'An account that stays open does not get its quota back.');

        $clock->modify('2026-12-01 00:00:00');
        $privacy->erase($member);

        self::assertSame(0, $meter->purge(), 'The erasure took the counters of the window that ended.');
        self::assertSame([JournalEntry::TABLE => ErasureEffect::Deleted], new AiJournalPrivacy(new InMemoryJournalRepository(), new Quota($meter, ceilingMeter: 'ai_ceiling'))->erase($member)->effects, 'The ceiling of the application names no one.');
    }

    public function testTheErasureDeletesTheSubjectsEntriesAndCanBeReplayed(): void
    {
        $journal = new InMemoryJournalRepository();
        $journal->save(JournalEntry::failed('t-1', TaskKind::fromString('k'), Subject::fromString('member-1'), 'main', 'm', KeySource::Application, 'USD', new DateTimeImmutable('2026-11-06 10:00:00 UTC'), 30));
        $journal->save(JournalEntry::failed('t-2', TaskKind::fromString('k'), Subject::fromString('member-2'), 'main', 'm', KeySource::Application, 'USD', new DateTimeImmutable('2026-11-06 10:00:00 UTC'), 30));

        $privacy = new AiJournalPrivacy($journal);

        foreach ([1, 2] as $run) {
            $report = $privacy->erase(DataSubject::fromString('member-1'));

            self::assertSame(['ai', [JournalEntry::TABLE => ErasureEffect::Deleted]], [$report->module->value, $report->effects], \sprintf('Run %d', $run));
        }

        self::assertSame([null, 't-2'], [$journal->get('t-1'), $journal->get('t-2')?->id()]);
    }
}
