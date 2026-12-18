<?php

declare(strict_types=1);

namespace Phil\IncidentModeBundle\Tests\Unit\Infrastructure;

use Doctrine\DBAL\DriverManager;
use Phil\IncidentMode\Actor;
use Phil\IncidentMode\Dbal\DbalActivationStore;
use Phil\IncidentMode\Dbal\IncidentTables;
use Phil\IncidentMode\IncidentMode;
use Phil\IncidentMode\Presets;
use Phil\IncidentModeBundle\Application\DurationInput;
use Phil\IncidentModeBundle\Infrastructure\Privacy\IncidentPrivacy;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use Phil\PrivacyBundle\Infrastructure\Testing\AssertsRawErasure;
use Phil\PrivacyBundle\Infrastructure\Testing\PersonalColumns;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

/**
 * The erasure of a member on the table of the incidents, read in the raw rows.
 */
#[CoversClass(IncidentPrivacy::class)]
final class RawErasureTest extends TestCase
{
    use AssertsRawErasure;

    public function testTheErasureLeavesTheMemberInNoIncident(): void
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $connection->createSchemaManager()->createTable(IncidentTables::table());
        $store = new DbalActivationStore($connection);
        $incidents = new IncidentMode(Presets::defaults(), $store, new MockClock('2026-11-17 10:00:00 UTC'));
        $incidents->start(Presets::SUSPEND_SIGNUPS, DurationInput::parse('1h'), Actor::of('ada-member'), 'A reason');

        $lifted = $incidents->start(Presets::SUSPEND_INVITATIONS, DurationInput::parse('1h'), Actor::of('admin-1'), 'Spam wave');
        $incidents->lift($lifted->id, Actor::of('ada-member'));

        self::assertErasureLeavesNoPersonalValue(
            $connection,
            new IncidentPrivacy($store),
            DataSubject::fromString('ada-member'),
            PersonalColumns::named(IncidentTables::ACTIVATIONS, IncidentTables::ACTIVATIONS, ['started_by'], ['started_by' => 'ada-member']),
            PersonalColumns::named(IncidentTables::ACTIVATIONS, IncidentTables::ACTIVATIONS, ['lifted_by'], ['lifted_by' => 'ada-member']),
        );
        self::assertSame([['admin-1', null]], $connection->fetchAllNumeric('SELECT started_by, lifted_by FROM '.IncidentTables::ACTIVATIONS.' WHERE id = ?', [$lifted->id]));
        self::assertCount(2, $connection->fetchFirstColumn('SELECT id FROM '.IncidentTables::ACTIVATIONS), 'the incidents stay in the journal');
    }
}
