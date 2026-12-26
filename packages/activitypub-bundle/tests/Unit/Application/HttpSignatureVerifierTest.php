<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Tests\Unit\Application;

use Closure;
use Phil\ActivitypubBundle\Application\InboundRequest;
use Phil\ActivitypubBundle\Application\Signature\HttpSignatureVerifier;
use Phil\ActivitypubBundle\Domain\Exception\SignatureRefused;
use Phil\ActivitypubBundle\Domain\ValueObject\RemoteActor;
use Phil\ActivitypubBundle\Infrastructure\Memory\InMemorySeenSignatureStore;
use Phil\ActivitypubBundle\Tests\Fixtures\Federation;
use Phil\ActivitypubBundle\Tests\Fixtures\Remotes;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(HttpSignatureVerifier::class)]
final class HttpSignatureVerifierTest extends TestCase
{
    private const string BODY = '{"type":"Follow"}';

    public function testASignedRequestGivesItsActor(): void
    {
        $remotes = new Remotes(Federation::remote());
        $actor = $this->verifier($remotes)->verify(Federation::signed(self::BODY));

        self::assertSame(Federation::REMOTE, $actor->id->value);
        self::assertSame([Federation::REMOTE.'#main-key'], $remotes->fetched);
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
        self::assertSame(Federation::REMOTE, $this->verifier()->verify(Federation::signed(self::BODY, time: $time))->id->value);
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
        $this->expectExceptionObject(SignatureRefused::because('the date is missing or too far from now'));

        $this->verifier()->verify(Federation::signed(self::BODY, time: $time));
    }

    public function testTheSkewIsConfigurable(): void
    {
        $verifier = new HttpSignatureVerifier(new Remotes(Federation::remote()), new InMemorySeenSignatureStore(), new MockClock(Federation::at()), 60);

        $this->expectExceptionObject(SignatureRefused::because('the date is missing or too far from now'));

        $verifier->verify(Federation::signed(self::BODY, time: '2026-12-07 12:01:01'));
    }

    public function testAMalformedDateIsRefused(): void
    {
        $this->expectExceptionObject(SignatureRefused::because('the date is missing or too far from now'));

        $this->verifier()->verify(Federation::signed(self::BODY, override: ['Date' => '2026-12-07T12:00:00Z']));
    }

    public function testAnUnsignedRequestIsRefused(): void
    {
        $this->expectExceptionObject(SignatureRefused::because('the request is not signed'));

        $this->verifier()->verify(new InboundRequest('POST', '/inbox', [], self::BODY));
    }

    public function testAnUnknownAlgorithmIsRefused(): void
    {
        $this->expectExceptionObject(SignatureRefused::because('the algorithm "ed25519" is not supported'));

        $this->verifier()->verify($this->resigned(static fn (string $header): string => str_replace('algorithm="rsa-sha256"', 'algorithm="ed25519"', $header)));
    }

    public function testHs2019IsReadAsRsa(): void
    {
        $request = $this->resigned(static fn (string $header): string => str_replace('algorithm="rsa-sha256"', 'algorithm="hs2019"', $header));

        self::assertSame(Federation::REMOTE, $this->verifier()->verify($request)->id->value);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function required(): iterable
    {
        yield 'request target' => ['(request-target)'];
        yield 'host' => ['host'];
        yield 'date' => ['date'];
        yield 'digest' => ['digest'];
    }

    #[DataProvider('required')]
    public function testAHeaderThatMustBeSignedIsRequired(string $name): void
    {
        $this->expectExceptionObject(SignatureRefused::because(\sprintf('the header "%s" is not signed', $name)));

        $signed = implode(' ', array_diff(['(request-target)', 'host', 'date', 'digest'], [$name]));
        $this->verifier()->verify($this->resigned(static fn (string $header): string => preg_replace('/headers="[^"]*"/', 'headers="'.$signed.'"', $header) ?? ''));
    }

    public function testARequestWithoutBodyNeedsNoDigest(): void
    {
        $signed = Federation::signed('');
        $header = preg_replace('/headers="[^"]*"/', 'headers="(request-target) host date"', $signed->headers['signature']) ?? '';

        // The signature covered the digest: it no longer matches, but the check has gone past the required headers.
        $this->expectExceptionObject(SignatureRefused::because('the signature does not match the key'));

        $this->verifier()->verify(new InboundRequest('POST', $signed->target, [...$signed->headers, 'signature' => $header], ''));
    }

    public function testADigestThatDoesNotMatchIsRefused(): void
    {
        $signed = Federation::signed(self::BODY);

        $this->expectExceptionObject(SignatureRefused::because('the digest does not match the body'));

        $this->verifier()->verify(new InboundRequest('POST', $signed->target, $signed->headers, '{"type":"Undo"}'));
    }

    public function testAnAlteredRequestIsRefused(): void
    {
        $signed = Federation::signed(self::BODY);

        $this->expectExceptionObject(SignatureRefused::because('the signature does not match the key'));

        $this->verifier()->verify(new InboundRequest('POST', '/actors/alice/inbox', $signed->headers, self::BODY));
    }

    public function testAKeyThatCannotBeReadIsRefused(): void
    {
        $this->expectExceptionObject(SignatureRefused::because('the key cannot be read: The server at "'.Federation::REMOTE.'" answered 404.'));

        $this->verifier(new Remotes())->verify(Federation::signed(self::BODY));
    }

    public function testAKeyIdThatIsNotAnAddressIsRefused(): void
    {
        $this->expectExceptionObject(SignatureRefused::because('the key cannot be read: The "keyId" of the document, "http://remote.example/users/bob#main-key", is not an https address.'));

        $this->verifier()->verify($this->resigned(static fn (string $header): string => str_replace('keyId="https://', 'keyId="http://', $header)));
    }

    public function testTheActorMustHoldTheKey(): void
    {
        $this->expectExceptionObject(SignatureRefused::because('the actor does not hold the key'));

        $this->verifier()->verify($this->resigned(static fn (string $header): string => str_replace('#main-key', '#other-key', $header)));
    }

    public function testAnActorWithoutKeyCannotSign(): void
    {
        $remote = Federation::remote();
        $keyless = new RemoteActor($remote->id, $remote->type, $remote->inbox);

        $this->expectExceptionObject(SignatureRefused::because('the actor does not hold the key'));

        $this->verifier(new Remotes($keyless))->verify(Federation::signed(self::BODY));
    }

    public function testASignatureByAnotherKeyIsRefused(): void
    {
        $signed = Federation::signed(self::BODY, signer: 'https://remote.example/users/eve');
        $forged = str_replace('users/eve', 'users/bob', $signed->headers['signature']);

        $this->expectExceptionObject(SignatureRefused::because('the signature does not match the key'));

        $this->verifier()->verify(new InboundRequest('POST', $signed->target, [...$signed->headers, 'signature' => $forged], self::BODY));
    }

    /**
     * @param Closure(string): string $change
     */
    private function resigned(Closure $change): InboundRequest
    {
        $signed = Federation::signed(self::BODY);

        return new InboundRequest('POST', $signed->target, [...$signed->headers, 'signature' => $change($signed->headers['signature'])], self::BODY);
    }

    private function verifier(?Remotes $remotes = null): HttpSignatureVerifier
    {
        return new HttpSignatureVerifier($remotes ?? new Remotes(Federation::remote()), new InMemorySeenSignatureStore(), new MockClock(Federation::at()));
    }
}
