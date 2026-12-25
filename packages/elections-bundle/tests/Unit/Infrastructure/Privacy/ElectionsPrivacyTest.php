<?php

declare(strict_types=1);

namespace Phil\ElectionsBundle\Tests\Unit\Infrastructure\Privacy;

use DateTimeImmutable;
use Phil\ElectionsBundle\Application\ElectionMaintenance;
use Phil\ElectionsBundle\Domain\Enum\DecisionKind;
use Phil\ElectionsBundle\Domain\Exception\InvalidElection;
use Phil\ElectionsBundle\Domain\Identifier;
use Phil\ElectionsBundle\Domain\Model\Candidacy;
use Phil\ElectionsBundle\Domain\Model\Election;
use Phil\ElectionsBundle\Domain\Repository\ElectionRepository;
use Phil\ElectionsBundle\Domain\ValueObject\Decision;
use Phil\ElectionsBundle\Infrastructure\Privacy\ElectionsPrivacy;
use Phil\ElectionsBundle\Tests\Unit\Fixture\World;
use Phil\PrivacyBundle\Domain\Retention\ErasureEffect;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ElectionsPrivacy::class)]
#[CoversClass(ElectionMaintenance::class)]
final class ElectionsPrivacyTest extends TestCase
{
    public function testACandidateIsExportedThenErasedAndTheReportStaysTheSame(): void
    {
        $world = new World();
        $election = $world->nominating();
        $ann = $world->candidacies->stand('ann', $election->id(), 'Ann', 'My statement.');
        $world->candidacies->answer('ann', $ann->id(), [1 => 'Two.']);
        $bob = $world->candidacies->stand('bob', $election->id(), 'Bob');

        $privacy = new ElectionsPrivacy($world->maintenance);
        $subject = DataSubject::fromString('ann');

        self::assertSame('elections', $privacy->module()->value);
        self::assertSame(['candidacies' => [[
            'election' => 'Moderators 2027',
            'name' => 'Ann',
            'statement' => 'My statement.',
            'answers' => [['question' => 'How many hours a week?', 'answer' => 'Two.']],
            'state' => 'standing',
            'reason' => null,
            'created_at' => '2026-12-05T00:00:00+00:00',
            'updated_at' => '2026-12-05T00:00:00+00:00',
        ]]], $privacy->export($subject));

        $report = $privacy->erase($subject);

        self::assertSame([
            'phil_elections_elections.created_by' => ErasureEffect::Pseudonymised,
            'phil_elections_candidacies' => ErasureEffect::Pseudonymised,
            'phil_elections_decisions.actor' => ErasureEffect::Pseudonymised,
        ], $report->effects);
        self::assertSame([], $privacy->export($subject));
        self::assertSame('bob', $world->store->candidacy($bob->id())?->member());
        self::assertEquals($report, $privacy->erase($subject));
    }

    public function testAManagerIsGivenTheirElectionsAndTheirDecisionsWithoutTheCandidate(): void
    {
        $world = new World();
        $election = $world->nominating();
        $candidacy = $world->candidacies->stand('ann', $election->id(), 'Ann');
        $world->candidacies->disqualify('mod', $candidacy->id(), 'Not a member.');

        $privacy = new ElectionsPrivacy($world->maintenance);

        self::assertSame(['decisions' => [[
            'election' => 'Moderators 2027',
            'kind' => 'disqualified',
            'role' => 'manager',
            'note' => 'Not a member.',
            'decided_at' => '2026-12-05T00:00:00+00:00',
        ]]], $privacy->export(DataSubject::fromString('mod')));
        self::assertSame([
            'elections' => [[
                'scope' => 'forum',
                'title' => 'Moderators 2027',
                'description' => 'Two seats to fill.',
                'questions' => ['Why do you stand?', 'How many hours a week?'],
                'phase' => 'nominations',
                'created_at' => '2026-12-04T10:00:00+00:00',
            ]],
            'decisions' => [
                ['election' => 'Moderators 2027', 'kind' => 'created', 'role' => 'manager', 'note' => null, 'decided_at' => '2026-12-04T10:00:00+00:00'],
                ['election' => 'Moderators 2027', 'kind' => 'announced', 'role' => 'manager', 'note' => null, 'decided_at' => '2026-12-04T10:00:00+00:00'],
            ],
        ], $privacy->export(DataSubject::fromString('boss')));
    }

    public function testEveryPageIsExported(): void
    {
        $world = new World();

        for ($i = 0; $i <= Identifier::MAX_PAGE; ++$i) {
            $world->store->insert(new Election(\sprintf('01JDRZ%020d', $i), 'forum', 'Moderators '.$i, null, 2, World::schedule(), [], true, 'ann', new DateTimeImmutable('2026-12-04 10:00:00 UTC')));
        }

        self::assertSame(
            array_map(static fn (int $i): string => 'Moderators '.$i, range(0, Identifier::MAX_PAGE)),
            array_column($world->maintenance->export('ann')['elections'], 'title'),
        );
    }

    public function testAnElectionDeletedMeanwhileIsNotNamed(): void
    {
        $at = new DateTimeImmutable('2026-12-05 10:00:00 UTC');
        $candidacy = new Candidacy('01JDRZ0000000000000000001A', '01JDRZ0000000000000000000A', 'ann', 'Ann', null, $at);
        $candidacy->answer(['Why?'], 1, $at);

        $store = self::createStub(ElectionRepository::class);
        $store->method('find')->willReturn(null);
        $store->method('createdBy')->willReturn([]);
        $store->method('candidaciesOf')->willReturnCallback(static fn (string $member, int $limit, ?string $after): array => null === $after ? [$candidacy] : []);
        $store->method('decidedBy')->willReturnCallback(static fn (string $member, int $limit, ?string $after): array => null === $after ? ['01JDRZ0000000000000000000A'] : []);
        $store->method('decisions')->willReturn([Decision::byManager(DecisionKind::Created, 'ann', $at)]);

        $export = new World($store)->maintenance->export('ann');

        self::assertNull($export['candidacies'][0]['election']);
        self::assertSame([['question' => null, 'answer' => 'Why?']], $export['candidacies'][0]['answers']);
        self::assertNull($export['decisions'][0]['election']);
    }

    public function testASubjectThatCannotBeAMemberHasNothingHere(): void
    {
        $privacy = new ElectionsPrivacy(new World()->maintenance);
        $address = DataSubject::fromString('ann@example.org');

        self::assertSame([], $privacy->export($address));
        self::assertSame('elections', $privacy->erase($address)->module->value);
    }

    public function testAStandInThatIsNotAMemberIsNotReportedAsAnErasure(): void
    {
        $privacy = new ElectionsPrivacy(new ElectionMaintenance(new World()->desk, 'ghost@example.org'));

        $this->expectException(InvalidElection::class);

        $privacy->erase(DataSubject::fromString('ann'));
    }
}
