<?php

declare(strict_types=1);

namespace Phil\UserSecretsBundle\Tests\Unit\Infrastructure;

use Closure;
use DateTimeImmutable;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Column;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\SchemaTool;
use Override;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use Phil\PrivacyBundle\Infrastructure\Testing\AssertsRawErasure;
use Phil\PrivacyBundle\Infrastructure\Testing\PersonalColumns;
use Phil\UserSecretsBundle\Application\Audit\AuditTrail;
use Phil\UserSecretsBundle\Application\Exception\RefreshInTransaction;
use Phil\UserSecretsBundle\Application\Exception\SecretNotFound;
use Phil\UserSecretsBundle\Application\SecretAccess;
use Phil\UserSecretsBundle\Application\UserSecrets;
use Phil\UserSecretsBundle\Domain\Contract\StoredSecretRepository;
use Phil\UserSecretsBundle\Domain\Credential\ApiKey;
use Phil\UserSecretsBundle\Domain\Credential\CredentialKind;
use Phil\UserSecretsBundle\Domain\Credential\OAuthToken;
use Phil\UserSecretsBundle\Domain\Model\StoredSecret;
use Phil\UserSecretsBundle\Domain\ValueObject\Owner;
use Phil\UserSecretsBundle\Domain\ValueObject\SealedSecret;
use Phil\UserSecretsBundle\Domain\ValueObject\SecretName;
use Phil\UserSecretsBundle\Domain\ValueObject\ServiceName;
use Phil\UserSecretsBundle\Infrastructure\Doctrine\DoctrineStoredSecretRepository;
use Phil\UserSecretsBundle\Infrastructure\Privacy\UserSecretsPrivacy;
use Phil\UserSecretsBundle\Tests\Unit\Fixture\FixedRefresher;
use Phil\UserSecretsBundle\Tests\Unit\Fixture\Keys;
use Phil\UserSecretsBundle\Tests\Unit\Fixture\RecordingRevoker;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Component\Clock\MockClock;

/**
 * The store on SQLite in memory, its table created from the mapping, each row read back with the entity manager
 * cleared.
 */
#[CoversClass(DoctrineStoredSecretRepository::class)]
#[CoversClass(UserSecretsPrivacy::class)]
#[CoversClass(StoredSecret::class)]
final class DoctrineRepositoryTest extends RepositoryTestCase
{
    use AssertsRawErasure;

    private ?EntityManager $entityManager = null;

    public function testTheErasureLeavesNoSecretOfTheOwnerInTheRawRows(): void
    {
        $clock = new MockClock('2026-11-06 10:00:00 UTC');
        $secrets = new UserSecrets($this->repository(), Keys::envelope(), new AuditTrail($clock), $clock);
        $secrets->store(Owner::fromString('member-ada'), SecretName::fromString('openai'), ServiceName::fromString('openai'), ApiKey::of('sk-ada-secret'));
        $secrets->store(Owner::fromString('member-ada'), SecretName::fromString('github'), ServiceName::fromString('github'), ApiKey::of('gh-ada-secret'));
        $secrets->store(Owner::fromString('member-2'), SecretName::fromString('openai'), ServiceName::fromString('openai'), ApiKey::of('sk-other'));
        $this->clear();
        $connection = $this->entityManager?->getConnection() ?? self::fail('On Doctrine.');

        self::assertErasureLeavesNoPersonalValue(
            $connection,
            new UserSecretsPrivacy($secrets),
            DataSubject::fromString('member-ada'),
            PersonalColumns::named(StoredSecret::TABLE, StoredSecret::TABLE, ['owner', 'ciphertext'], ['owner' => 'member-ada']),
        );
        self::assertSame(['member-2'], $connection->fetchFirstColumn('SELECT owner FROM '.StoredSecret::TABLE));
    }

    public function testTheTableIsKeyedByOwnerAndName(): void
    {
        $this->repository();
        $schema = $this->entityManager?->getConnection()->createSchemaManager()->introspectSchema();

        self::assertNotNull($schema);
        $table = $schema->getTable(StoredSecret::TABLE);
        self::assertSame(['owner', 'name'], $table->getPrimaryKey()?->getColumns());
        self::assertSame([
            'owner' => [255, true], 'name' => [64, true], 'service' => [64, true], 'kind' => [16, true], 'key_id' => [32, true],
            'ciphertext' => [null, true], 'format' => [null, false], 'expires_at' => [null, false], 'created_at' => [null, true], 'updated_at' => [null, true],
            'last_used_at' => [null, false], 'revoked_at' => [null, false], 'consent' => [32, false],
        ], array_merge(...array_map(static fn (Column $column): array => [$column->getName() => [$column->getLength(), $column->getNotnull()]], $table->getColumns())));
    }

    public function testATableWhoseCollationFoldsCaseNeverHandsOutTheRowOfAnotherOwner(): void
    {
        $repository = $this->repository(foldingCase: true);
        $repository->save(
            StoredSecret::seal(Owner::fromString('Alice'), SecretName::fromString('github'), ServiceName::fromString('github'), CredentialKind::ApiKey, new SealedSecret('k1', base64_encode("\3alice")), null, new DateTimeImmutable('@1000')),
            StoredSecret::seal(Owner::fromString('Alice'), SecretName::fromString('openai'), ServiceName::fromString('openai'), CredentialKind::ApiKey, new SealedSecret('k1', base64_encode("\3alice")), null, new DateTimeImmutable('@1000')),
            StoredSecret::seal(Owner::fromString('alice'), SecretName::fromString('zed'), ServiceName::fromString('zed'), CredentialKind::ApiKey, new SealedSecret('k1', base64_encode("\3alice")), null, new DateTimeImmutable('@1000')),
        );
        $this->clear();
        self::assertEquals(3, $this->entityManager?->getConnection()->fetchOne('SELECT COUNT(*) FROM '.StoredSecret::TABLE." WHERE owner = 'ALICE'"), 'the table folds case');

        self::assertNull($repository->get(Owner::fromString('alice'), SecretName::fromString('openai')));
        self::assertNull($repository->fresh(Owner::fromString('alice'), SecretName::fromString('github')));
        self::assertSame(['zed'], array_map(static fn (StoredSecret $secret): string => $secret->name()->value, $repository->ofOwner(Owner::fromString('alice'))));
        self::assertSame('Alice', $repository->get(Owner::fromString('Alice'), SecretName::fromString('openai'))?->owner()->value);
    }

    public function testAFreshReadSeesWhatAnotherProcessWroteToAnEntityTheManagerHolds(): void
    {
        $repository = $this->repository();
        $repository->save($this->row('k1', base64_encode("\3first")));

        $held = $repository->get(Owner::fromString('member-1'), SecretName::fromString('openai'));
        self::assertNotNull($held);

        $this->entityManager?->getConnection()->executeStatement('UPDATE '.StoredSecret::TABLE.' SET key_id = ?', ['k9']);

        self::assertSame('k1', $held->sealed()->keyId, 'the manager still holds the old state');
        self::assertSame($held, $repository->fresh(Owner::fromString('member-1'), SecretName::fromString('openai')));
        self::assertSame('k9', $held->sealed()->keyId);
    }

    public function testAReplacementThatLostTheRaceLeavesTheEntityWhatTheOtherProcessWrote(): void
    {
        $repository = $this->repository();
        $repository->save($this->row('k1', base64_encode("\3first")));

        $held = $repository->get(Owner::fromString('member-1'), SecretName::fromString('openai'));
        self::assertNotNull($held);
        $previous = $held->sealed();

        $this->entityManager?->getConnection()->executeStatement('UPDATE '.StoredSecret::TABLE.' SET ciphertext = ?, key_id = ?', [base64_encode("\3other"), 'k8']);
        $held->reseal(ServiceName::fromString('openai'), CredentialKind::ApiKey, new SealedSecret('k2', base64_encode("\3mine")), null, new DateTimeImmutable('@2000'));

        self::assertFalse($repository->replace($held, $previous));
        self::assertSame(['k8', base64_encode("\3other")], [$held->sealed()->keyId, $held->sealed()->ciphertext]);
    }

    public function testARowDeletedByAnotherProcessIsNoLongerHandedOut(): void
    {
        $repository = $this->repository();
        $repository->save($this->row('k1', base64_encode("\3first")));

        $held = $repository->get(Owner::fromString('member-1'), SecretName::fromString('openai'));
        self::assertNotNull($held);
        $this->entityManager?->getConnection()->executeStatement('DELETE FROM '.StoredSecret::TABLE);

        self::assertNull($repository->fresh(Owner::fromString('member-1'), SecretName::fromString('openai')));
        self::assertFalse($this->entityManager?->contains($held));
        self::assertNull($repository->get(Owner::fromString('member-1'), SecretName::fromString('openai')));
    }

    public function testAReplacementOfADeletedRowLeavesTheManager(): void
    {
        $repository = $this->repository();
        $repository->save($this->row('k1', base64_encode("\3first")));

        $held = $repository->get(Owner::fromString('member-1'), SecretName::fromString('openai'));
        self::assertNotNull($held);
        $previous = $held->sealed();
        $this->entityManager?->getConnection()->executeStatement('DELETE FROM '.StoredSecret::TABLE);

        self::assertFalse($repository->replace($held, $previous));
        self::assertFalse($this->entityManager?->contains($held));
    }

    public function testATokenRemovedWhileItsServiceAnsweredIsNotHandedOut(): void
    {
        [$secrets, $refresher, $revoker] = $this->expiredToken(function (): void {
            $this->entityManager?->getConnection()->executeStatement('DELETE FROM '.StoredSecret::TABLE);
        });

        try {
            $secrets->accessToken(SecretAccess::forTaskOf(Owner::fromString('member-1'), 'sync'), SecretName::fromString('github'));
            self::fail('The token of a removed secret was handed out.');
        } catch (SecretNotFound) {
            self::assertCount(1, $refresher->refreshed);
            self::assertSame(['new'], $revoker->revoked);
        }
    }

    public function testATokenIsNotRefreshedInATransactionTheCallerCouldRollBack(): void
    {
        [$secrets, $refresher] = $this->expiredToken();
        $access = SecretAccess::forTaskOf(Owner::fromString('member-1'), 'sync');
        $this->entityManager?->beginTransaction();

        try {
            $secrets->accessToken($access, SecretName::fromString('github'));
            self::fail('A token was refreshed in a transaction.');
        } catch (RefreshInTransaction $refreshInTransaction) {
            self::assertSame('The OAuth token "github" is due for a refresh, which a rollback of the current transaction would lose: call accessToken() before the transaction begins.', $refreshInTransaction->getMessage());
            self::assertSame([], $refresher->refreshed);
        }

        $this->entityManager?->rollback();
        self::assertSame('new', $secrets->accessToken($access, SecretName::fromString('github'))->accessToken->reveal());

        $this->entityManager?->beginTransaction();
        self::assertSame('new', $secrets->accessToken($access, SecretName::fromString('github'))->accessToken->reveal(), 'a valid token is read in a transaction');
        $this->entityManager?->rollback();
    }

    public function testAValueThatIsNotBase64IsKeptWithNoFormat(): void
    {
        $repository = $this->repository();
        $repository->save($this->row('k1', base64_encode("\3first")));

        $held = $repository->get(Owner::fromString('member-1'), SecretName::fromString('openai'));
        self::assertNotNull($held);
        $previous = $held->sealed();
        $held->reseal(ServiceName::fromString('openai'), CredentialKind::ApiKey, new SealedSecret('k1', '%%%%'), null, new DateTimeImmutable('@2000'));

        self::assertTrue($repository->replace($held, $previous));
        self::assertNull($this->entityManager?->getConnection()->fetchOne('SELECT format FROM '.StoredSecret::TABLE));
    }

    public function testTheInstantsAreKeptInUtc(): void
    {
        $repository = $this->repository();
        date_default_timezone_set('America/Toronto');
        $secret = StoredSecret::seal(Owner::fromString('member-1'), SecretName::fromString('openai'), ServiceName::fromString('openai'), CredentialKind::ApiKey, new SealedSecret('k1', base64_encode("\3first")), new DateTimeImmutable('2026-07-01 09:00:00'), new DateTimeImmutable('2026-07-01 08:00:00'));
        $repository->save($secret);

        $previous = $secret->sealed();
        $secret->reseal(ServiceName::fromString('openai'), CredentialKind::ApiKey, new SealedSecret('k1', base64_encode("\3second")), new DateTimeImmutable('2026-12-01 09:00:00'), new DateTimeImmutable('2026-12-01 08:00:00'));
        self::assertTrue($repository->replace($secret, $previous));

        self::assertSame(['2026-12-01 14:00:00', '2026-07-01 12:00:00', '2026-12-01 13:00:00'], $this->entityManager?->getConnection()->fetchNumeric('SELECT expires_at, created_at, updated_at FROM '.StoredSecret::TABLE));
        self::assertSame('UTC', $repository->fresh(Owner::fromString('member-1'), SecretName::fromString('openai'))?->createdAt()->getTimezone()->getName());
    }

    /**
     * @param ?Closure(): void $meanwhile what another process does while the service answers
     *
     * @return array{UserSecrets, FixedRefresher, RecordingRevoker}
     */
    private function expiredToken(?Closure $meanwhile = null): array
    {
        $clock = new MockClock('@1000');
        $refresher = new FixedRefresher('github', OAuthToken::of('new', 'rt-new', new DateTimeImmutable('@5000')), $meanwhile);
        $revoker = new RecordingRevoker('github');
        $secrets = new UserSecrets($this->repository(), Keys::envelope(), new AuditTrail($clock), $clock, [$refresher], 60, [$revoker]);
        $secrets->store(Owner::fromString('member-1'), SecretName::fromString('github'), ServiceName::fromString('github'), OAuthToken::of('old', 'rt', new DateTimeImmutable('@900')));

        return [$secrets, $refresher, $revoker];
    }

    private function row(string $keyId, string $ciphertext): StoredSecret
    {
        return StoredSecret::seal(Owner::fromString('member-1'), SecretName::fromString('openai'), ServiceName::fromString('openai'), CredentialKind::ApiKey, new SealedSecret($keyId, $ciphertext), null, new DateTimeImmutable('@1000'));
    }

    /**
     * @param bool $foldingCase whether the owner compares as `NOCASE`, as a table under a collation that folds case
     */
    #[Override]
    protected function repository(bool $foldingCase = false): StoredSecretRepository
    {
        $configuration = ORMSetup::createAttributeMetadataConfig([\dirname(__DIR__, 3).'/src/Domain/Model'], true);
        $configuration->enableNativeLazyObjects(true);

        $this->entityManager = new EntityManager(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]), $configuration);

        if ($foldingCase) {
            $this->entityManager->getClassMetadata(StoredSecret::class)->getFieldMapping('owner')->options = ['collation' => 'NOCASE'];
        }

        new SchemaTool($this->entityManager)->createSchema($this->entityManager->getMetadataFactory()->getAllMetadata());

        return new DoctrineStoredSecretRepository($this->entityManager);
    }

    #[Override]
    protected function clear(): void
    {
        $this->entityManager?->clear();
    }
}
