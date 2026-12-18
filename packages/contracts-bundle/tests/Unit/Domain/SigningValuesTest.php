<?php

declare(strict_types=1);

namespace Phil\ContractsBundle\Tests\Unit\Domain;

use Phil\ContractsBundle\Domain\Exception\ContractRefused;
use Phil\ContractsBundle\Domain\Signing\Evidence;
use Phil\ContractsBundle\Domain\Signing\SignerDetails;
use Phil\ContractsBundle\Domain\Signing\SigningToken;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(SigningToken::class)]
#[CoversClass(Evidence::class)]
#[CoversClass(SignerDetails::class)]
#[CoversClass(ContractRefused::class)]
final class SigningValuesTest extends TestCase
{
    public function testAGeneratedTokenIs256BitsOfUnpaddedBase64url(): void
    {
        $token = SigningToken::generate();

        self::assertMatchesRegularExpression('/\A[A-Za-z0-9_-]{43}\z/', $token->value);
        self::assertSame(32, \strlen(sodium_base642bin($token->value, \SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING)));
        self::assertNotSame($token->value, SigningToken::generate()->value);
        self::assertSame(hash('sha256', $token->value), $token->hash());
        self::assertSame($token->value, SigningToken::read($token->value)?->value);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function notTokens(): iterable
    {
        yield 'empty' => [''];
        yield 'too short' => [str_repeat('a', 42)];
        yield 'too long' => [str_repeat('a', 44)];
        yield 'padded' => [str_repeat('a', 42).'='];
        yield 'base64 rather than base64url' => [str_repeat('a', 42).'+'];
        yield 'with a trailing line' => [str_repeat('a', 43)."\n"];
        yield 'with a leading line' => ["\n".str_repeat('a', 43)];
    }

    #[DataProvider('notTokens')]
    public function testWhatCannotBeATokenIsNotRead(string $value): void
    {
        self::assertNull(SigningToken::read($value));
    }

    public function testEvidenceKeepsTheAddressAndTheBrowser(): void
    {
        $evidence = Evidence::of('2001:db8::1', 'Firefox');

        self::assertSame(['2001:db8::1', 'Firefox'], [$evidence->ip, $evidence->userAgent]);
        self::assertSame([null, null], [Evidence::of(null, null)->ip, Evidence::of(null, null)->userAgent]);
        self::assertSame([null, null], [Evidence::none()->ip, Evidence::none()->userAgent]);
    }

    public function testABrowserIsCutAt512BytesOnACharacterBoundary(): void
    {
        self::assertSame(str_repeat('a', 512), Evidence::of(null, str_repeat('a', 600))->userAgent);
        self::assertSame('a'.str_repeat('é', 255), Evidence::of(null, 'a'.str_repeat('é', 300))->userAgent);
    }

    public function testAnAddressThatIsNotAnIpIsRefused(): void
    {
        $this->expectException(ContractRefused::class);
        $this->expectExceptionMessageIsOrContains('The address a signature came from is an IP address.');

        Evidence::of('example.com', null);
    }

    public function testSignerDetails(): void
    {
        $details = new SignerDetails(str_repeat('é', 255), 'a@example.com', str_repeat('r', 255));

        self::assertSame([str_repeat('é', 255), 'a@example.com', str_repeat('r', 255)], [$details->name, $details->email, $details->reference]);
        self::assertNull(new SignerDetails('Ada', 'a@example.com')->reference);
    }

    /**
     * @return iterable<string, array{string, string, string|null, string}>
     */
    public static function invalidSigners(): iterable
    {
        yield 'a blank name' => [' ', 'a@example.com', null, 'a name is 1 to 255 characters'];
        yield 'a name of 256 characters' => [str_repeat('é', 256), 'a@example.com', null, 'a name is 1 to 255 characters'];
        yield 'no email address' => ['Ada', 'ada', null, '"ada" is not an email address'];
        $long = str_repeat('a', 64).'@'.str_repeat(str_repeat('b', 62).'.', 3).'example.com';

        yield 'an email address over 254 characters' => ['Ada', $long, null, \sprintf('"%s" is not an email address', $long)];
        yield 'an empty reference' => ['Ada', 'a@example.com', '', 'a reference is 1 to 255 characters'];
        yield 'a reference of 256 characters' => ['Ada', 'a@example.com', str_repeat('r', 256), 'a reference is 1 to 255 characters'];
    }

    #[DataProvider('invalidSigners')]
    public function testInvalidSignerDetailsAreRefused(string $name, string $email, ?string $reference, string $why): void
    {
        $this->expectException(ContractRefused::class);
        $this->expectExceptionMessageIsOrContains('A signer is invalid: '.$why);

        new SignerDetails($name, $email, $reference);
    }
}
