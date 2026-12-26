<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Tests\Unit\Application;

use Closure;
use DateTimeImmutable;
use Phil\ActivitypubBundle\Application\InboundRequest;
use Phil\ActivitypubBundle\Application\Signature\ContentDigest;
use Phil\ActivitypubBundle\Application\Signature\HttpSignatureVerifier;
use Phil\ActivitypubBundle\Application\Signature\MessageSignature;
use Phil\ActivitypubBundle\Domain\ActorType;
use Phil\ActivitypubBundle\Domain\Contract\SeenSignatureStore;
use Phil\ActivitypubBundle\Domain\Exception\SignatureRefused;
use Phil\ActivitypubBundle\Domain\ValueObject\Address;
use Phil\ActivitypubBundle\Domain\ValueObject\PublicKey;
use Phil\ActivitypubBundle\Domain\ValueObject\RemoteActor;
use Phil\ActivitypubBundle\Infrastructure\Memory\InMemorySeenSignatureStore;
use Phil\ActivitypubBundle\Tests\Fixtures\Federation;
use Phil\ActivitypubBundle\Tests\Fixtures\Remotes;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(Address::class)]
#[CoversClass(HttpSignatureVerifier::class)]
#[CoversClass(PublicKey::class)]
final class Rfc9421VerifierTest extends TestCase
{
    private const string BODY = '{"type":"Follow"}';

    private MockClock $clock;

    private InMemorySeenSignatureStore $seen;

    protected function setUp(): void
    {
        $this->clock = new MockClock(Federation::at());
        $this->seen = new InMemorySeenSignatureStore();
    }

    public function testASignedRequestGivesItsActor(): void
    {
        self::assertSame(Federation::REMOTE, $this->verify(Federation::signedByRfc9421(self::BODY)));
    }

    public function testAFalseSignatureIsNeverCaughtUpByTheOlderOne(): void
    {
        $older = Federation::signed(self::BODY);
        $newer = Federation::signedByRfc9421(self::BODY);

        $this->expectExceptionObject(SignatureRefused::because('the Signature header does not hold the signature "sig1" alone'));

        $this->verify(new InboundRequest('POST', $older->target, [...$older->headers, 'signature-input' => $newer->headers['signature-input']], self::BODY));
    }

    public function testASignatureOfAnotherKeyIsRefused(): void
    {
        $this->refused('the signature does not match the key');

        $signed = Federation::signedByRfc9421(self::BODY, signer: 'https://remote.example/users/eve');
        $this->verify(new InboundRequest('POST', $signed->target, str_replace('users/eve', 'users/bob', $signed->headers), self::BODY));
    }

    public function testAnotherTargetIsRefused(): void
    {
        $this->refused('the signature does not match the key');

        $signed = Federation::signedByRfc9421(self::BODY);
        $this->verify(new InboundRequest('POST', '/actors/alice/inbox', $signed->headers, self::BODY));
    }

    /**
     * @return iterable<string, array{list<string>, string}>
     */
    public static function whole(): iterable
    {
        yield 'the target URI' => [['@target-uri'], '/inbox?a=1'];
        yield 'the authority and the request target' => [['@authority', '@request-target'], '/inbox?a=1'];
        yield 'the authority, the path and the query' => [['@authority', '@path', '@query'], '/inbox?a=1'];
        yield 'the authority and the path, without a query' => [['@authority', '@path'], '/inbox'];
    }

    /**
     * @param list<string> $components
     */
    #[DataProvider('whole')]
    public function testAnAddressSignedWholeIsAccepted(array $components, string $target): void
    {
        self::assertSame(Federation::REMOTE, $this->verify($this->signed(['@method', 'content-digest', ...$components], target: $target)));
    }

    /**
     * @return iterable<string, array{list<string>}>
     */
    public static function partial(): iterable
    {
        yield 'nothing of it' => [[]];
        yield 'the authority alone' => [['@authority']];
        yield 'the path alone' => [['@path', '@query']];
        yield 'the request target alone' => [['@request-target']];
        yield 'the query left out' => [['@authority', '@path']];
        yield 'the query without the path' => [['@authority', '@query']];
    }

    /**
     * @param list<string> $components
     */
    #[DataProvider('partial')]
    public function testAnAddressSignedInPartIsRefused(array $components): void
    {
        $this->refused('the address of the request is not signed whole');

        $this->verify($this->signed(['@method', 'content-digest', ...$components], target: '/inbox?a=1'));
    }

    public function testTheMethodMustBeSigned(): void
    {
        $this->refused('the component "@method" is not signed');

        $this->verify($this->signed(['@target-uri', 'content-digest']));
    }

    public function testTheDigestOfABodyMustBeSigned(): void
    {
        $this->refused('the component "content-digest" is not signed');

        $this->verify($this->signed(['@method', '@target-uri']));
    }

    public function testARequestWithoutBodyNeedsNoDigest(): void
    {
        self::assertSame(Federation::REMOTE, $this->verify($this->signed(['@method', '@target-uri'], body: '')));
    }

    public function testAnotherBodyIsRefused(): void
    {
        $this->refused('the digest does not match the body');

        $signed = Federation::signedByRfc9421(self::BODY);
        $this->verify(new InboundRequest('POST', $signed->target, $signed->headers, '{"type":"Undo"}'));
    }

    public function testAMissingDigestIsRefused(): void
    {
        $this->refused('the digest does not match the body');

        $signed = Federation::signedByRfc9421(self::BODY);
        $this->verify(new InboundRequest('POST', $signed->target, array_diff_key($signed->headers, ['content-digest' => true]), self::BODY));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function withinTheSkew(): iterable
    {
        yield 'five minutes early' => ['2026-12-07 11:55:00'];
        yield 'five minutes late' => ['2026-12-07 12:05:00'];
    }

    #[DataProvider('withinTheSkew')]
    public function testADateWithinTheSkewIsAccepted(string $time): void
    {
        self::assertSame(Federation::REMOTE, $this->verify(Federation::signedByRfc9421(self::BODY, time: $time)));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function outsideTheSkew(): iterable
    {
        yield 'too early' => ['2026-12-07 11:54:59'];
        yield 'too late' => ['2026-12-07 12:05:01'];
    }

    #[DataProvider('outsideTheSkew')]
    public function testAStaleDateIsRefused(string $time): void
    {
        $this->refused('the date is missing or too far from now');

        $this->verify(Federation::signedByRfc9421(self::BODY, time: $time));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function parameters(): iterable
    {
        $now = Federation::at()->getTimestamp();
        $key = ';keyid="'.Federation::REMOTE.'#main-key"';

        yield 'no date' => [$key, 'the date is missing or too far from now'];
        yield 'a date in text' => [';created="'.$now.'"'.$key, 'the date is missing or too far from now'];
        yield 'no key' => [';created='.$now, 'the signature names no key'];
        yield 'a key that is a number' => [';created='.$now.';keyid=1', 'the signature names no key'];
        yield 'another algorithm' => [';created='.$now.$key.';alg="hmac-sha256"', 'the algorithm "hmac-sha256" is not supported'];
        yield 'expired this second' => [';created='.$now.$key.';expires='.$now, 'the signature is expired'];
        yield 'an expiry in text' => [';created='.$now.$key.';expires="'.($now + 60).'"', 'the signature is expired'];
    }

    #[DataProvider('parameters')]
    public function testAParameterThatFailsIsRefused(string $parameters, string $reason): void
    {
        $this->refused($reason);

        $this->verify($this->signed(['@method', '@target-uri', 'content-digest'], $parameters));
    }

    public function testASignatureThatExpiresLaterAndNamesNoAlgorithmIsAccepted(): void
    {
        $now = Federation::at()->getTimestamp();

        self::assertSame(Federation::REMOTE, $this->verify($this->signed(['@method', '@target-uri', 'content-digest'], ';created='.$now.';keyid="'.Federation::REMOTE.'#main-key";expires='.($now + 1))));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function hosts(): iterable
    {
        yield 'the port of https' => ['example.com:443', 'https://example.com'];
        yield 'capitals' => ['Example.COM', 'https://example.com'];
        yield 'another port' => ['example.com:8443', 'https://example.com:8443'];
        yield 'localhost, for two sites on one machine' => ['localhost:8000', 'http://localhost:8000'];
    }

    #[DataProvider('hosts')]
    public function testTheAddressIsRebuiltFromTheHost(string $host, string $origin): void
    {
        self::assertSame(Federation::REMOTE, $this->verify($this->signed(['@method', '@target-uri', 'content-digest'], origin: $origin, host: $host)));
    }

    public function testARequestWithoutHostIsRefused(): void
    {
        $this->refused('the request names no host');

        $signed = Federation::signedByRfc9421(self::BODY);
        $this->verify(new InboundRequest('POST', $signed->target, array_diff_key($signed->headers, ['host' => true]), self::BODY));
    }

    /**
     * @return iterable<string, array{Closure(): InboundRequest}>
     */
    public static function captured(): iterable
    {
        yield 'RFC 9421' => [static fn (): InboundRequest => Federation::signedByRfc9421(self::BODY, time: '2026-12-07 12:05:00')];
        yield 'the older draft' => [static fn (): InboundRequest => Federation::signed(self::BODY, time: '2026-12-07 12:05:00')];
    }

    /**
     * @param Closure(): InboundRequest $signed
     */
    #[DataProvider('captured')]
    public function testACapturedRequestIsRefusedForAsLongAsItsDateHolds(Closure $signed): void
    {
        $this->verify($signed());
        $this->clock->modify('+10 minutes');

        $this->refused('the signature was received already');

        $this->verify($signed());
    }

    public function testTheKeyAndTheTextSignedAreRememberedForTwiceTheSkew(): void
    {
        $request = Federation::signedByRfc9421(self::BODY);
        $base = MessageSignature::parse($request->headers['signature-input'], $request->headers['signature'])->base('POST', 'https://example.com', $request->target, $request->headers);
        $seen = $this->createMock(SeenSignatureStore::class);
        $seen->expects($this->once())->method('remember')
            ->with(hash('sha256', Federation::REMOTE."#main-key\n".$base), Federation::at('2026-12-07 12:10:00'), Federation::at())
            ->willReturn(true);

        new HttpSignatureVerifier(new Remotes(Federation::remote()), $seen, new MockClock(Federation::at()))->verify($request);
    }

    public function testAnotherActorMaySignTheSameSecond(): void
    {
        $eve = 'https://remote.example/users/eve';
        $this->verify(Federation::signed(self::BODY));

        self::assertSame($eve, $this->verify(Federation::signed(self::BODY, signer: $eve)));
    }

    public function testAFalseSignatureIsNotRemembered(): void
    {
        $signed = Federation::signedByRfc9421(self::BODY);

        try {
            $this->verify(new InboundRequest('POST', $signed->target, [...$signed->headers, 'signature' => 'sig1=:YWJj:'], self::BODY));
            self::fail('A false signature was accepted.');
        } catch (SignatureRefused) {
        }

        self::assertSame(Federation::REMOTE, $this->verify($signed));
    }

    public function testAKeyOfAnotherKindIsRefused(): void
    {
        $key = openssl_pkey_new(['private_key_type' => \OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
        \assert(false !== $key);
        $details = openssl_pkey_get_details($key);
        \assert(\is_array($details) && \is_string($details['key']));
        $id = Address::of(Federation::REMOTE);
        $actor = new RemoteActor($id, ActorType::Person, $id, publicKey: PublicKey::of(Address::of($id->value.'#main-key'), $id, $details['key']));

        $this->refused('the key is not an RSA key');

        new HttpSignatureVerifier(new Remotes($actor), $this->seen, $this->clock)->verify(Federation::signedByRfc9421(self::BODY));
    }

    /**
     * @return iterable<string, array{?string, ?string, bool}>
     */
    public static function ends(): iterable
    {
        yield 'expires later' => ['2026-12-07 12:00:01', null, true];
        yield 'expires now' => [Federation::NOW, null, false];
        yield 'revoked later' => [null, '2026-12-07 12:00:01', true];
        yield 'revoked now' => [null, Federation::NOW, false];
        yield 'revoked, though it expires later' => ['2027-01-01 00:00:00', '2026-12-01 00:00:00', false];
    }

    #[DataProvider('ends')]
    public function testAKeyIsUsableUntilItsEnd(?string $expires, ?string $revoked, bool $usable): void
    {
        $remote = Federation::remote();
        $key = $remote->publicKey;
        $this->assertInstanceOf(PublicKey::class, $key);
        $date = static fn (?string $time): ?DateTimeImmutable => null === $time ? null : Federation::at($time);
        $actor = new RemoteActor($remote->id, $remote->type, $remote->inbox, publicKey: PublicKey::of($key->id, $key->owner, $key->pem, $date($expires), $date($revoked)));

        if (!$usable) {
            $this->refused('the key is expired or revoked');
        }

        self::assertSame(Federation::REMOTE, new HttpSignatureVerifier(new Remotes($actor), $this->seen, $this->clock)->verify(Federation::signedByRfc9421(self::BODY))->id->value);
    }

    private function refused(string $reason): void
    {
        $this->expectExceptionObject(SignatureRefused::because($reason));
    }

    private function verify(InboundRequest $request): string
    {
        $remotes = new Remotes(Federation::remote(), Federation::remote('https://remote.example/users/eve'));

        return new HttpSignatureVerifier($remotes, $this->seen, $this->clock)->verify($request)->id->value;
    }

    /**
     * A request signed over the components and the parameters given, whatever they are worth.
     *
     * @param list<string> $components
     */
    private function signed(array $components, ?string $parameters = null, string $target = '/inbox', string $body = self::BODY, string $origin = 'https://example.com', string $host = 'example.com'): InboundRequest
    {
        $parameters ??= ';created='.Federation::at()->getTimestamp().';keyid="'.Federation::REMOTE.'#main-key"';
        $input = 'sig1=('.implode(' ', array_map(static fn (string $name): string => '"'.$name.'"', $components)).')'.$parameters;
        $headers = ['host' => $host, 'content-digest' => ContentDigest::of($body)];
        $base = MessageSignature::parse($input, 'sig1=:YWJj:')->base('POST', $origin, $target, $headers);

        return new InboundRequest('POST', $target, [...$headers, 'signature-input' => $input, 'signature' => 'sig1=:'.base64_encode(Federation::remoteSigner()->signature($base)).':'], $body);
    }
}
