<?php

declare(strict_types=1);

namespace Phil\ApiKeysBundle\Tests\Unit\Infrastructure\Privacy;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Tools\DsnParser;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\Events;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\SchemaTool;
use Override;
use Phil\ApiKeysBundle\Domain\Model\ApiToken;
use Phil\ApiKeysBundle\Domain\Token\TokenOwner;
use Phil\ApiKeysBundle\Infrastructure\Doctrine\BinaryKeysListener;
use Phil\ApiKeysBundle\Infrastructure\Doctrine\DoctrineApiTokenRepository;
use Phil\ApiKeysBundle\Infrastructure\Privacy\ApiKeysPrivacy;
use Phil\PrivacyBundle\Domain\Retention\ErasureEffect;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use Phil\PrivacyBundle\Infrastructure\Testing\AssertsRawErasure;
use Phil\PrivacyBundle\Infrastructure\Testing\PersonalColumns;
use PHPUnit\Framework\TestCase;

/**
 * The access and erasure requests of `ann` on a database read in its raw rows, beside `Ann`, whose identifier differs by
 * its case only, and an organisation of the same name.
 */
abstract class ApiKeysPrivacyTestCase extends TestCase
{
    use AssertsRawErasure;

    private EntityManager $entityManager;

    private DoctrineApiTokenRepository $tokens;

    private ApiKeysPrivacy $privacy;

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

        $this->tokens = new DoctrineApiTokenRepository($this->entityManager);
        $this->privacy = new ApiKeysPrivacy($this->tokens);
    }

    #[Override]
    protected function tearDown(): void
    {
        if (isset($this->entityManager)) {
            $this->entityManager->getConnection()->close();
        }
    }

    public function testTheExportGivesTheTokensOfTheMemberWithoutTheirHash(): void
    {
        $this->tokens();

        self::assertSame(['tokens' => [
            [
                'id' => 'BBBBBBBBBBBB',
                'name' => 'Laptop of Ann',
                'scopes' => ['projects:read'],
                'created_at' => '2026-11-08T10:00:00+00:00',
                'expires_at' => '2027-11-08T10:00:00+00:00',
                'last_used_at' => '2026-11-09T10:00:00+00:00',
                'last_used_address' => '203.0.113.0',
                'revoked_at' => null,
            ],
            [
                'id' => 'AAAAAAAAAAAA',
                'name' => 'Laptop of Ann',
                'scopes' => ['projects:read'],
                'created_at' => '2026-11-07T10:00:00+00:00',
                'expires_at' => '2027-11-08T10:00:00+00:00',
                'last_used_at' => null,
                'last_used_address' => null,
                'revoked_at' => '2026-11-08T10:00:00+00:00',
            ],
        ]], $this->privacy->export(DataSubject::fromString('ann')));
        self::assertSame([], $this->privacy->export(DataSubject::fromString('ánn')));
        self::assertSame([], $this->privacy->export(DataSubject::fromString(str_repeat('a', 181))));
    }

    public function testTheErasureDeletesTheTokensOfTheMemberOnly(): void
    {
        $this->tokens();
        $connection = $this->entityManager->getConnection();

        $report = self::assertErasureLeavesNoPersonalValue($connection, $this->privacy, DataSubject::fromString('ann'), PersonalColumns::named(ApiToken::TABLE, ApiToken::TABLE, ['id', 'last_used_address'], ['id' => 'BBBBBBBBBBBB']));

        self::assertSame([ApiToken::TABLE => ErasureEffect::Deleted], $report->effects);
        self::assertSame(['CCCCCCCCCCCC', 'DDDDDDDDDDDD'], $connection->fetchFirstColumn('SELECT id FROM '.ApiToken::TABLE.' ORDER BY id'));
        self::assertEquals($report, $this->privacy->erase(DataSubject::fromString('ann')));
        self::assertEquals($report, $this->privacy->erase(DataSubject::fromString(str_repeat('a', 181))));
    }

    private function tokens(): void
    {
        $token = static fn (string $id, TokenOwner|string $owner, string $at): ApiToken => ApiToken::issue($id, $owner, 'Laptop of Ann', ['projects:read'], str_repeat('f', 64), new DateTimeImmutable($at.' 10:00:00 UTC'), new DateTimeImmutable('2027-11-08 10:00:00 UTC'));
        $revoked = $token('AAAAAAAAAAAA', 'ann', '2026-11-07');
        $revoked->revoke(new DateTimeImmutable('2026-11-08 10:00:00 UTC'));

        $used = $token('BBBBBBBBBBBB', 'ann', '2026-11-08');
        $used->recordUse(new DateTimeImmutable('2026-11-09 10:00:00 UTC'), '203.0.113.0');

        $this->tokens->save($revoked, $used, $token('CCCCCCCCCCCC', 'Ann', '2026-11-08'), $token('DDDDDDDDDDDD', new TokenOwner('organisation', 'ann'), '2026-11-08'));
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
