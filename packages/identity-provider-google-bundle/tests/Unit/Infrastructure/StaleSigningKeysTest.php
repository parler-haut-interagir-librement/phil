<?php

declare(strict_types=1);

namespace Phil\IdentityProviderGoogleBundle\Tests\Unit\Infrastructure;

use DateInterval;
use DateTimeImmutable;
use Phil\IdentityProviderGoogleBundle\Application\Event\SigningKeysServedStale;
use Phil\IdentityProviderGoogleBundle\Infrastructure\Cache\KeptCopies;
use Phil\IdentityProviderGoogleBundle\Infrastructure\Cache\ObservedLifetime;
use Phil\IdentityProviderGoogleBundle\Infrastructure\Cache\StaleSigningKeys;
use Phil\IdentityProviderGoogleBundle\Tests\Fixture\RecordingLogger;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LogLevel;
use RuntimeException;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\HttpClient\Exception\TransportException;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Contracts\Cache\ItemInterface;

#[CoversClass(StaleSigningKeys::class)]
#[CoversClass(KeptCopies::class)]
#[CoversClass(ObservedLifetime::class)]
#[CoversClass(SigningKeysServedStale::class)]
final class StaleSigningKeysTest extends TestCase
{
    private const int NOW = 1_795_176_000;

    private MockClock $clock;

    private ArrayAdapter $pool;

    private RecordingLogger $logger;

    /** @var list<SigningKeysServedStale> */
    private array $served = [];

    private StaleSigningKeys $keys;

    /** How many times Google was called. */
    private int $calls = 0;

    protected function setUp(): void
    {
        $this->clock = new MockClock('@'.self::NOW);
        $this->pool = new ArrayAdapter(clock: $this->clock);
        $this->logger = new RecordingLogger();
        $dispatcher = new EventDispatcher();
        $dispatcher->addListener(SigningKeysServedStale::class, function (SigningKeysServedStale $event): void {
            $this->served[] = $event;
        });
        $this->keys = new StaleSigningKeys($this->pool, SigningKeysServedStale::SIGN_IN, $this->clock, $this->logger, $dispatcher);
    }

    public function testFreshKeysAreReadFromGoogleOnceAndCached(): void
    {
        self::assertSame($this->jwks(1), $this->read($this->google(1)));
        self::assertSame($this->jwks(1), $this->read($this->google(2)));
        self::assertSame(1, $this->calls);
        self::assertSame([], $this->served);
        self::assertSame([], $this->logger->records);
    }

    public function testTheCopyIsServedWhenGoogleCannotBeReadOnceTheFreshnessEnds(): void
    {
        $this->read($this->google(1));
        $this->clock->sleep(3600);

        self::assertSame(['keys' => [['kid' => 'k1']], 'fetched_at' => self::NOW + 3600], $this->read($this->down()));
        self::assertEquals([new SigningKeysServedStale('sign-in', new DateTimeImmutable('@'.(self::NOW + 3600)), new DateTimeImmutable('@'.(self::NOW + 3600 + 86_400)))], $this->served);
        self::assertSame([['level' => LogLevel::WARNING, 'message' => "Google's sign-in signing keys, stale since 2026-11-20T13:00:00+00:00, could not be read again; the copy kept is served until 2026-11-21T13:00:00+00:00: Google is down"]], $this->logger->records);
    }

    public function testACopyServedIsCachedAMinuteBeforeGoogleIsTriedAgain(): void
    {
        $this->read($this->google(1));
        $this->clock->sleep(3600);
        $this->read($this->down());

        $this->clock->sleep(59);
        self::assertSame($this->jwks(1, self::NOW + 3600), $this->read($this->google(2)));
        self::assertSame(1, $this->calls);

        $this->clock->sleep(1);
        self::assertSame($this->jwks(2, self::NOW + 3660), $this->read($this->google(2)));
        self::assertSame(2, $this->calls);
    }

    public function testKeysReadAgainAreKeptInPlaceOfTheFormerCopy(): void
    {
        $this->read($this->google(1));
        $this->clock->sleep(3600);
        $this->read($this->google(2));
        $this->clock->sleep(3600);

        self::assertSame($this->jwks(2, self::NOW + 7200), $this->read($this->down()));
        self::assertSame(self::NOW + 7200, $this->served[0]->staleSince->getTimestamp());
    }

    public function testTheCopyIsServedUpToADayAfterTheEndOfItsFreshnessAndNeverBeyond(): void
    {
        $this->read($this->google(1));
        $this->clock->sleep(3600 + 86_400 - 1);

        self::assertSame($this->jwks(1, self::NOW + 3600 + 86_399), $this->read($this->down()));

        // Served for the one second left, not the minute.
        $this->clock->sleep(1);
        $this->expectExceptionObject(new AuthenticationException('Google is down'));
        $this->read($this->down());
    }

    public function testTheCopyIsNotServedOnceTheDayIsOver(): void
    {
        $this->read($this->google(1));
        $this->clock->sleep(3600 + 86_400);

        $this->expectExceptionObject(new AuthenticationException('Google is down'));
        $this->read($this->down());
    }

    public function testTheCopyIsGoneFromThePoolOnceTheDayIsOver(): void
    {
        $this->read($this->google(1));
        $this->clock->sleep(3600 + 86_400 - 1);
        self::assertCount(2, $this->pool->getValues());

        $this->clock->sleep(1);
        self::assertSame([], array_filter(array_keys($this->pool->getValues()), $this->pool->hasItem(...)));
    }

    public function testWithoutACopyTheFailureIsThrown(): void
    {
        $failure = new AuthenticationException('Google is down');

        try {
            $this->read(static fn (): never => throw $failure);
            self::fail('The failure was not thrown.');
        } catch (AuthenticationException $authenticationException) {
            self::assertSame($failure, $authenticationException);
        }

        self::assertSame([], $this->served);
        self::assertSame([], $this->logger->records);
    }

    public function testATransportFailureServesTheCopyToo(): void
    {
        $this->read($this->google(1));
        $this->clock->sleep(3600);

        self::assertSame($this->jwks(1, self::NOW + 3600), $this->read(static fn (): never => throw new TransportException('No route to host')));
        self::assertStringEndsWith(': No route to host', $this->logger->records[0]['message']);
    }

    public function testAnotherFailureIsNotHidden(): void
    {
        $this->read($this->google(1));
        $this->clock->sleep(3600);

        $this->expectExceptionObject(new RuntimeException('A bug'));
        $this->read(static fn (): never => throw new RuntimeException('A bug'));
    }

    public function testACopyThatIsNotOneIsNotServed(): void
    {
        foreach (['not an array', ['value' => $this->jwks(1)], ['value' => $this->jwks(1), 'fresh_until' => '1795179600']] as $copy) {
            $this->pool->clear();
            $this->pool->save($this->pool->getItem($this->copyKey('oidc_jwks.test'))->set($copy));

            try {
                $this->read($this->down());
                self::fail('A copy that is not one was served.');
            } catch (AuthenticationException) {
                self::assertSame([], $this->served);
            }
        }
    }

    public function testACopyWithoutAValueServesNone(): void
    {
        $this->pool->save($this->pool->getItem($this->copyKey('oidc_jwks.test'))->set(['fresh_until' => self::NOW]));

        self::assertNull($this->read($this->down()));
    }

    public function testAValueOtherThanAVerifiersIsServedAsKept(): void
    {
        $this->read(static function (ItemInterface $item): string {
            $item->expiresAfter(60);

            return 'a document';
        });
        $this->clock->sleep(60);

        self::assertSame('a document', $this->read($this->down()));
        self::assertCount(1, $this->served);
    }

    public function testAKeptArrayWithoutATimeOfReadingIsServedAsKept(): void
    {
        $this->read(static function (ItemInterface $item): array {
            $item->expiresAfter(60);

            return ['keys' => []];
        });
        $this->clock->sleep(60);

        self::assertSame(['keys' => []], $this->read($this->down()));
    }

    public function testTheCopyIsKeptUnderAKeyOfItsOwnUntilTheEndOfTheDay(): void
    {
        $this->read($this->google(1));

        $copy = $this->pool->getItem($this->copyKey('oidc_jwks.test'));
        self::assertTrue($copy->isHit());
        self::assertSame(['value' => $this->jwks(1), 'fresh_until' => self::NOW + 3600], $copy->get());
        self::assertSame((float) (self::NOW + 3600 + 86_400), $copy->getMetadata()[ItemInterface::METADATA_EXPIRY]);
        self::assertFalse($this->pool->getItem($this->copyKey('oidc_jwks.other'))->isHit());
    }

    public function testTheFreshnessIsReadFromAnExpiryGivenAsAnInterval(): void
    {
        $this->read(function (ItemInterface $item): array {
            $item->expiresAfter(new DateInterval('PT2H'));

            return $this->jwks(1);
        });
        $this->clock->sleep(7200);

        $this->read($this->down());
        self::assertSame(self::NOW + 7200, $this->served[0]->staleSince->getTimestamp());
    }

    public function testTheFreshnessIsReadFromAnExpiryGivenAsADate(): void
    {
        $this->read(function (ItemInterface $item): array {
            $item->expiresAt(new DateTimeImmutable('@'.(self::NOW + 120)));

            return $this->jwks(1);
        });
        $this->clock->sleep(120);

        $this->read($this->down());
        self::assertSame(self::NOW + 120, $this->served[0]->staleSince->getTimestamp());
    }

    public function testKeysWithoutAnExpiryAreStaleFromTheMomentTheyWereRead(): void
    {
        $this->read(function (ItemInterface $item): array {
            $item->expiresAt(new DateTimeImmutable('@'.(self::NOW + 120)))->expiresAt(null);

            return $this->jwks(1);
        });
        $this->keys->delete('oidc_jwks.test');

        $this->read($this->down());
        self::assertSame(self::NOW, $this->served[0]->staleSince->getTimestamp());

        $this->read(function (ItemInterface $item): array {
            $item->expiresAfter(120)->expiresAfter(null);

            return $this->jwks(1);
        }, \INF);
        $this->clock->sleep(10);
        $this->keys->delete('oidc_jwks.test');
        $this->read($this->down());
        self::assertSame(self::NOW, $this->served[1]->staleSince->getTimestamp());
    }

    public function testABetaOfInfinityReadsGoogleAgain(): void
    {
        $this->read($this->google(1));

        self::assertSame($this->jwks(2), $this->read($this->google(2), \INF));
    }

    public function testTheMetadataOfTheItemIsGiven(): void
    {
        $metadata = null;
        $this->keys->get('oidc_jwks.test', $this->google(1), null, $metadata);
        $this->keys->get('oidc_jwks.test', $this->google(1), null, $metadata);

        self::assertIsArray($metadata);
        self::assertSame((float) (self::NOW + 3600), $metadata[ItemInterface::METADATA_EXPIRY]);
    }

    public function testDeleteRemovesTheFreshKeysAndKeepsTheCopy(): void
    {
        $this->read($this->google(1));

        self::assertTrue($this->keys->delete('oidc_jwks.test'));
        self::assertFalse($this->pool->hasItem('oidc_jwks.test'));
        self::assertTrue($this->pool->hasItem($this->copyKey('oidc_jwks.test')));
    }

    public function testTheSaveFlagOfTheComputationIsHonoured(): void
    {
        $this->keys->get('oidc_jwks.test', function (ItemInterface $item, bool &$save): array {
            $save = false;
            ++$this->calls;

            return $this->jwks(1);
        });
        $this->read($this->google(1));

        self::assertSame(2, $this->calls);
    }

    public function testAValueNotSavedIsNotKeptAsACopy(): void
    {
        $this->read($this->google(1));
        $this->clock->sleep(3600);
        $this->keys->get('oidc_jwks.test', function (ItemInterface $item, bool &$save): array {
            $save = false;
            $item->expiresAfter(3600);

            return $this->jwks(2);
        });

        self::assertSame($this->jwks(1, self::NOW + 3600), $this->read($this->down()));
        self::assertSame(self::NOW + 3600, $this->served[0]->staleSince->getTimestamp());
    }

    public function testACopyServedIsCachedEvenWhenTheComputationAskedOtherwiseBeforeItFailed(): void
    {
        $this->read($this->google(1));
        $this->clock->sleep(3600);
        $this->read($this->downAskingNotToSave());

        self::assertSame($this->jwks(1, self::NOW + 3600), $this->read($this->google(2)));
        self::assertSame(1, $this->calls);
    }

    public function testTheConstantsAreThoseOfTheCopiesKept(): void
    {
        self::assertSame(86_400, StaleSigningKeys::GRACE);
        self::assertSame(60, StaleSigningKeys::RETRY);
    }

    public function testWithoutALoggerNorADispatcherTheCopyIsStillServed(): void
    {
        $keys = new StaleSigningKeys($this->pool, SigningKeysServedStale::RISC, $this->clock);
        $keys->get('oidc_jwks.test', $this->google(1));

        $this->clock->sleep(3600);

        self::assertSame($this->jwks(1, self::NOW + 3600), $keys->get('oidc_jwks.test', $this->down()));
    }

    /**
     * @param callable(ItemInterface, bool): mixed $compute
     */
    private function read(callable $compute, ?float $beta = null): mixed
    {
        return $this->keys->get('oidc_jwks.test', $compute, $beta);
    }

    /**
     * Google answering with the keys numbered `$n`, fresh for an hour, as Symfony's verifier caches them.
     *
     * @return callable(ItemInterface): array{keys: list<array{kid: string}>, fetched_at: int}
     */
    private function google(int $n): callable
    {
        return function (ItemInterface $item) use ($n): array {
            ++$this->calls;
            $item->expiresAfter(3600);

            return $this->jwks($n, $this->clock->now()->getTimestamp());
        };
    }

    /**
     * Google failing to answer, as Symfony's verifier reports it.
     *
     * @return callable(ItemInterface): mixed
     */
    private function down(): callable
    {
        return static function (): never {
            throw new AuthenticationException('Google is down');
        };
    }

    /**
     * Google failing to answer, the computation having asked first that nothing be saved.
     *
     * @return callable(ItemInterface, bool): mixed
     */
    private function downAskingNotToSave(): callable
    {
        return static function (ItemInterface $item, bool &$save): never {
            $save = false;

            throw new AuthenticationException('Google is down');
        };
    }

    /**
     * @return array{keys: list<array{kid: string}>, fetched_at: int}
     */
    private function jwks(int $n, int $fetchedAt = self::NOW): array
    {
        return ['keys' => [['kid' => 'k'.$n]], 'fetched_at' => $fetchedAt];
    }

    private function copyKey(string $key): string
    {
        return 'phil_idp_google.stale_keys.'.hash('xxh128', $key);
    }
}
