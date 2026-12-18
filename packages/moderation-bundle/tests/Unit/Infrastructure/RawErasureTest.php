<?php

declare(strict_types=1);

namespace Phil\ModerationBundle\Tests\Unit\Infrastructure;

use Phil\ModerationBundle\Infrastructure\Doctrine\DbalReportRepository;
use Phil\ModerationBundle\Infrastructure\Doctrine\ModerationTables;
use Phil\ModerationBundle\Infrastructure\Privacy\ModerationPrivacy;
use Phil\ModerationBundle\Tests\Fixture\Stage;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use Phil\PrivacyBundle\Infrastructure\Testing\AssertsRawErasure;
use Phil\PrivacyBundle\Infrastructure\Testing\PersonalColumns;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The erasure of a member on every table of the moderation, read in the raw rows: the member is in each role a row
 * can give them, and another member in the same roles stays.
 */
#[CoversClass(ModerationPrivacy::class)]
#[CoversClass(DbalReportRepository::class)]
final class RawErasureTest extends TestCase
{
    use AssertsRawErasure;

    public function testTheErasureLeavesNothingOfTheMemberInTheRawRows(): void
    {
        $stage = new Stage();
        $connection = $stage->connection;
        $at = '2026-11-13 10:00:00';

        foreach (['ada-member' => '1', 'grace' => '2'] as $member => $n) {
            $other = 'ada-member' === $member ? 'grace' : 'ada-member';
            $connection->insert(ModerationTables::REPORTS, ['id' => 'report-'.$n, 'target_type' => 'forum.post', 'target_id' => $n, 'source' => 'member', 'reason' => 'spam', 'reporter' => $member, 'comment' => 'Signalé par '.$member, 'reported_at' => $at]);
            $connection->insert(ModerationTables::DECISIONS, ['id' => 'decision-'.$n, 'target_type' => 'forum.post', 'target_id' => $n, 'action' => 'hide', 'moderator' => $member, 'role' => 'moderator', 'author' => $other, 'decided_at' => $at, 'is_public' => true]);
            $connection->insert(ModerationTables::NOTES, ['id' => 'note-'.$n, 'member' => $member, 'author' => $other, 'body' => 'Note sur '.$member, 'written_at' => $at]);
            $connection->insert(ModerationTables::SANDBOX, ['member' => $member, 'cleared_at' => $at]);
            $connection->insert(ModerationTables::STATEMENTS, ['id' => 'statement-'.$n, 'decision_id' => 'decision-'.$n, 'recipient' => $member, 'target_type' => 'forum.post', 'target_id' => $n, 'action' => 'hide', 'reason' => 'spam', 'ground' => 'terms', 'explanation' => 'Pour '.$member, 'prompted' => true, 'automated_detection' => false, 'issued_at' => $at]);
            $connection->insert(ModerationTables::APPEALS, ['id' => 'appeal-'.$n, 'decision_id' => 'decision-'.$n, 'target_type' => 'forum.post', 'target_id' => $n, 'appellant' => $member, 'statement' => 'Appel de '.$member, 'filed_at' => $at, 'reviewer' => $other]);
            $connection->insert(ModerationTables::DEFERRALS, ['target_type' => 'forum.post', 'target_id' => $n, 'reason' => 'later', 'resume_at' => $at, 'deferred_by' => $member, 'role' => 'moderator', 'deferred_at' => $at]);
        }

        $named = static fn (string $table, array $columns, string $column): PersonalColumns => PersonalColumns::named($table, $table, $columns, [$column => 'ada-member']);

        self::assertErasureLeavesNoPersonalValue(
            $connection,
            new ModerationPrivacy($stage->reportRepository, $stage->decisionRepository, $stage->noteRepository, $stage->sandboxRepository, $stage->statementRepository, $stage->appealRepository, $stage->deferralRepository),
            DataSubject::fromString('ada-member'),
            $named(ModerationTables::REPORTS, ['reporter', 'comment'], 'reporter'),
            $named(ModerationTables::DECISIONS, ['moderator'], 'moderator'),
            $named(ModerationTables::DECISIONS, ['author'], 'author'),
            $named(ModerationTables::NOTES, ['member', 'body'], 'member'),
            $named(ModerationTables::NOTES, ['author'], 'author'),
            $named(ModerationTables::SANDBOX, ['member'], 'member'),
            $named(ModerationTables::STATEMENTS, ['recipient', 'explanation'], 'recipient'),
            $named(ModerationTables::APPEALS, ['appellant', 'statement'], 'appellant'),
            $named(ModerationTables::APPEALS, ['reviewer'], 'reviewer'),
            $named(ModerationTables::DEFERRALS, ['deferred_by'], 'deferred_by'),
        );
        self::assertSame([[null, null], ['grace', 'Signalé par grace']], $connection->fetchAllNumeric('SELECT reporter, comment FROM '.ModerationTables::REPORTS.' ORDER BY id'), 'the report stays, without its reporter nor their words');
    }
}
