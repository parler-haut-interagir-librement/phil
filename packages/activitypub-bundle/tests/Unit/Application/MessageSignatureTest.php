<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Tests\Unit\Application;

use Phil\ActivitypubBundle\Application\LocalActor;
use Phil\ActivitypubBundle\Application\Signature\ContentDigest;
use Phil\ActivitypubBundle\Application\Signature\MessageSignature;
use Phil\ActivitypubBundle\Application\Signature\MessageSigner;
use Phil\ActivitypubBundle\Domain\Exception\SignatureRefused;
use Phil\ActivitypubBundle\Domain\ValueObject\Address;
use Phil\ActivitypubBundle\Tests\Fixtures\Federation;
use Phil\ActivitypubBundle\Tests\Fixtures\Rfc9421;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(ContentDigest::class)]
#[CoversClass(LocalActor::class)]
#[CoversClass(MessageSignature::class)]
#[CoversClass(MessageSigner::class)]
final class MessageSignatureTest extends TestCase
{
    private const string SIGNED = 'sig1=:YWJj:';

    public function testTheExampleOfTheRfcIsRebuiltAndVerified(): void
    {
        $request = Rfc9421::request();
        $signature = MessageSignature::parse($request->headers['signature-input'], $request->headers['signature']);
        $base = $signature->base('POST', 'https://origin.host.internal.example', $request->target, $request->headers);

        self::assertSame(implode("\n", [
            '"@method": POST',
            '"@authority": origin.host.internal.example',
            '"@path": /foo',
            '"content-digest": '.Rfc9421::CONTENT_DIGEST,
            '"content-type": application/json',
            '"content-length": 18',
            '"forwarded": for=192.0.2.123;host=example.com;proto=https',
            '"@signature-params": '.Rfc9421::INPUT,
        ]), $base);
        self::assertSame(1, openssl_verify($base, $signature->signature, Rfc9421::PUBLIC_KEY, \OPENSSL_ALGO_SHA256));
        self::assertTrue(ContentDigest::matches(Rfc9421::CONTENT_DIGEST, Rfc9421::BODY));
    }

    public function testEveryDerivedComponent(): void
    {
        $components = ['@method', '@target-uri', '@authority', '@scheme', '@request-target', '@path', '@query', 'x-empty'];
        $signature = MessageSignature::covering($components, 5, 'k');

        self::assertSame(implode("\n", [
            '"@method": GET',
            '"@target-uri": https://a.example:8443/p?q=1?2',
            '"@authority": a.example:8443',
            '"@scheme": https',
            '"@request-target": /p?q=1?2',
            '"@path": /p',
            '"@query": ?q=1?2',
            '"x-empty": ',
            '"@signature-params": ("@method" "@target-uri" "@authority" "@scheme" "@request-target" "@path" "@query" "x-empty");created=5;keyid="k";alg="rsa-v1_5-sha256"',
        ]), $signature->base('GET', 'https://a.example:8443', '/p?q=1?2', ['x-empty' => '']));
        self::assertSame("\"@query\": ?\n\"@signature-params\": (\"@query\");created=5;keyid=\"k\";alg=\"rsa-v1_5-sha256\"", MessageSignature::covering(['@query'], 5, 'k')->base('GET', 'https://a.example', '/p', []));
    }

    /**
     * @return iterable<string, array{string, array<string, string>}>
     */
    public static function unreadable(): iterable
    {
        yield 'a header left out' => ['date', []];
        yield 'an unknown derived component' => ['@status', ['@status' => '200']];
        yield 'a line feed' => ['x', ['x' => "a\n\"@method\": GET"]];
        yield 'a carriage return' => ['x', ['x' => "a\rb"]];
    }

    /**
     * @param array<string, string> $headers
     */
    #[DataProvider('unreadable')]
    public function testAComponentThatCannotBeReadIsRefused(string $component, array $headers): void
    {
        $this->expectExceptionObject(SignatureRefused::because(\sprintf('the covered component "%s" cannot be read in the request', $component)));

        MessageSignature::covering([$component], 5, 'k')->base('GET', 'https://a.example', '/', $headers);
    }

    /**
     * @return iterable<string, array{string, string, list<string>, array<string, string|int>}>
     */
    public static function readable(): iterable
    {
        yield 'spaces the format allows' => ['sig1=(  "@method"  "date" );  created=1; keyid="k"', '("@method" "date");created=1;keyid="k"', ['@method', 'date'], ['created' => 1, 'keyid' => 'k']];
        yield 'no component' => ['sig1=()', '()', [], []];
        yield 'escapes' => ['sig1=();keyid="a\\"b\\\\c"', '();keyid="a\\"b\\\\c"', [], ['keyid' => 'a"b\\c']];
        yield 'integers' => ['sig1=();created=0;expires=-12', '();created=0;expires=-12', [], ['created' => 0, 'expires' => -12]];
        yield 'fifteen digits' => ['sig1=();created=123456789012345', '();created=123456789012345', [], ['created' => 123_456_789_012_345]];
    }

    /**
     * @param list<string>              $components
     * @param array<string, string|int> $parameters
     */
    #[DataProvider('readable')]
    public function testWhatTheHeadersSay(string $input, string $canonical, array $components, array $parameters): void
    {
        $signature = MessageSignature::parse($input, self::SIGNED);

        self::assertSame($components, $signature->components);
        self::assertSame($parameters, $signature->parameters);
        self::assertSame('abc', $signature->signature);
        self::assertSame(['Signature-Input' => 'sig1='.$canonical, 'Signature' => self::SIGNED], $signature->toHeaders());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function malformedInputs(): iterable
    {
        yield 'empty' => [''];
        yield 'no list' => ['sig1="@method"'];
        yield 'something before' => ['x, sig1=("@method")'];
        yield 'two signatures' => ['sig1=("@method"), sig2=("date")'];
        yield 'a component with a parameter' => ['sig1=("date";sf)'];
        yield 'components glued together' => ['sig1=("date""host")'];
        yield 'a component that is not text' => ['sig1=(date)'];
        yield 'an unclosed list' => ['sig1=("date"'];
        yield 'a label in capitals' => ['Sig1=("date")'];
        yield 'a space before a parameter' => ['sig1=("date") ;created=1'];
        yield 'sixteen digits' => ['sig1=("date");created=1234567890123456'];
        yield 'a leading zero' => ['sig1=("date");created=01'];
        yield 'a decimal' => ['sig1=("date");created=1.5'];
        yield 'a parameter without value' => ['sig1=("date");created'];
        yield 'a character outside ASCII' => ['sig1=("date");keyid="é"'];
        yield 'a line break at the end' => ["sig1=(\"date\")\n"];
    }

    #[DataProvider('malformedInputs')]
    public function testAMalformedInputIsRefused(string $input): void
    {
        $this->expectExceptionObject(SignatureRefused::because('the Signature-Input header does not describe one signature'));

        MessageSignature::parse($input, self::SIGNED);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function malformedSignatures(): iterable
    {
        yield 'another label' => ['sig2=:YWJj:'];
        yield 'two signatures' => ['sig1=:YWJj:, sig2=:YWJj:'];
        yield 'one before' => ['sig0=:YWJj:, sig1=:YWJj:'];
        yield 'empty' => ['sig1=::'];
        yield 'not base64' => ['sig1=:a b:'];
        yield 'the older draft' => ['keyId="k",signature="YWJj"'];
        yield 'a line break at the end' => ["sig1=:YWJj:\n"];
    }

    #[DataProvider('malformedSignatures')]
    public function testAMalformedSignatureIsRefused(string $signature): void
    {
        $this->expectExceptionObject(SignatureRefused::because('the Signature header does not hold the signature "sig1" alone'));

        MessageSignature::parse('sig1=("date")', $signature);
    }

    public function testASignatureCutShortIsRefused(): void
    {
        $this->expectExceptionObject(SignatureRefused::because('the signature is not base64'));

        MessageSignature::parse('sig1=("date")', 'sig1=:YWJjY:');
    }

    public function testTheLabelIsReadAsText(): void
    {
        $this->expectExceptionObject(SignatureRefused::because('the Signature header does not hold the signature "s.g" alone'));

        MessageSignature::parse('s.g=("date")', 'sig=:YWJj:');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function twice(): iterable
    {
        yield 'a component' => ['sig1=("date" "date")'];
        yield 'a parameter' => ['sig1=("date");created=1;created=2'];
    }

    #[DataProvider('twice')]
    public function testNothingIsNamedTwice(string $input): void
    {
        $this->expectExceptionObject(SignatureRefused::because('a component or a parameter is named twice'));

        MessageSignature::parse($input, self::SIGNED);
    }

    public function testAPostIsSignedAsMastodonAsks(): void
    {
        $url = Address::of('https://remote.example:8443/inbox?x=1');
        $headers = new MessageSigner()->sign(Federation::local(), 'POST', $url, '{}', Federation::at());
        $created = Federation::at()->getTimestamp();
        $parameters = '("@method" "@target-uri" "content-digest");created='.$created.';keyid="'.Federation::LOCAL.'#main-key";alg="rsa-v1_5-sha256"';

        self::assertSame(['Content-Digest', 'Signature-Input', 'Signature'], array_keys($headers));
        self::assertSame('sha-256=:RBNvo1WzZ4oRRq0W9+hknpT7T8If536DEMBg9hyq/4o=:', $headers['Content-Digest']);
        self::assertSame('sig1='.$parameters, $headers['Signature-Input']);
        self::assertSame(1, openssl_verify(
            "\"@method\": POST\n\"@target-uri\": https://remote.example:8443/inbox?x=1\n\"content-digest\": ".$headers['Content-Digest']."\n\"@signature-params\": ".$parameters,
            MessageSignature::parse($headers['Signature-Input'], $headers['Signature'])->signature,
            Federation::keys(Federation::LOCAL)[1],
            \OPENSSL_ALGO_SHA256,
        ));
    }

    public function testAGetIsSignedWithoutDigest(): void
    {
        $headers = new MessageSigner()->sign(Federation::local(), 'GET', Address::of(Federation::REMOTE), null, Federation::at());

        self::assertSame(['Signature-Input', 'Signature'], array_keys($headers));
        self::assertStringStartsWith('sig1=("@method" "@target-uri");created=', $headers['Signature-Input']);
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function digests(): iterable
    {
        $sha256 = 'sha-256=:RBNvo1WzZ4oRRq0W9+hknpT7T8If536DEMBg9hyq/4o=:';
        $sha512 = 'sha-512=:'.base64_encode(hash('sha512', '{}', true)).':';
        $false = 'sha-512=:'.base64_encode(hash('sha512', '[]', true)).':';

        yield 'SHA-256' => [$sha256, true];
        yield 'SHA-512' => [$sha512, true];
        yield 'both' => [$sha256.', '.$sha512, true];
        yield 'both, without a space' => [$sha256.','.$sha512, true];
        yield 'an unknown one beside' => ['md5=:YWJj:, '.$sha256, true];
        yield 'an unknown one alone' => ['md5=:YWJj:', false];
        yield 'one false of two' => [$sha256.', '.$false, false];
        yield 'one false first' => [$false.', '.$sha256, false];
        yield 'false' => [$false, false];
        yield 'empty' => ['', false];
        yield 'the older form' => ['SHA-256=RBNvo1WzZ4oRRq0W9+hknpT7T8If536DEMBg9hyq/4o=', false];
        yield 'something before' => ['x '.$sha256, false];
        yield 'something after' => [$sha256.' x', false];
        yield 'a line break at the end' => [$sha256."\n", false];
    }

    #[DataProvider('digests')]
    public function testADigestIsComparedWithTheBody(string $header, bool $matches): void
    {
        self::assertSame($matches, ContentDigest::matches($header, '{}'));
    }
}
