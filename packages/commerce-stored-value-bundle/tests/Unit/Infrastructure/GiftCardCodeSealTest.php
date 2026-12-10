<?php

declare(strict_types=1);

namespace Phil\CommerceStoredValueBundle\Tests\Unit\Infrastructure;

use InvalidArgumentException;
use Phil\CommerceStoredValueBundle\Domain\ValueObject\GiftCardCode;
use Phil\CommerceStoredValueBundle\Infrastructure\Mailer\GiftCardCodeSeal;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;

#[CoversClass(GiftCardCodeSeal::class)]
final class GiftCardCodeSealTest extends TestCase
{
    private const string CODE = '7KQ2-M9XA-3TFD-W8HC';

    public function testASealedCodeOpensForItsRecipient(): void
    {
        $seal = new GiftCardCodeSeal('secret');
        $sealed = $seal->seal(GiftCardCode::fromString(self::CODE), 'ada@example.com');

        self::assertMatchesRegularExpression('/^pcsv\.v1\.xchacha20poly1305\.[A-Za-z0-9_-]+$/D', $sealed);
        self::assertStringNotContainsString('7KQ2', $sealed);
        self::assertSame(self::CODE, $seal->open($sealed, 'ada@example.com')->toString());
        self::assertSame(self::CODE, new GiftCardCodeSeal('secret')->open($sealed, 'ada@example.com')->toString(), 'the key is derived from the secret alone');
    }

    /**
     * A nonce of 24 bytes, then the code and its 16-byte tag: 59 bytes, 79 characters of base64url.
     */
    public function testEachSealIsFreshAndOfAKnownLength(): void
    {
        $seal = new GiftCardCodeSeal('secret');
        $code = GiftCardCode::fromString(self::CODE);
        $first = $seal->seal($code, 'ada@example.com');

        self::assertNotSame($first, $seal->seal($code, 'ada@example.com'));
        self::assertSame(\strlen(GiftCardCodeSeal::PREFIX) + 79, \strlen($first));
    }

    /**
     * The key is not the secret itself, nor shared with another use of it.
     */
    public function testTheKeyIsDerivedForThisUseAlone(): void
    {
        $sealed = new GiftCardCodeSeal('secret')->seal(GiftCardCode::fromString(self::CODE), 'ada@example.com');
        $binary = sodium_base642bin(substr($sealed, \strlen(GiftCardCodeSeal::PREFIX)), \SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING);
        $nonce = substr($binary, 0, \SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES);
        $key = hash_hkdf('sha256', 'secret', 32, 'phil_commerce_stored_value.gift_card_code');

        self::assertSame(self::CODE, sodium_crypto_aead_xchacha20poly1305_ietf_decrypt(substr($binary, 24), GiftCardCodeSeal::PREFIX.'ada@example.com', $nonce, $key));
    }

    public function testAnEmptySecretIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('The secret the codes of gift cards are sealed with is empty.');

        new GiftCardCodeSeal('');
    }

    /**
     * @return iterable<string, array{callable(string): string, string, string}>
     */
    public static function unopenable(): iterable
    {
        $same = static fn (string $sealed): string => $sealed;

        yield 'another recipient' => [$same, 'mallory@example.com', 'secret'];
        yield 'another secret' => [$same, 'ada@example.com', 'other'];
        // One character of the ciphertext changed, past the 32 characters of the nonce.
        yield 'altered' => [static fn (string $sealed): string => substr_replace($sealed, 'A' === $sealed[60] ? 'B' : 'A', 60, 1), 'ada@example.com', 'secret'];
        yield 'truncated to its nonce' => [static fn (string $sealed): string => substr($sealed, 0, \strlen(GiftCardCodeSeal::PREFIX) + 32), 'ada@example.com', 'secret'];
        yield 'shorter than a nonce' => [static fn (): string => GiftCardCodeSeal::PREFIX.'AAAA', 'ada@example.com', 'secret'];
        yield 'not base64url' => [static fn (): string => GiftCardCodeSeal::PREFIX.'****', 'ada@example.com', 'secret'];
    }

    /**
     * @param callable(string): string $change
     */
    #[DataProvider('unopenable')]
    public function testASealedCodeDoesNotOpenOtherwise(callable $change, string $recipient, string $secret): void
    {
        $sealed = $change(new GiftCardCodeSeal('secret')->seal(GiftCardCode::fromString(self::CODE), 'ada@example.com'));

        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessageIsOrContains('The sealed code of a gift card does not open: malformed, sealed for another recipient or under another secret, or altered.');

        new GiftCardCodeSeal($secret)->open($sealed, $recipient);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function otherFormats(): iterable
    {
        yield 'no prefix' => ['AAAA'];
        yield 'another version' => ['pcsv.v2.xchacha20poly1305.AAAA'];
        yield 'another algorithm' => ['pcsv.v1.aes256gcm.AAAA'];
        yield 'the prefix inside' => [' pcsv.v1.xchacha20poly1305.AAAA'];
    }

    #[DataProvider('otherFormats')]
    public function testAValueOfAnotherFormatIsRefused(string $sealed): void
    {
        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessageIsOrContains('The sealed code of a gift card is not of the format pcsv.v1.xchacha20poly1305.<base64url>.');

        new GiftCardCodeSeal('secret')->open($sealed, 'ada@example.com');
    }
}
