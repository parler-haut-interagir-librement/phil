<?php

declare(strict_types=1);

namespace Phil\UserSecretsBundle\Tests\Unit\Application;

use DateTimeImmutable;
use Phil\UserSecretsBundle\Application\Audit\AuditTrail;
use Phil\UserSecretsBundle\Application\SecretVerification;
use Phil\UserSecretsBundle\Application\UserSecrets;
use Phil\UserSecretsBundle\Application\VerificationReport;
use Phil\UserSecretsBundle\Domain\Credential\ApiKey;
use Phil\UserSecretsBundle\Domain\Credential\CredentialKind;
use Phil\UserSecretsBundle\Domain\Exception\InvalidSecret;
use Phil\UserSecretsBundle\Domain\Model\StoredSecret;
use Phil\UserSecretsBundle\Domain\ValueObject\Owner;
use Phil\UserSecretsBundle\Domain\ValueObject\SealedSecret;
use Phil\UserSecretsBundle\Domain\ValueObject\SecretName;
use Phil\UserSecretsBundle\Domain\ValueObject\ServiceName;
use Phil\UserSecretsBundle\Infrastructure\Console\VerifySecretsCommand;
use Phil\UserSecretsBundle\Tests\Unit\Fixture\DetachedRepository;
use Phil\UserSecretsBundle\Tests\Unit\Fixture\Keys;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

#[CoversClass(SecretVerification::class)]
#[CoversClass(VerificationReport::class)]
#[CoversClass(VerifySecretsCommand::class)]
final class SecretVerificationTest extends TestCase
{
    #[TestWith([1])]
    #[TestWith([2])]
    #[TestWith([100])]
    public function testEverySecretIsOpenedAndThoseThatDoNotAreNamedWithoutWriting(int $batchSize): void
    {
        $repository = $this->repository();
        $before = $this->rows($repository);

        $report = new SecretVerification($repository, Keys::envelope('k2'))->verify($batchSize);

        self::assertEquals(new VerificationReport(2, [
            ['owner' => Owner::fromString('member-1'), 'name' => SecretName::fromString('b'), 'keyId' => 'k1'],
            ['owner' => Owner::fromString('member-2'), 'name' => SecretName::fromString('d'), 'keyId' => 'gone'],
        ]), $report);
        self::assertSame($before, $this->rows($repository));
    }

    public function testABatchHoldsAtLeastOneSecret(): void
    {
        $this->expectExceptionObject(InvalidSecret::because('A verification batch holds at least one secret.'));

        new SecretVerification(new DetachedRepository(), Keys::envelope())->verify(0);
    }

    public function testTheCommandNamesTheSecretsThatDoNotOpenAndFails(): void
    {
        $tester = new CommandTester(new VerifySecretsCommand(new SecretVerification($this->repository(), Keys::envelope('k2'))));

        self::assertSame(Command::FAILURE, $tester->execute(['--batch' => '1']));
        self::assertSame("2 secrets open.\n2 secrets do not open:\n  member-1 / b (k1)\n  member-2 / d (gone)\n", $tester->getDisplay());

        foreach (['0', 'many'] as $batch) {
            self::assertSame(Command::INVALID, $tester->execute(['--batch' => $batch]));
            self::assertSame("The batch is a whole number of at least 1.\n", $tester->getDisplay());
        }
    }

    public function testTheCommandSucceedsWhenEverySecretOpens(): void
    {
        $tester = new CommandTester(new VerifySecretsCommand(new SecretVerification(new DetachedRepository(), Keys::envelope())));

        self::assertSame(Command::SUCCESS, $tester->execute([]));
        self::assertSame("0 secrets open.\n", $tester->getDisplay());
    }

    /**
     * Two secrets under two keys, one altered, one of a key that is gone, and a revoked one, which holds no value.
     */
    private function repository(): DetachedRepository
    {
        $repository = new DetachedRepository();
        $clock = new MockClock('@1000');
        $service = ServiceName::fromString('openai');
        new UserSecrets($repository, Keys::envelope('k1'), new AuditTrail($clock), $clock)->store(Owner::fromString('member-1'), SecretName::fromString('a'), $service, ApiKey::of('sk-a'));
        $secrets = new UserSecrets($repository, Keys::envelope('k2'), new AuditTrail($clock), $clock);
        $secrets->store(Owner::fromString('member-2'), SecretName::fromString('c'), $service, ApiKey::of('sk-c'));
        $secrets->store(Owner::fromString('member-2'), SecretName::fromString('e'), $service, ApiKey::of('sk-e'));
        $secrets->revoke(Owner::fromString('member-2'), SecretName::fromString('e'));

        foreach ([['member-1', 'b', 'k1'], ['member-2', 'd', 'gone']] as [$owner, $name, $key]) {
            $repository->save(StoredSecret::seal(Owner::fromString($owner), SecretName::fromString($name), $service, CredentialKind::ApiKey, new SealedSecret($key, base64_encode("\1old")), null, new DateTimeImmutable('@1000')));
        }

        return $repository;
    }

    private function rows(DetachedRepository $repository): string
    {
        return serialize([$repository->ofOwner(Owner::fromString('member-1')), $repository->ofOwner(Owner::fromString('member-2'))]);
    }
}
