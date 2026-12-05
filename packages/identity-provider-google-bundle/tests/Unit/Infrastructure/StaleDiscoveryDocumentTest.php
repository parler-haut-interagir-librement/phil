<?php

declare(strict_types=1);

namespace Phil\IdentityProviderGoogleBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Phil\IdentityProviderGoogleBundle\Application\Event\DiscoveryDocumentServedStale;
use Phil\IdentityProviderGoogleBundle\Application\GoogleSettings;
use Phil\IdentityProviderGoogleBundle\Infrastructure\Cache\KeptCopies;
use Phil\IdentityProviderGoogleBundle\Infrastructure\Cache\ObservedLifetime;
use Phil\IdentityProviderGoogleBundle\Infrastructure\Cache\StaleDiscoveryDocument;
use Phil\IdentityProviderGoogleBundle\Tests\Fixture\FakeGoogle;
use Phil\IdentityProviderGoogleBundle\Tests\Fixture\RecordingLogger;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LogLevel;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Http\Oidc\OidcDiscovery;
use Symfony\Contracts\Cache\ItemInterface;

#[CoversClass(StaleDiscoveryDocument::class)]
#[CoversClass(KeptCopies::class)]
#[CoversClass(ObservedLifetime::class)]
#[CoversClass(DiscoveryDocumentServedStale::class)]
final class StaleDiscoveryDocumentTest extends TestCase
{
    private const int NOW = FakeGoogle::NOW;

    private const string KEY = 'phil_identity_provider_google.discovery';

    private MockClock $clock;

    private ArrayAdapter $pool;

    private RecordingLogger $logger;

    /** @var list<DiscoveryDocumentServedStale> */
    private array $served = [];

    private StaleDiscoveryDocument $cache;

    private FakeGoogle $google;

    protected function setUp(): void
    {
        $this->clock = new MockClock('@'.self::NOW);
        $this->pool = new ArrayAdapter(clock: $this->clock);
        $this->logger = new RecordingLogger();
        $dispatcher = new EventDispatcher();
        $dispatcher->addListener(DiscoveryDocumentServedStale::class, function (DiscoveryDocumentServedStale $event): void {
            $this->served[] = $event;
        });
        $this->cache = new StaleDiscoveryDocument($this->pool, DiscoveryDocumentServedStale::SIGN_IN, $this->clock, $this->logger, $dispatcher);
        $this->google = new FakeGoogle();
    }

    public function testTheDocumentIsReadFromGoogleOnceAndCachedADay(): void
    {
        self::assertSame('https://accounts.google.com/o/oauth2/v2/auth', $this->discovery()->getSecureEndpoint('authorization_endpoint'));
        $this->clock->sleep(86_399);
        self::assertSame('https://accounts.google.com/o/oauth2/v2/auth', $this->discovery()->getSecureEndpoint('authorization_endpoint'));

        self::assertSame(1, $this->requests());
        self::assertSame([], $this->served);
        self::assertSame([], $this->logger->records);
    }

    public function testTheCopyIsServedWhenGoogleCannotBeReadOnceTheDayEnds(): void
    {
        $this->discovery()->getConfiguration();
        $this->down();
        $this->clock->sleep(86_400);

        self::assertSame('https://www.googleapis.com/oauth2/v3/certs', $this->discovery()->getSecureEndpoint('jwks_uri'));
        self::assertEquals([new DiscoveryDocumentServedStale('sign-in', new DateTimeImmutable('@'.(self::NOW + 86_400)), new DateTimeImmutable('@'.(self::NOW + 172_800)))], $this->served);
        self::assertCount(1, $this->logger->records);
        self::assertSame(LogLevel::WARNING, $this->logger->records[0]['level']);
        self::assertStringStartsWith("Google's sign-in discovery document, stale since 2026-11-21T12:00:00+00:00, could not be read again; the copy kept is served until 2026-11-22T12:00:00+00:00: The OIDC discovery document could not be fetched from \"https://accounts.google.com/.well-known/openid-configuration\"", $this->logger->records[0]['message']);
    }

    public function testACopyServedIsCachedAMinuteBeforeGoogleIsTriedAgain(): void
    {
        $this->discovery()->getConfiguration();
        $this->down();
        $this->clock->sleep(86_400);
        $this->discovery()->getConfiguration();

        $this->clock->sleep(59);
        $this->discovery()->getConfiguration();
        self::assertSame(2, $this->requests());

        $this->clock->sleep(1);
        $this->discovery()->getConfiguration();
        self::assertSame(3, $this->requests());
        self::assertCount(2, $this->served);
    }

    public function testTheCopyIsNotServedOnceItsDayIsOver(): void
    {
        $this->discovery()->getConfiguration();
        $this->down();
        $this->clock->sleep(172_799);
        $this->discovery()->getConfiguration();

        $this->clock->sleep(1);

        try {
            $this->discovery()->getConfiguration();
            self::fail('A copy past its day was served.');
        } catch (AuthenticationException $authenticationException) {
            self::assertStringStartsWith('The OIDC discovery document could not be fetched', $authenticationException->getMessage());
            self::assertCount(1, $this->served);
        }
    }

    public function testADocumentGoogleNowAnswersWrongServesTheCopy(): void
    {
        $this->discovery()->getConfiguration();
        $this->google->answers[FakeGoogle::DISCOVERY] = new MockResponse((string) json_encode(['token_endpoint' => 'http://oauth2.googleapis.com/token'] + $this->document()), ['response_headers' => ['content-type: application/json']]);
        $this->clock->sleep(86_400);

        self::assertSame('https://oauth2.googleapis.com/token', $this->discovery()->getSecureEndpoint('token_endpoint'));
        self::assertCount(1, $this->served);
    }

    public function testWithoutACopyTheFailureIsThrown(): void
    {
        $this->down();

        try {
            $this->discovery()->getConfiguration();
            self::fail('The failure was not thrown.');
        } catch (AuthenticationException) {
            self::assertSame([], $this->served);
            self::assertSame([], $this->logger->records);
        }
    }

    public function testTheCopyIsCheckedAgainstTheIssuerAsItIsRead(): void
    {
        $this->discovery()->getConfiguration();
        $this->down();
        $this->clock->sleep(86_400);

        $this->expectExceptionObject(new AuthenticationException('The OIDC provider announced the issuer "https://accounts.google.com", which does not match the configured issuer "https://elsewhere.example".'));
        new OidcDiscovery($this->google->transport(), $this->cache, GoogleSettings::DISCOVERY_URL, 'https://elsewhere.example', 86_400, self::KEY)->getConfiguration();
    }

    public function testADocumentWhoseAddressIsUnknownIsNeitherCachedNorKept(): void
    {
        $this->cache->get(self::KEY, static function (ItemInterface $item, bool &$save): array {
            $item->expiresAfter(86_400);
            $save = false;

            return ['url' => '', 'payload' => '{}'];
        });

        $this->down();
        $this->expectException(AuthenticationException::class);
        $this->discovery()->getConfiguration();
    }

    public function testDeleteRemovesTheDocumentAndKeepsTheCopy(): void
    {
        $this->discovery()->getConfiguration();

        self::assertTrue($this->cache->delete(self::KEY));
        self::assertFalse($this->pool->hasItem(self::KEY));

        $this->down();
        $this->discovery()->getConfiguration();
        self::assertCount(1, $this->served);
        self::assertSame(self::NOW + 86_400, $this->served[0]->staleSince->getTimestamp());
    }

    public function testTheCopyIsKeptUnderAKeyOfItsOwn(): void
    {
        $this->discovery()->getConfiguration();

        $copy = $this->pool->getItem('phil_idp_google.stale_discovery.'.hash('xxh128', self::KEY));
        self::assertTrue($copy->isHit());
        $kept = $copy->get();
        self::assertIsArray($kept);
        self::assertSame(self::NOW + 86_400, $kept['fresh_until']);
        self::assertSame((float) (self::NOW + 172_800), $copy->getMetadata()[ItemInterface::METADATA_EXPIRY]);
    }

    public function testTheMetadataAndTheBetaAreGivenToThePool(): void
    {
        $metadata = null;
        $this->cache->get(self::KEY, static function (ItemInterface $item): string {
            $item->expiresAfter(60);

            return 'first';
        }, null, $metadata);
        $this->cache->get(self::KEY, static fn (): string => 'again', null, $metadata);

        self::assertIsArray($metadata);
        self::assertSame((float) (self::NOW + 60), $metadata[ItemInterface::METADATA_EXPIRY]);
        self::assertSame('again', $this->cache->get(self::KEY, static fn (): string => 'again', \INF));
    }

    public function testWithoutALoggerNorADispatcherTheCopyIsStillServed(): void
    {
        $cache = new StaleDiscoveryDocument($this->pool, DiscoveryDocumentServedStale::RISC, $this->clock);
        $discovery = fn (): OidcDiscovery => new OidcDiscovery($this->google->transport(), $cache, GoogleSettings::DISCOVERY_URL, GoogleSettings::ISSUER, 86_400, self::KEY);
        $discovery()->getConfiguration();
        $this->down();
        $this->clock->sleep(86_400);

        self::assertSame('https://accounts.google.com', $discovery()->getIssuer());
    }

    /**
     * A fresh `OidcDiscovery`, as each request gets one, over the cache tested.
     */
    private function discovery(): OidcDiscovery
    {
        return new OidcDiscovery($this->google->transport(), $this->cache, GoogleSettings::DISCOVERY_URL, GoogleSettings::ISSUER, 86_400, self::KEY, ['authorization_endpoint', 'token_endpoint', 'jwks_uri']);
    }

    /**
     * How many requests Google received.
     */
    private function requests(): int
    {
        return \count($this->google->requests);
    }

    private function down(): void
    {
        $this->google->answers[FakeGoogle::DISCOVERY] = new MockResponse('down', ['http_code' => 503]);
    }

    /**
     * @return array<string, mixed>
     */
    private function document(): array
    {
        $document = json_decode(FakeGoogle::fixture('google-openid-configuration.json'), true);
        self::assertIsArray($document);

        /** @var array<string, mixed> $document */
        return $document;
    }
}
