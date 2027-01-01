<?php

declare(strict_types=1);

namespace Phil\Tests;

use Doctrine\DBAL\Configuration;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Types\TypeRegistry;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\Events;
use Doctrine\ORM\Mapping\Driver\AttributeDriver;
use Doctrine\ORM\Mapping\Entity;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\SchemaTool;
use Doctrine\Persistence\Mapping\Driver\ClassNames;
use FilesystemIterator;
use Phil\CommerceBundle\Infrastructure\Doctrine\Type\AdjustmentsType;
use Phil\CommerceBundle\Infrastructure\Doctrine\Type\OrderLinesType;
use Phil\ContentBundle\Infrastructure\Doctrine\Type\StageType;
use Phil\MediaBundle\Infrastructure\Doctrine\MediaType;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use Psr\Clock\ClockInterface;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionClass;
use ReflectionMethod;
use ReflectionNamedType;
use SplFileInfo;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Clock\MockClock;

/**
 * On MySQL and MariaDB, the default collations take `Ann`, `ann` and `ánn` for one: a member then reads, exports and
 * erases what is another's. Every text column of a primary key, a unique constraint or an index is therefore in a binary
 * collation, or named below with the reason it does without.
 *
 * Two kinds of columns need no line: those of an enumeration, and those of a fixed length (`CHAR`), which hold a UUID, a
 * ULID, a hash or an ISO code that the packages write in one case.
 *
 * A text column that is no key is not seen here, even when it names a person.
 */
#[CoversNothing]
final class BinaryKeysTest extends TestCase
{
    /** The columns that do without, by the reason, in patterns of `fnmatch()`. */
    private const array EXCEPTIONS = [
        'A UUID or a ULID, which names the same thing whatever its case.' => [
            'phil_ai_journal.id', 'phil_commerce_logistics_document.shipment', 'phil_commerce_syndication_outgoing.id', 'phil_content_route.id',
            'phil_content_working_copy.id', 'phil_contract.id', 'phil_contract_*.contract_id', 'phil_course*.id', 'phil_course_*.activity_id',
            'phil_course_*.assignment_id', 'phil_course_*.catalogue_id', 'phil_course_*.course_id', 'phil_course_*.enrollment_id',
            'phil_course_*.group_id', 'phil_course_*.module_id', 'phil_course_*.parent_id', 'phil_course_*.path_id', 'phil_course_*.registration',
            'phil_course_*.subject_id', 'phil_directory_listing*.id', 'phil_easy_read_*id', 'phil_email_template_dimension.id',
            'phil_expense_claim.id', 'phil_expense_*.claim_id', 'phil_expense_receipt.id', 'phil_incident_activation.id', 'phil_membership.id',
            'phil_membership_*.membership_id', 'phil_reaction.id',
        ],
        'A typed identifier of phil/ddd-bundle: BINARY(16) in an application, where the bundle registers its type.' => [
            'phil_availability_absence.id', 'phil_availability_date.id', 'phil_directory_claim.*id',
        ],
        'A random identifier or a hash of 128 bits or more: no two differ by case only.' => [
            'phil_contract_signer.token_hash', 'phil_easy_read_version.validated_slot', 'phil_guardian_consent_*.id', 'phil_identity_token.parent_id',
            'phil_membership.card_code', 'phil_podcast_private_feed.token_hash', 'phil_secret_santa_question.id', 'phil_spam_protection_used_token.nonce',
            'phil_course_imported_result.result',
        ],
        'Lowercase ASCII by its pattern, which refuses an uppercase letter or an accent.' => [
            'phil_api_token.owner_type', 'phil_audit_feed.feed', 'phil_audit_*.segment', 'phil_audit_row.action', 'phil_audit_row.subject_type', 'phil_automation_definition.*', 'phil_automation_step_count.*_id',
            'phil_bookmark.target_type', 'phil_commerce_catalog_price_book.code', 'phil_commerce_channel.code', 'phil_commerce_document_sequence.series',
            'phil_commerce_logistics_convention.code', 'phil_commerce_logistics_convention_quantity.convention', 'phil_commerce_logistics_*.location',
            'phil_commerce_logistics_delivery_method.code', 'phil_commerce_logistics_location.code', 'phil_commerce_logistics_wave.code',
            'phil_commerce_logistics_wave_order.wave', 'phil_commerce_pos_*.code', 'phil_commerce_pos_*.register', 'phil_commerce_promotion.code',
            'phil_commerce_promotion_*.promotion', 'phil_commerce_subscription_offer.*', 'phil_commerce_syndication_*.partner',
            'phil_commerce_syndication_partner.code', 'phil_commerce_syndication_product.supplier', 'phil_commerce_syndication_published_price.reseller',
            'phil_faq_question.anchor', 'phil_faq_section.section_key', 'phil_feature_flags_*.name', 'phil_glossary_term.glossary',
            'phil_glossary_term.slug', 'phil_groups_group.slug', 'phil_helpdesk_mail.message_id', 'phil_helpdesk_ticket.queue', 'phil_milestones_goal.id',
            'phil_podcast_*.slug', 'phil_profiles_field.name', 'phil_reaction.code', 'phil_rules_named_rule.*', 'phil_scheduled_transition.batch',
            'phil_series_*.target_type', 'phil_sites_console_*.site_id', 'phil_sites_console_site.id', 'phil_waitlist.subject_type', 'phil_wiki_*slug',
        ],
        'Uppercase ASCII by its pattern, which refuses a lowercase letter.' => [
            'phil_commerce_promotion_code.code',
        ],
        'A value of a list the code owns: a status, a kind, a frequency.' => [
            'phil_automation_run.state', 'phil_calendar_choice.source', 'phil_commerce_payment_plan.status', 'phil_course_assignment.kind',
            'phil_course_catalogue.audience', 'phil_course_cmi5_session.state', 'phil_course_obligation.notices', 'phil_course_retry.decision', 'phil_donation_pledge.status',
            'phil_error_group.status', 'phil_follow_requests.kind', 'phil_helpdesk_ticket.status', 'phil_ideas_idea.status', 'phil_matchmaking_*.status',
            'phil_moderation_appeal.outcome', 'phil_newsletter_*.status', 'phil_newsletter_consent.act', 'phil_newsletter_unsubscribe_reason.reason',
            'phil_notification_digest_run.frequency', 'phil_notifications.state', 'phil_privacy_account_deletion.place', 'phil_privacy_erasure_request.state',
            'phil_review.status', 'phil_roadmap_item.horizon', 'phil_roadmap_item.state',
        ],
        'Digits: a day, a month, a moment, a phone number, a rank.' => [
            'phil_analytics_counter.day', 'phil_analytics_monthly_counter.month', 'phil_calendar_attendance.occurrence', 'phil_guardian_consent_minor.consent_age_on',
            'phil_quick_order_lists.created_at', 'phil_reputation_entry.ledger_day', 'phil_sms_consent.phone', 'phil_waitlist_entry.queue_rank',
        ],
        'The number of a document, given by a series of the shop.' => [
            'phil_commerce_logistics_document.number', 'phil_commerce_receipt.*', 'phil_commerce_return_credit_note.number',
        ],
        'A language tag, which its standard compares without case.' => [
            'phil_course_equivalent.language', 'phil_faq_*.locale', 'phil_glossary_term.locale', 'phil_podcast_transcript.language',
        ],
        'A text only sorted or searched, where folding case and accents is wanted.' => [
            'phil_course_catalogue.title', 'phil_course_equivalence.title', 'phil_library_title.name', 'phil_profiles_field.filter_key',
            'phil_profiles_profile.sort_key', 'phil_speakers_speaker.name',
        ],
        'A SKU, a purchase order, a serial number or a batch of gift cards: the shop keeps them one whatever their case, by choice.' => [
            'phil_commerce_*.sku', 'phil_commerce_logistics_purchase_order.number', 'phil_commerce_logistics_serial_number.serial',
            'phil_commerce_stored_value_batch.label',
        ],
        'Two codes that differ by case are one on MySQL by choice, as doc/installation.md of the bundle says.' => [
            'phil_short_link.code',
        ],
    ];

    /**
     * What still folds two different keys into one, and waits for its migration: a debt, never a place for a new column.
     * The lot that settles a line removes it; one settled meanwhile fails nothing.
     */
    private const array UNSETTLED = [
        'phil_booking_appointment.email', 'phil_booking_package.*', 'phil_bookmark.member', 'phil_bookmark.target_id', 'phil_bookmark_list.*',
        'phil_carpool_*.event_id', 'phil_carpool_event.id', 'phil_commerce_catalog_product.family', 'phil_commerce_catalog_product_translation.product',
        'phil_commerce_pos_imported_sale.id', 'phil_commerce_syndication_received.id', 'phil_commerce_wholesale_*', 'phil_contract.party',
        'phil_contract_signer.reference', 'phil_conversation.subject_key', 'phil_conversation_message.body_key', 'phil_expense_claim.requester',
        'phil_expense_journal.actor', 'phil_mentoring_*', 'phil_scheduling_poll_respondent.email', 'phil_series_entry.target_id', 'phil_series_reading.member',
        'phil_series_reading.target_id', 'phil_series_start.member', 'phil_storefront_checkout.idempotency_key',
    ];

    public function testEveryTextKeyIsBinaryOrNamedWithItsReason(): void
    {
        $folding = $this->foldingKeys();
        $exceptions = array_merge(...array_values(self::EXCEPTIONS));
        $named = [...$exceptions, ...self::UNSETTLED];

        self::assertSame([], array_values(array_filter($folding, static fn (string $column): bool => !array_any($named, static fn (string $pattern): bool => fnmatch($pattern, $column)))), 'These keys take the collation of the server. Give them utf8mb4_bin in the BinaryKeysListener of their bundle, or name them in EXCEPTIONS with a reason.');
        self::assertSame([], array_values(array_filter($exceptions, static fn (string $pattern): bool => !array_any($folding, static fn (string $column): bool => fnmatch($pattern, $column)))), 'These exceptions match no key any more: remove them.');
    }

    /**
     * @return list<string> the text keys in no binary collation, as `table.column`, sorted
     */
    private function foldingKeys(): array
    {
        [$entities, $listeners, $configurators] = $this->classes();
        self::assertGreaterThan(250, \count($entities));
        self::assertGreaterThan(50, \count($listeners));
        self::assertGreaterThan(80, \count($configurators));

        // A configuration without a type provider of its own gives the static registry of DBAL.
        $registry = new Configuration()->getTypeProvider();
        self::assertInstanceOf(TypeRegistry::class, $registry);

        foreach (['uuid' => UuidType::class, StageType::NAME => StageType::class, MediaType::NAME => MediaType::class, OrderLinesType::NAME => OrderLinesType::class, AdjustmentsType::NAME => AdjustmentsType::class] as $name => $type) {
            if (!$registry->has($name)) {
                $registry->register($name, $type);
            }
        }

        // The version is given: nothing connects.
        $connection = DriverManager::getConnection(['driver' => 'pdo_mysql', 'serverVersion' => '8.4.0']);
        $configuration = ORMSetup::createAttributeMetadataConfig([], true);
        $configuration->enableNativeLazyObjects(true);
        $configuration->setMetadataDriverImpl(new AttributeDriver(new ClassNames($entities)));

        $entityManager = new EntityManager($connection, $configuration);

        foreach ($listeners as $listener) {
            $entityManager->getEventManager()->addEventListener(Events::loadClassMetadata, new $listener());
        }

        $metadata = array_map($entityManager->getClassMetadata(...), $entities);
        $enumerations = [];

        foreach ($metadata as $class) {
            foreach ($class->fieldMappings as $mapping) {
                if (null !== $mapping->enumType) {
                    $enumerations[$class->getTableName().'.'.$mapping->columnName] = true;
                }
            }
        }

        $folding = [];

        foreach ([...new SchemaTool($entityManager)->getSchemaFromMetadata($metadata)->getTables(), ...$this->configured($configurators, $connection)] as $table) {
            array_push($folding, ...$this->foldingKeysOf($table, $enumerations, $connection->getDatabasePlatform(), $registry));
        }

        $folding = array_values(array_unique($folding));
        sort($folding);

        return $folding;
    }

    /**
     * @param array<string, true> $enumerations
     *
     * @return list<string>
     */
    private function foldingKeysOf(Table $table, array $enumerations, AbstractPlatform $platform, TypeRegistry $types): array
    {
        $name = trim($table->getObjectName()->toString(), '`"');
        $keys = [];

        foreach ($table->getPrimaryKeyConstraint()?->getColumnNames() ?? [] as $column) {
            $keys[$column->getIdentifier()->getValue()] = true;
        }

        foreach ($table->getIndexes() as $index) {
            foreach ($index->getIndexedColumns() as $column) {
                $keys[$column->getColumnName()->getIdentifier()->getValue()] = true;
            }
        }

        foreach ($table->getUniqueConstraints() as $constraint) {
            foreach ($constraint->getColumnNames() as $column) {
                $keys[$column->getIdentifier()->getValue()] = true;
            }
        }

        $folding = [];

        foreach ($table->getColumns() as $column) {
            $key = $column->getObjectName()->getIdentifier()->getValue();

            if (isset($keys[$key]) && !isset($enumerations[$name.'.'.$key])
                && !str_ends_with($column->getCollation() ?? '', '_bin')
                && 1 === preg_match('/^(?:VARCHAR|(?:TINY|MEDIUM|LONG)?TEXT)/i', $types->get($column->getTypeName())->getSQLDeclaration($column->toArray(), $platform))) {
                $folding[] = $name.'.'.$key;
            }
        }

        return $folding;
    }

    /**
     * The tables written without the ORM, by the classes that add them to a schema.
     *
     * @param list<ReflectionMethod> $configurators
     *
     * @return list<Table>
     */
    private function configured(array $configurators, Connection $connection): array
    {
        $tables = [];
        $given = [
            Connection::class => $connection,
            AbstractPlatform::class => $connection->getDatabasePlatform(),
            ClockInterface::class => new MockClock(),
            Schema::class => Schema::editor()->create(),
        ];

        foreach ($configurators as $method) {
            $class = $method->getDeclaringClass();
            $object = null;

            if (!$method->isStatic()) {
                // A class whose constructor is private is built for a platform, by its `for()`.
                $constructor = $class->getConstructor();
                $object = match (true) {
                    null === $constructor => $class->newInstance(),
                    $constructor->isPublic() => $class->newInstance(...$this->arguments($constructor, $given)),
                    default => $class->getMethod('for')->invokeArgs(null, $this->arguments($class->getMethod('for'), $given)),
                };
                self::assertIsObject($object);
            }

            $schema = $method->invokeArgs($object, $this->arguments($method, $given));
            self::assertInstanceOf(Schema::class, $schema, $method->class);

            foreach ($schema->getTables() as $table) {
                $tables[] = $table;
            }
        }

        return $tables;
    }

    /**
     * @param array<class-string, object> $given
     *
     * @return array<string, object>
     */
    private function arguments(ReflectionMethod $method, array $given): array
    {
        $arguments = [];

        foreach ($method->getParameters() as $parameter) {
            $type = $parameter->getType();
            $value = $type instanceof ReflectionNamedType ? $given[$type->getName()] ?? null : null;

            if (null !== $value) {
                $arguments[$parameter->getName()] = $value;
            } elseif (!$parameter->isOptional()) {
                self::fail(\sprintf('%s::%s() asks for $%s, which this test does not know how to give.', $method->class, $method->name, $parameter->getName()));
            }
        }

        return $arguments;
    }

    /**
     * @return array{list<class-string>, list<class-string>, list<ReflectionMethod>} the entities, the listeners of the mapping that need nothing, and the methods that add tables to a schema
     */
    private function classes(): array
    {
        $directories = glob(\dirname(__DIR__).'/packages/*/src', \GLOB_ONLYDIR);
        self::assertNotFalse($directories);
        $entities = [];
        $listeners = [];
        $configurators = [];

        foreach ($directories as $directory) {
            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS)) as $file) {
                self::assertInstanceOf(SplFileInfo::class, $file);
                $code = 'php' === $file->getExtension() ? (string) file_get_contents($file->getPathname()) : '';

                if (1 !== preg_match('/#\[(?:ORM\\\\)?Entity\b|function loadClassMetadata\(|function configure(?:Schema)?\(Schema \$/', $code) || 1 !== preg_match('/^namespace (.+);/m', $code, $namespace)) {
                    continue;
                }

                $name = $namespace[1].'\\'.$file->getBasename('.php');
                self::assertTrue(class_exists($name), $name);
                $class = new ReflectionClass($name);

                if ([] !== $class->getAttributes(Entity::class)) {
                    $entities[] = $name;
                }

                if ($class->hasMethod('loadClassMetadata') && 0 === ($class->getConstructor()?->getNumberOfRequiredParameters() ?? 0)) {
                    $listeners[] = $name;
                }

                foreach (['configure', 'configureSchema'] as $method) {
                    if ($class->hasMethod($method) && $class->getMethod($method)->isPublic() && 'schema' === ($class->getMethod($method)->getParameters()[0] ?? null)?->getName()) {
                        $configurators[] = $class->getMethod($method);
                    }
                }
            }
        }

        return [$entities, $listeners, $configurators];
    }
}
