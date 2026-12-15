<?php

declare(strict_types=1);

namespace Phil\UserSecretsBundle\Tests\Unit\Application;

use DateTimeImmutable;
use Override;
use Phil\UserSecretsBundle\Application\Audit\AuditTrail;
use Phil\UserSecretsBundle\Application\Contract\RefreshLock;
use Phil\UserSecretsBundle\Application\Exception\SecretNotFound;
use Phil\UserSecretsBundle\Application\SecretAccess;
use Phil\UserSecretsBundle\Application\UserSecrets;
use Phil\UserSecretsBundle\Domain\Credential\ApiKey;
use Phil\UserSecretsBundle\Domain\Credential\OAuthToken;
use Phil\UserSecretsBundle\Domain\Model\StoredSecret;
use Phil\UserSecretsBundle\Domain\ValueObject\Owner;
use Phil\UserSecretsBundle\Domain\ValueObject\SecretName;
use Phil\UserSecretsBundle\Domain\ValueObject\ServiceName;
use Phil\UserSecretsBundle\Tests\Unit\Fixture\CaseFoldingRepository;
use Phil\UserSecretsBundle\Tests\Unit\Fixture\FixedRefresher;
use Phil\UserSecretsBundle\Tests\Unit\Fixture\Keys;
use Phil\UserSecretsBundle\Tests\Unit\Fixture\RecordingAuditor;
use Phil\UserSecretsBundle\Tests\Unit\Fixture\RecordingLock;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

/**
 * The owners `Alice` and `alice` over a store whose collation folds case: neither reaches the other's secrets.
 */
#[CoversClass(UserSecrets::class)]
#[CoversClass(StoredSecret::class)]
final class CaseFoldingStoreTest extends TestCase
{
    private CaseFoldingRepository $repository;

    private MockClock $clock;

    private RecordingAuditor $auditor;

    #[Override]
    protected function setUp(): void
    {
        $this->repository = new CaseFoldingRepository();
        $this->clock = new MockClock('@1000');
        $this->auditor = new RecordingAuditor();
        $this->secrets()->store($this->alice(), SecretName::fromString('openai'), ServiceName::fromString('openai'), ApiKey::of('sk-alice'));
        $this->auditor->events = [];
    }

    public function testATaskOfTheOtherOwnerDoesNotFindTheSecret(): void
    {
        $this->expectException(SecretNotFound::class);

        $this->secrets()->reveal(SecretAccess::forTaskOf($this->lowerAlice(), 'curious'), SecretName::fromString('openai'));
    }

    public function testTheOtherOwnerNeitherReplacesNorRemovesTheSecret(): void
    {
        $secrets = $this->secrets();

        self::assertFalse($secrets->remove($this->lowerAlice(), SecretName::fromString('openai')));
        $secrets->store($this->lowerAlice(), SecretName::fromString('openai'), ServiceName::fromString('openai'), ApiKey::of('sk-lower'));

        self::assertSame('sk-alice', $secrets->apiKey(SecretAccess::forTaskOf($this->alice(), 'drafting'), SecretName::fromString('openai'))->key->reveal());
    }

    public function testErasingTheOtherOwnerLeavesTheSecrets(): void
    {
        $secrets = $this->secrets();
        $secrets->store($this->lowerAlice(), SecretName::fromString('zed'), ServiceName::fromString('zed'), ApiKey::of('sk-lower'));

        self::assertSame(1, $secrets->eraseOwner($this->lowerAlice()));

        self::assertSame(['erased alice/zed'], \array_slice($this->auditor->lines(), -1));
        self::assertSame('sk-alice', $secrets->apiKey(SecretAccess::forTaskOf($this->alice(), 'drafting'), SecretName::fromString('openai'))->key->reveal());
    }

    public function testATokenRemovedWhileTheProcessWaitedForTheLockIsNotTakenFromTheOtherOwner(): void
    {
        $github = SecretName::fromString('github');
        $this->secrets()->store($this->lowerAlice(), $github, ServiceName::fromString('github'), OAuthToken::of('at-lower', 'rt-lower', new DateTimeImmutable('@900')));
        $this->secrets()->store($this->alice(), $github, ServiceName::fromString('github'), OAuthToken::of('at-alice', 'rt-alice', new DateTimeImmutable('@900')));
        $refresher = new FixedRefresher('github', OAuthToken::of('new', null, new DateTimeImmutable('@5000')));
        $lock = new RecordingLock(function () use ($github): void {
            $this->secrets()->remove($this->lowerAlice(), $github);
        });

        try {
            $this->secrets($refresher, $lock)->accessToken(SecretAccess::forTaskOf($this->lowerAlice(), 'syncing'), $github);
            self::fail('The token of another owner was handed out.');
        } catch (SecretNotFound) {
            self::assertSame([], $refresher->refreshed);
        }
    }

    private function secrets(?FixedRefresher $refresher = null, ?RefreshLock $lock = null): UserSecrets
    {
        return new UserSecrets($this->repository, Keys::envelope(), new AuditTrail($this->clock, [$this->auditor]), $this->clock, $refresher instanceof FixedRefresher ? [$refresher] : [], 60, [], $lock);
    }

    private function alice(): Owner
    {
        return Owner::fromString('Alice');
    }

    private function lowerAlice(): Owner
    {
        return Owner::fromString('alice');
    }
}
