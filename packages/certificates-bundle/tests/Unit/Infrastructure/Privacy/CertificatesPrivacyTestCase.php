<?php

declare(strict_types=1);

namespace Phil\CertificatesBundle\Tests\Unit\Infrastructure\Privacy;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Tools\DsnParser;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\Events;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\SchemaTool;
use Override;
use Phil\CertificatesBundle\Domain\Model\Certificate;
use Phil\CertificatesBundle\Domain\Model\Course;
use Phil\CertificatesBundle\Domain\Model\LearningActivity;
use Phil\CertificatesBundle\Domain\ValueObject\Credits;
use Phil\CertificatesBundle\Domain\ValueObject\MemberId;
use Phil\CertificatesBundle\Domain\ValueObject\VerificationCode;
use Phil\CertificatesBundle\Infrastructure\Doctrine\BinaryKeysListener;
use Phil\CertificatesBundle\Infrastructure\Doctrine\DoctrineCertificateRepository;
use Phil\CertificatesBundle\Infrastructure\Doctrine\DoctrineLearningActivityRepository;
use Phil\CertificatesBundle\Infrastructure\Doctrine\DoctrineMemberRecords;
use Phil\CertificatesBundle\Infrastructure\Privacy\CertificatesPrivacy;
use Phil\PrivacyBundle\Domain\Retention\ErasureEffect;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use Phil\PrivacyBundle\Infrastructure\Testing\AssertsRawErasure;
use Phil\PrivacyBundle\Infrastructure\Testing\PersonalColumns;
use PHPUnit\Framework\TestCase;

/**
 * The access and erasure requests of `ann` on a database read in its raw rows, beside `Ann`, whose identifier differs by
 * its case only.
 */
abstract class CertificatesPrivacyTestCase extends TestCase
{
    use AssertsRawErasure;

    private EntityManager $entityManager;

    private DoctrineCertificateRepository $certificates;

    private CertificatesPrivacy $privacy;

    #[Override]
    protected function setUp(): void
    {
        $configuration = ORMSetup::createAttributeMetadataConfig([\dirname(__DIR__, 4).'/src/Domain/Model'], true);
        $configuration->enableNativeLazyObjects(true);

        $this->entityManager = new EntityManager($this->connect(), $configuration);
        $this->entityManager->getEventManager()->addEventListener(Events::loadClassMetadata, new BinaryKeysListener());
        $tool = new SchemaTool($this->entityManager);
        $metadata = $this->entityManager->getMetadataFactory()->getAllMetadata();
        $tool->dropSchema($metadata);
        $tool->createSchema($metadata);

        $this->certificates = new DoctrineCertificateRepository($this->entityManager);
        $this->privacy = new CertificatesPrivacy(new DoctrineMemberRecords($this->entityManager));
    }

    #[Override]
    protected function tearDown(): void
    {
        if (isset($this->entityManager)) {
            $this->entityManager->getConnection()->close();
        }
    }

    public function testTheExportGivesTheCertificatesAndTheActivitiesOfTheHolderOnly(): void
    {
        $this->records();

        self::assertSame([
            'certificates' => [
                ['code' => 'AAAA-AAAA-AAA1', 'course' => 'Chemistry', 'name' => 'Ada Lovelace', 'awarded_at' => '2026-01-01T00:00:00+00:00', 'valid_until' => null, 'revoked_at' => '2026-06-01T00:00:00+00:00', 'revocation_reason' => 'Ada asked for it.', 'listed' => true, 'credential' => 'credential.of.ada'],
                ['code' => 'AAAA-AAAA-AAA2', 'course' => 'Botany', 'name' => 'Ada Lovelace', 'awarded_at' => '2026-02-01T00:00:00+00:00', 'valid_until' => '2027-02-01T00:00:00+00:00', 'revoked_at' => null, 'revocation_reason' => null, 'listed' => true, 'credential' => 'credential.of.ada'],
            ],
            'activities' => [
                ['title' => 'A workshop', 'credits' => '1.5', 'completed_at' => '2026-03-01T00:00:00+00:00', 'course' => 'Botany', 'source' => 'session-4'],
                ['title' => 'A talk', 'credits' => '1', 'completed_at' => '2026-04-01T00:00:00+00:00', 'course' => null, 'source' => null],
            ],
        ], $this->privacy->export(DataSubject::fromString('ann')));
        self::assertSame([], $this->privacy->export(DataSubject::fromString('ánn')));
        self::assertSame([], $this->privacy->export(DataSubject::fromString('ann@example.org')));
    }

    public function testTheErasureEmptiesTheCertificatesAndKeepsTheirIndexes(): void
    {
        $this->records();
        $connection = $this->entityManager->getConnection();
        $held = $this->certificates->findByCode('AAAAAAAAAAA2');
        self::assertInstanceOf(Certificate::class, $held);
        $activity = $this->entityManager->getRepository(LearningActivity::class)->findOneBy(['member' => 'ann']);
        self::assertInstanceOf(LearningActivity::class, $activity);

        $report = self::assertErasureLeavesNoPersonalValue(
            $connection,
            $this->privacy,
            DataSubject::fromString('ann'),
            PersonalColumns::named(Certificate::TABLE, Certificate::TABLE, ['recipient_name', 'credential', 'revocation_reason', 'completion'], ['status_index' => 4]),
            PersonalColumns::named(LearningActivity::TABLE, LearningActivity::TABLE, ['title', 'source'], ['source' => 'session-4']),
        );

        self::assertSame([Certificate::TABLE => ErasureEffect::Redacted, LearningActivity::TABLE => ErasureEffect::Deleted], $report->effects);
        self::assertSame([false, false], [$this->entityManager->contains($held), $this->entityManager->contains($activity)]);
        self::assertSame([null, null, 'Ann'], $connection->fetchFirstColumn('SELECT holder FROM '.Certificate::TABLE.' ORDER BY status_index'));
        self::assertSame(['Ann'], $connection->fetchFirstColumn('SELECT member FROM '.LearningActivity::TABLE));
        self::assertSame([null, null], [$this->certificates->findByCode('AAAAAAAAAAA1'), $this->certificates->findByCode('AAAAAAAAAAA2')]);
        self::assertSame('Ada Byron', $this->certificates->findByCode('AAAAAAAAAAA3')?->recipientName);
        self::assertSame(1, $this->certificates->countListed($held->course));
        self::assertSame(['AAAAAAAAAAA3'], array_map(static fn (Certificate $certificate): string => $certificate->code->value, $this->certificates->expiring(new DateTimeImmutable('2026-06-01 UTC'), new DateTimeImmutable('2028-01-01 UTC'), 10)));
        self::assertSame([[4], 7], [$this->certificates->revokedIndexes(0, 10), $this->certificates->nextStatusIndex()]);
        self::assertSame([], $this->privacy->export(DataSubject::fromString('ann')));
        self::assertEquals($report, $this->privacy->erase(DataSubject::fromString('ann')));
        self::assertEquals($report, $this->privacy->erase(DataSubject::fromString('ann@example.org')));
    }

    /**
     * `ann` holds a certificate revoked, another that ends later, and two activities; `Ann` a certificate and an
     * activity.
     */
    private function records(): void
    {
        $course = Course::define('botany', 'Botany', '', 'Pass.', validityMonths: 12);
        $endless = Course::define('chemistry', 'Chemistry', '', 'Pass.');
        $this->entityManager->persist($course);
        $this->entityManager->persist($endless);
        [$ann, $other] = [MemberId::fromString('ann'), MemberId::fromString('Ann')];
        $award = static fn (int $number, string $name, int $index, string $credential, MemberId $holder): Certificate => Certificate::award('0190f1d2-3c4b-7a8e-9f00-00000000000'.(9 - $number), VerificationCode::fromString('AAAAAAAAAAA'.$number), 1 === $number ? $endless : $course, $name, new DateTimeImmutable(\sprintf('2026-%02d-01 UTC', $number)), $index, $credential, true, $holder, completion: 'completion-'.$number);
        $revoked = $award(1, 'Ada Lovelace', 4, 'credential.of.ada', $ann);
        $revoked->revoke('Ada asked for it.', new DateTimeImmutable('2026-06-01 UTC'));

        foreach ([$revoked, $award(2, 'Ada Lovelace', 5, 'credential.of.ada', $ann), $award(3, 'Ada Byron', 6, 'another.signed.one', $other)] as $certificate) {
            $this->certificates->save($certificate);
        }

        $activities = new DoctrineLearningActivityRepository($this->entityManager);
        $activities->save(LearningActivity::record($ann, 'A talk', Credits::fromString('1'), new DateTimeImmutable('2026-04-01 UTC')));
        $activities->save(LearningActivity::record($ann, 'A workshop', Credits::fromString('1.5'), new DateTimeImmutable('2026-03-01 UTC'), $course, 'session-4'));
        $activities->save(LearningActivity::record($other, 'Another day', Credits::fromString('2'), new DateTimeImmutable('2026-03-01 UTC')));

        $this->entityManager->clear();
    }

    /**
     * The variable of the server's URL, or null for SQLite in memory.
     */
    abstract protected function variable(): ?string;

    private function connect(): Connection
    {
        $variable = $this->variable();

        if (null === $variable) {
            return DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        }

        $url = getenv($variable);

        if (!\is_string($url) || '' === $url) {
            self::markTestSkipped(\sprintf('Set %s to run this test against a real server.', $variable));
        }

        return DriverManager::getConnection(new DsnParser(['mysql' => 'pdo_mysql', 'postgresql' => 'pdo_pgsql', 'postgres' => 'pdo_pgsql'])->parse($url));
    }
}
