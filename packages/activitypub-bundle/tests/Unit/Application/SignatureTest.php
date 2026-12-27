<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Tests\Unit\Application;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use Phil\ActivitypubBundle\Application\InboundRequest;
use Phil\ActivitypubBundle\Application\LocalActor;
use Phil\ActivitypubBundle\Application\Signature\Digest;
use Phil\ActivitypubBundle\Application\Signature\HttpSigner;
use Phil\ActivitypubBundle\Application\Signature\SignatureHeader;
use Phil\ActivitypubBundle\Application\Signature\SigningString;
use Phil\ActivitypubBundle\Domain\Exception\SignatureRefused;
use Phil\ActivitypubBundle\Domain\ValueObject\Address;
use Phil\ActivitypubBundle\Tests\Fixtures\Federation;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(SignatureHeader::class)]
#[CoversClass(SigningString::class)]
#[CoversClass(Digest::class)]
#[CoversClass(HttpSigner::class)]
#[CoversClass(InboundRequest::class)]
#[CoversClass(LocalActor::class)]
#[CoversClass(SignatureRefused::class)]
final class SignatureTest extends TestCase
{
    public function testAHeaderIsRead(): void
    {
        $header = SignatureHeader::parse('keyId="https://remote.example/users/bob#main-key", Algorithm="x",algorithm="RSA-SHA256",headers="(request-target) Host  date",signature="c2lnbg==",keyId="https://evil.example/k"');

        self::assertSame('https://remote.example/users/bob#main-key', $header->keyId);
        self::assertSame('rsa-sha256', $header->algorithm);
        self::assertSame(['(request-target)', 'host', 'date'], $header->headers);
        self::assertSame('sign', $header->signature);
    }

    public function testTheDraftDefaultsApply(): void
    {
        $header = SignatureHeader::parse('keyId="k",signature="c2lnbg=="');

        self::assertSame('hs2019', $header->algorithm);
        self::assertSame(['date'], $header->headers);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function malformed(): iterable
    {
        yield 'no key' => ['signature="c2lnbg=="'];
        yield 'empty key' => ['keyId="",signature="c2lnbg=="'];
        yield 'no signature' => ['keyId="k"'];
        yield 'empty signature' => ['keyId="k",signature=""'];
        yield 'not base64' => ['keyId="k",signature="%%%"'];
    }

    #[DataProvider('malformed')]
    public function testAMalformedHeaderIsRefused(string $header): void
    {
        $this->expectException(SignatureRefused::class);
        $this->expectExceptionMessageIsOrContains('The HTTP signature is refused: the header lacks a keyId or a base64 signature.');

        SignatureHeader::parse($header);
    }

    public function testAHeaderIsWritten(): void
    {
        self::assertSame('keyId="k",algorithm="rsa-sha256",headers="(request-target) host",signature="c2lnbg=="', SignatureHeader::of('k', ['(request-target)', 'host'], 'sign')->toString());
    }

    public function testTheSigningStringFollowsTheSignedHeaders(): void
    {
        self::assertSame("(request-target): post /inbox?a=1\nhost: example.com\ndate: D", SigningString::of('POST', '/inbox?a=1', ['date' => 'D', 'host' => 'example.com'], ['(request-target)', 'host', 'date']));
    }

    public function testASignedHeaderMustBeInTheRequest(): void
    {
        $this->expectException(SignatureRefused::class);
        $this->expectExceptionMessageIsOrContains('the signed header "digest" is not in the request');

        SigningString::of('POST', '/', ['date' => 'D'], ['date', 'digest']);
    }

    public function testTheDigestIsTheSha256OfTheBody(): void
    {
        self::assertSame('SHA-256=47DEQpj8HBSa+/TImW+5JCeuQeRkm5NMpJWZG3hSuFU=', Digest::of(''));
    }

    public function testAPostIsSignedWithItsDigest(): void
    {
        $alice = Federation::local();
        $headers = new HttpSigner()->sign($alice, 'POST', Address::of('https://remote.example:8443/users/bob/inbox?x=1'), '{}', new DateTimeImmutable('2026-12-07 07:00:00', new DateTimeZone('America/Toronto')));

        self::assertSame(['Host', 'Date', 'Digest', 'Signature'], array_keys($headers));
        self::assertSame('remote.example:8443', $headers['Host']);
        self::assertSame('Mon, 07 Dec 2026 12:00:00 GMT', $headers['Date']);
        self::assertSame(Digest::of('{}'), $headers['Digest']);

        $signature = SignatureHeader::parse($headers['Signature']);
        self::assertSame(Federation::LOCAL.'#main-key', $signature->keyId);
        self::assertSame(['(request-target)', 'host', 'date', 'digest'], $signature->headers);
        $signed = SigningString::of('POST', '/users/bob/inbox?x=1', array_change_key_case($headers), $signature->headers);
        self::assertSame(1, openssl_verify($signed, $signature->signature, $alice->actor->publicKey->key(), \OPENSSL_ALGO_SHA256));
    }

    public function testAGetIsSignedWithoutDigest(): void
    {
        $headers = new HttpSigner()->sign(Federation::local(), 'GET', Address::of(Federation::REMOTE), null, Federation::at());

        self::assertSame(['Host', 'Date', 'Signature'], array_keys($headers));
        self::assertSame(['(request-target)', 'host', 'date'], SignatureHeader::parse($headers['Signature'])->headers);
    }

    public function testARequestReadsItsHeadersWithoutCase(): void
    {
        $request = new InboundRequest('POST', '/inbox', ['Digest' => 'd'], 'body');

        self::assertSame('d', $request->header('DIGEST'));
        self::assertSame(['digest' => 'd'], $request->headers);
        self::assertNull($request->header('date'));
    }

    public function testALocalActorNeedsAPrivateKey(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('The private key of "'.Federation::LOCAL.'" is not a PEM private key.');

        new LocalActor(Federation::local()->actor, 'not a key');
    }
}
