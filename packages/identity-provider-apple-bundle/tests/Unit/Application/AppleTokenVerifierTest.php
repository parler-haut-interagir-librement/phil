<?php

declare(strict_types=1);

namespace Phil\IdentityProviderAppleBundle\Tests\Unit\Application;

use Phil\IdentityProviderAppleBundle\Application\AppleKeys;
use Phil\IdentityProviderAppleBundle\Application\AppleTokenVerifier;
use Phil\IdentityProviderAppleBundle\Application\Exception\InvalidAppleToken;
use Phil\IdentityProviderAppleBundle\Application\Exception\KeysUnavailable;
use Phil\IdentityProviderAppleBundle\Tests\Fixture\FakeApple;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Clock\MockClock;

#[CoversClass(AppleTokenVerifier::class)]
#[CoversClass(InvalidAppleToken::class)]
final class AppleTokenVerifierTest extends TestCase
{
    public function testTheClaimsOfATokenAppleSignedAreRead(): void
    {
        $claims = FakeApple::claims('n');

        self::assertSame($claims, $this->verifier()->verify(FakeApple::sign($claims)));
        self::assertSame(['sub' => 's', 'big' => '12345678901234567890123'], $this->verifier()->verify(FakeApple::signRaw('{"sub":"s","big":12345678901234567890123}')));
    }

    #[DataProvider('refused')]
    public function testWhatAppleDidNotSignIsRefused(string $token, string $message): void
    {
        $this->expectExceptionObject(InvalidAppleToken::because($message));

        $this->verifier()->verify($token);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function refused(): iterable
    {
        $claims = FakeApple::claims('n');
        $token = FakeApple::sign($claims);
        [$header, $payload, $signature] = explode('.', $token);
        $object = 'A part of the token is not a JSON object.';

        yield 'two parts' => [$header.'.'.$payload, 'The token is not a signed JWT in the compact form.'];
        yield 'an empty signature' => [$header.'.'.$payload.'.', 'The token is not a signed JWT in the compact form.'];
        yield 'padding' => [$token.'=', 'The token is not a signed JWT in the compact form.'];
        yield 'a line break after it' => [$token."\n", 'The token is not a signed JWT in the compact form.'];
        yield 'a character before it' => ['!'.$token, 'The token is not a signed JWT in the compact form.'];
        yield 'a header that is not base64url' => ['A.'.$payload.'.'.$signature, $object];
        yield 'a header that is not JSON' => [FakeApple::encode('not json').'.'.$payload.'.'.$signature, $object];
        yield 'a header that is a list' => [FakeApple::encode('["RS256"]').'.'.$payload.'.'.$signature, $object];
        yield 'an empty header' => [FakeApple::encode('{}').'.'.$payload.'.'.$signature, $object];
        yield 'a header without algorithm' => [FakeApple::sign($claims, ['alg' => null]), 'The token is not signed RS256.'];
        yield 'a header too deep' => [FakeApple::encode(str_repeat('{"a":', 16).'1'.str_repeat('}', 16)).'.'.$payload.'.'.$signature, $object];
        yield 'none' => [FakeApple::sign($claims, ['alg' => 'none']), 'The token is not signed RS256.'];
        yield 'HS256' => [FakeApple::sign($claims, ['alg' => 'HS256']), 'The token is not signed RS256.'];
        yield 'critical parameters' => [FakeApple::sign($claims, ['crit' => ['exp']]), 'The token names critical header parameters.'];
        yield 'no key' => [FakeApple::sign($claims, ['kid' => null]), 'The token names no key.'];
        yield 'an empty key' => [FakeApple::sign($claims, ['kid' => '']), 'The token names no key.'];
        yield 'a number as key' => [FakeApple::sign($claims, ['kid' => 1]), 'The token names no key.'];
        yield 'an unknown key' => [FakeApple::sign($claims, ['kid' => 'unknown']), "The token names a key Apple's set does not hold."];
        yield 'another key' => [FakeApple::sign($claims, otherKey: true), 'The signature of the token does not hold.'];
        yield 'another payload' => [$header.'.'.FakeApple::encode('{"sub":"other"}').'.'.$signature, 'The signature of the token does not hold.'];
        yield 'a payload that is not JSON' => [FakeApple::signRaw('not json'), $object];
        yield 'a payload that is a list' => [FakeApple::signRaw('[1,2]'), $object];
        yield 'a payload too deep' => [FakeApple::signRaw(str_repeat('{"a":', 16).'1'.str_repeat('}', 16)), $object];
    }

    public function testATokenOf16KiBIsRead(): void
    {
        $claims = ['pad' => ''];
        $length = \strlen(FakeApple::sign($claims));
        $claims['pad'] = str_repeat('a', (int) floor((AppleTokenVerifier::MAX_LENGTH - $length) * 3 / 4));
        $token = FakeApple::sign($claims);

        while (\strlen($token) < AppleTokenVerifier::MAX_LENGTH) {
            $claims['pad'] .= 'a';
            $token = FakeApple::sign($claims);
        }

        if (\strlen($token) > AppleTokenVerifier::MAX_LENGTH) {
            $claims['pad'] = substr($claims['pad'], 0, -1);
            $token = FakeApple::sign($claims);
        }

        self::assertLessThanOrEqual(AppleTokenVerifier::MAX_LENGTH, \strlen($token));
        self::assertGreaterThan(AppleTokenVerifier::MAX_LENGTH - 4, \strlen($token));
        self::assertSame($claims, $this->verifier()->verify($token));

        $claims['pad'] .= 'aaaa';
        $this->expectExceptionObject(InvalidAppleToken::because('The token is longer than 16 KiB.'));
        $this->verifier()->verify(FakeApple::sign($claims));
    }

    public function testAJsonOf16LevelsWithItsValuesIsRead(): void
    {
        $deep = json_decode(str_repeat('{"a":', 14).'1'.str_repeat('}', 14), true);

        self::assertSame(['deep' => $deep], $this->verifier()->verify(FakeApple::sign(['deep' => $deep])));
    }

    public function testASignatureWebTokenCannotReadRefusesTheToken(): void
    {
        [$header, $payload] = explode('.', FakeApple::sign(FakeApple::claims('n')));

        $this->expectExceptionObject(InvalidAppleToken::because('The signature of the token could not be checked: Unsupported input'));
        $this->verifier()->verify($header.'.'.$payload.'.A');
    }

    public function testKeysThatCannotBeReadAreThrown(): void
    {
        $apple = new FakeApple();
        $apple->answers[FakeApple::KEYS] = FakeApple::json('{}', 500);

        $this->expectException(KeysUnavailable::class);
        new AppleTokenVerifier(new AppleKeys($apple->transport(), new ArrayAdapter(), new MockClock('@'.FakeApple::NOW)))->verify(FakeApple::sign(FakeApple::claims('n')));
    }

    private function verifier(): AppleTokenVerifier
    {
        $apple = new FakeApple();

        return new AppleTokenVerifier(new AppleKeys($apple->transport(), new ArrayAdapter(), new MockClock('@'.FakeApple::NOW)));
    }
}
