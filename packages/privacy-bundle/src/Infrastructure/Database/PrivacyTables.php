<?php

declare(strict_types=1);

namespace Phil\PrivacyBundle\Infrastructure\Database;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\ColumnEditor;
use Doctrine\DBAL\Schema\Index;
use Doctrine\DBAL\Schema\Index\IndexType;
use Doctrine\DBAL\Schema\PrimaryKeyConstraint;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\SchemaEditor;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Schema\TableEditor;
use Doctrine\DBAL\Types\Types;
use Phil\PrivacyBundle\Domain\Identifier;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;

/**
 * The tables of the bundle, added to the schema Doctrine generates so that the application's migrations create them:
 *
 * - `phil_privacy_account_deletion`: one row per request, found by person and by what is due;
 * - `phil_privacy_consent_proof`: one row per choice, only ever added, naming no one;
 * - `phil_privacy_guest_request`: one row per request made without an account, while its link is valid, its address
 *   sealed;
 * - `phil_privacy_incident`: the register of confidentiality incidents;
 * - `phil_privacy_incident_revision`: what a line of that register held before each correction, only ever added;
 * - `phil_privacy_incident_journal`: the journal of each line of that register — communications to a third party,
 *   notices put off for an investigation, consultations of the person in charge —, only ever added;
 * - `phil_privacy_email_tracking`: each member's last choice about tracked emails, one row per member;
 * - `phil_privacy_erasure_request`: one row per erasure request, naming a person by their opaque identifier or the
 *   request made without an account it came from, never by an address;
 * - `phil_privacy_erasure_step`: one row per module of an erasure request, unique for the pair, with its lease and its
 *   idempotency key;
 * - `phil_privacy_anonymization`: the register of anonymizations, one row per set of anonymized information, found by
 *   its next reassessment.
 *
 * {@see self::configure()} adds those it is given, every one by default: the bundle gives those of the features the
 * application uses with the table of the bundle as their store, the others being off or kept by a store of its own.
 *
 * Every instant is a `datetime_utc_immutable` column, written and read through {@see UtcMoments}.
 *
 * Identifiers, people and hashes compare byte for byte. On MySQL and MariaDB, whose default collations fold case and
 * accents, those columns take `utf8mb4_bin` when the platform is given: without it, the people `Alice` and `alice`
 * would share a deletion request and a choice about tracked emails.
 */
final class PrivacyTables
{
    public const string DELETIONS = 'phil_privacy_account_deletion';

    public const string PROOFS = 'phil_privacy_consent_proof';

    public const string GUEST_REQUESTS = 'phil_privacy_guest_request';

    public const string INCIDENTS = 'phil_privacy_incident';

    public const string INCIDENT_REVISIONS = 'phil_privacy_incident_revision';

    public const string INCIDENT_JOURNAL = 'phil_privacy_incident_journal';

    public const string EMAIL_TRACKING = 'phil_privacy_email_tracking';

    public const string ERASURE_REQUESTS = 'phil_privacy_erasure_request';

    public const string ERASURE_STEPS = 'phil_privacy_erasure_step';

    public const string ANONYMIZATIONS = 'phil_privacy_anonymization';

    /**
     * Every table of the bundle, in the order {@see self::configure()} adds them.
     */
    public const array ALL = [
        self::DELETIONS,
        self::PROOFS,
        self::GUEST_REQUESTS,
        self::INCIDENTS,
        self::INCIDENT_REVISIONS,
        self::INCIDENT_JOURNAL,
        self::EMAIL_TRACKING,
        self::ERASURE_REQUESTS,
        self::ERASURE_STEPS,
        self::ANONYMIZATIONS,
    ];

    private function __construct()
    {
    }

    /**
     * The schema with the tables added, those it already has left as they are but for the register of incidents, which
     * gets the columns it lacks. Give the platform of the connection, so that MySQL and MariaDB compare identifiers,
     * people and hashes byte for byte, and the tables to add, among {@see self::ALL}: null adds them all, and a table
     * not in the list is neither added nor changed.
     *
     * @param list<string>|null $tables
     */
    public static function configure(Schema $schema, ?AbstractPlatform $platform = null, ?array $tables = null): Schema
    {
        $editor = $schema->edit();
        $binary = $platform instanceof AbstractMySQLPlatform;
        $tables ??= self::ALL;

        if (\in_array(self::DELETIONS, $tables, true) && !$schema->hasTable(self::DELETIONS)) {
            $editor->addTable(Table::editor()
                ->setUnquotedName(self::DELETIONS)
                ->addColumn(self::string('id', Identifier::MAX_LENGTH, $binary))
                ->addColumn(self::string('subject', DataSubject::MAX_LENGTH, $binary))
                ->addColumn(self::string('place', 16))
                ->addColumn(self::moment('requested_at'))
                ->addColumn(self::moment('effective_at'))
                ->addColumn(self::maybeMoment('closed_at'))
                ->addColumn(self::binary(Column::editor()->setUnquotedName('export_reference')->setTypeName(Types::STRING)->setLength(Identifier::MAX_LENGTH)->setNotNull(false), $binary)->create())
                ->addPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('id')->create())
                ->addIndex(Index::editor()->setUnquotedName('idx_phil_privacy_deletion_subject')->setUnquotedColumnNames('subject', 'place')->create())
                ->addIndex(Index::editor()->setUnquotedName('idx_phil_privacy_deletion_due')->setUnquotedColumnNames('place', 'effective_at')->create())
                ->create());
        }

        if (\in_array(self::PROOFS, $tables, true) && !$schema->hasTable(self::PROOFS)) {
            $editor->addTable(Table::editor()
                ->setUnquotedName(self::PROOFS)
                ->addColumn(self::string('id', Identifier::MAX_LENGTH, $binary))
                ->addColumn(self::string('version', 32))
                ->addColumn(Column::editor()->setUnquotedName('granted')->setTypeName(Types::TEXT)->setNotNull(true)->create())
                ->addColumn(Column::editor()->setUnquotedName('global_privacy_control')->setTypeName(Types::BOOLEAN)->setNotNull(true)->create())
                ->addColumn(self::moment('decided_at'))
                ->addPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('id')->create())
                ->addIndex(Index::editor()->setUnquotedName('idx_phil_privacy_proof_decided')->setUnquotedColumnNames('decided_at')->create())
                ->create());
        }

        if (\in_array(self::GUEST_REQUESTS, $tables, true) && !$schema->hasTable(self::GUEST_REQUESTS)) {
            $editor->addTable(Table::editor()
                ->setUnquotedName(self::GUEST_REQUESTS)
                ->addColumn(self::string('id', Identifier::MAX_LENGTH, $binary))
                ->addColumn(self::string('kind', 16))
                ->addColumn(self::text('email'))
                ->addColumn(self::string('token_hash', 64, $binary))
                ->addColumn(self::moment('requested_at'))
                ->addColumn(self::moment('expires_at'))
                ->addPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('id')->create())
                ->addIndex(Index::editor()->setUnquotedName('idx_phil_privacy_guest_expires')->setUnquotedColumnNames('expires_at')->create())
                ->create());
        }

        if (\in_array(self::INCIDENTS, $tables, true)) {
            self::incidents($schema, $editor, $binary);
        }

        if (\in_array(self::INCIDENT_REVISIONS, $tables, true) && !$schema->hasTable(self::INCIDENT_REVISIONS)) {
            $editor->addTable(Table::editor()
                ->setUnquotedName(self::INCIDENT_REVISIONS)
                ->addColumn(self::string('incident_id', Identifier::MAX_LENGTH, $binary))
                ->addColumn(Column::editor()->setUnquotedName('sequence')->setTypeName(Types::INTEGER)->setNotNull(true)->create())
                ->addColumn(self::string('field', 32, $binary))
                ->addColumn(self::maybeText('previous'))
                ->addColumn(self::moment('revised_at'))
                ->addPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('incident_id', 'sequence', 'field')->create())
                ->create());
        }

        if (\in_array(self::INCIDENT_JOURNAL, $tables, true) && !$schema->hasTable(self::INCIDENT_JOURNAL)) {
            $editor->addTable(Table::editor()
                ->setUnquotedName(self::INCIDENT_JOURNAL)
                ->addColumn(self::string('incident_id', Identifier::MAX_LENGTH, $binary))
                ->addColumn(Column::editor()->setUnquotedName('sequence')->setTypeName(Types::INTEGER)->setNotNull(true)->create())
                ->addColumn(self::string('kind', 32))
                ->addColumn(self::moment('done_at'))
                ->addColumn(self::string('party', 255))
                ->addColumn(self::text('details'))
                ->addColumn(self::maybeMoment('until_at'))
                ->addColumn(self::moment('recorded_at'))
                ->addPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('incident_id', 'sequence')->create())
                ->create());
        }

        if (\in_array(self::EMAIL_TRACKING, $tables, true) && !$schema->hasTable(self::EMAIL_TRACKING)) {
            $editor->addTable(Table::editor()
                ->setUnquotedName(self::EMAIL_TRACKING)
                ->addColumn(self::string('subject', DataSubject::MAX_LENGTH, $binary))
                ->addColumn(self::string('version', 32))
                ->addColumn(Column::editor()->setUnquotedName('opens')->setTypeName(Types::BOOLEAN)->setNotNull(true)->create())
                ->addColumn(Column::editor()->setUnquotedName('clicks')->setTypeName(Types::BOOLEAN)->setNotNull(true)->create())
                ->addColumn(self::moment('decided_at'))
                ->addPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('subject')->create())
                ->create());
        }

        if (\in_array(self::ERASURE_REQUESTS, $tables, true) && !$schema->hasTable(self::ERASURE_REQUESTS)) {
            $editor->addTable(Table::editor()
                ->setUnquotedName(self::ERASURE_REQUESTS)
                ->addColumn(self::string('id', Identifier::MAX_LENGTH, $binary))
                ->addColumn(self::nullableString('subject', DataSubject::MAX_LENGTH, $binary))
                ->addColumn(self::nullableString('guest_request', Identifier::MAX_LENGTH, $binary))
                ->addColumn(self::string('inventory_version', 16, $binary))
                ->addColumn(self::string('state', 16))
                ->addColumn(self::moment('requested_at'))
                ->addColumn(self::maybeMoment('closed_at'))
                ->addColumn(self::nullableString('access_hash', 64, $binary))
                ->addPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('id')->create())
                ->addIndex(Index::editor()->setUnquotedName('idx_phil_privacy_erasure_subject')->setUnquotedColumnNames('subject')->create())
                ->addIndex(Index::editor()->setUnquotedName('idx_phil_privacy_erasure_state')->setUnquotedColumnNames('state', 'requested_at')->create())
                ->create());
        }

        if (\in_array(self::ERASURE_STEPS, $tables, true) && !$schema->hasTable(self::ERASURE_STEPS)) {
            $editor->addTable(Table::editor()
                ->setUnquotedName(self::ERASURE_STEPS)
                ->addColumn(self::string('request_id', Identifier::MAX_LENGTH, $binary))
                ->addColumn(self::string('module', 64, $binary))
                ->addColumn(self::string('state', 16))
                ->addColumn(Column::editor()->setUnquotedName('attempts')->setTypeName(Types::INTEGER)->setNotNull(true)->setDefaultValue(0)->create())
                ->addColumn(self::nullableString('lease', 32, $binary))
                ->addColumn(self::maybeMoment('lease_until'))
                ->addColumn(self::string('idempotency_key', 101, $binary))
                ->addColumn(Column::editor()->setUnquotedName('effects')->setTypeName(Types::TEXT)->setNotNull(false)->create())
                ->addColumn(self::nullableString('reason', 32))
                ->addColumn(self::moment('updated_at'))
                ->addColumn(self::maybeMoment('completed_at'))
                ->addPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('request_id', 'module')->create())
                ->addIndex(Index::editor()->setUnquotedName('uniq_phil_privacy_erasure_step_key')->setUnquotedColumnNames('idempotency_key')->setType(IndexType::UNIQUE)->create())
                ->create());
        }

        if (\in_array(self::ANONYMIZATIONS, $tables, true) && !$schema->hasTable(self::ANONYMIZATIONS)) {
            $editor->addTable(Table::editor()
                ->setUnquotedName(self::ANONYMIZATIONS)
                ->addColumn(self::string('id', Identifier::MAX_LENGTH, $binary))
                ->addColumn(self::text('information'))
                ->addColumn(self::text('purposes'))
                ->addColumn(self::string('supervisor', 255))
                ->addColumn(self::text('techniques'))
                ->addColumn(self::maybeMoment('analysed_at'))
                ->addColumn(self::maybeMoment('reassessed_at'))
                ->addColumn(self::maybeMoment('next_reassessment_at'))
                ->addColumn(self::moment('recorded_at'))
                ->addPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('id')->create())
                ->addIndex(Index::editor()->setUnquotedName('idx_phil_privacy_anonymization_next')->setUnquotedColumnNames('next_reassessment_at')->create())
                ->create());
        }

        return $editor->create();
    }

    /**
     * The register of incidents added, or given the columns it lacks.
     */
    private static function incidents(Schema $schema, SchemaEditor $editor, bool $binary): void
    {
        $added = self::incidentColumns();

        if (!$schema->hasTable(self::INCIDENTS)) {
            $incidents = Table::editor()
                ->setUnquotedName(self::INCIDENTS)
                ->addColumn(self::string('id', Identifier::MAX_LENGTH, $binary))
                ->addColumn(self::text('summary'))
                ->addColumn(self::moment('discovered_at'))
                ->addColumn(self::maybeMoment('occurred_at'))
                ->addColumn(self::text('categories'))
                ->addColumn(Column::editor()->setUnquotedName('affected')->setTypeName(Types::INTEGER)->setNotNull(false)->create())
                ->addColumn(Column::editor()->setUnquotedName('serious_risk')->setTypeName(Types::BOOLEAN)->setNotNull(true)->create())
                ->addColumn(self::text('measures'))
                ->addColumn(self::maybeMoment('authority_notified_at'))
                ->addColumn(self::maybeMoment('subjects_notified_at'))
                ->addColumn(self::maybeMoment('closed_at'))
                ->addPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('id')->create())
                ->addIndex(Index::editor()->setUnquotedName('idx_phil_privacy_incident_discovered')->setUnquotedColumnNames('discovered_at')->create());

            foreach ($added as $column) {
                $incidents->addColumn($column);
            }

            $editor->addTable($incidents->create());
        } else {
            // A register created before the paragraphs of section 7 gets their columns, its rows kept.
            $table = $schema->getTable(self::INCIDENTS);
            $missing = array_filter($added, static fn (string $name): bool => !$table->hasColumn($name), \ARRAY_FILTER_USE_KEY);

            if ([] !== $missing) {
                $editor->modifyTableByUnquotedName(self::INCIDENTS, static function (TableEditor $table) use ($missing): void {
                    foreach ($missing as $column) {
                        $table->addColumn($column);
                    }
                });
            }
        }
    }

    /**
     * @param non-empty-string $name
     */
    private static function nullableString(string $name, int $length, bool $binary = false): Column
    {
        return self::binary(Column::editor()->setUnquotedName($name)->setTypeName(Types::STRING)->setLength($length)->setNotNull(false), $binary)->create();
    }

    /**
     * @param non-empty-string $name
     */
    private static function text(string $name): Column
    {
        return Column::editor()->setUnquotedName($name)->setTypeName(Types::TEXT)->setNotNull(true)->create();
    }

    /**
     * The columns of the paragraphs of section 7 of the Québec regulation, added to the register after its first
     * version: all nullable or with a default, so that the rows already there stay readable.
     *
     * @return array<non-empty-string, Column>
     */
    private static function incidentColumns(): array
    {
        return [
            'information' => self::maybeText('information'),
            'undescribed_reason' => self::maybeText('undescribed_reason'),
            'occurred_until' => self::maybeMoment('occurred_until'),
            'occurrence_approximate' => self::flag('occurrence_approximate'),
            'discovered_until' => self::maybeMoment('discovered_until'),
            'affected_approximate' => self::flag('affected_approximate'),
            'risk_assessment' => self::maybeText('risk_assessment'),
            'public_notice_at' => self::maybeMoment('public_notice_at'),
            'public_notice_reason' => self::nullableString('public_notice_reason', 32),
        ];
    }

    /**
     * A text added to a table already in use: nullable, since MySQL gives a text column no default.
     *
     * @param non-empty-string $name
     */
    private static function maybeText(string $name): Column
    {
        return Column::editor()->setUnquotedName($name)->setTypeName(Types::TEXT)->setNotNull(false)->create();
    }

    /**
     * A flag false by default, so that the rows already there read as false.
     *
     * @param non-empty-string $name
     */
    private static function flag(string $name): Column
    {
        return Column::editor()->setUnquotedName($name)->setTypeName(Types::BOOLEAN)->setNotNull(true)->setDefaultValue(false)->create();
    }

    /**
     * @param non-empty-string $name
     */
    private static function maybeMoment(string $name): Column
    {
        return Column::editor()->setUnquotedName($name)->setTypeName(Types::DATETIME_UTC_IMMUTABLE)->setNotNull(false)->create();
    }

    /**
     * @param non-empty-string $name
     */
    private static function string(string $name, int $length, bool $binary = false): Column
    {
        return self::binary(Column::editor()->setUnquotedName($name)->setTypeName(Types::STRING)->setLength($length)->setNotNull(true), $binary)->create();
    }

    private static function binary(ColumnEditor $column, bool $binary): ColumnEditor
    {
        return $binary ? $column->setCharset('utf8mb4')->setCollation('utf8mb4_bin') : $column;
    }

    /**
     * @param non-empty-string $name
     */
    private static function moment(string $name): Column
    {
        return Column::editor()->setUnquotedName($name)->setTypeName(Types::DATETIME_UTC_IMMUTABLE)->setNotNull(true)->create();
    }
}
