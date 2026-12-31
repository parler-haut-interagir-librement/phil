<?php

declare(strict_types=1);

namespace Phil\WalletPasses\Tests\Unit\Google;

use LogicException;
use Phil\WalletPasses\Exception\InvalidIdentity;
use Phil\WalletPasses\Google\ServiceAccount;
use Phil\WalletPasses\Tests\Unit\Fixture\Authority;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(ServiceAccount::class)]
final class ServiceAccountTest extends TestCase
{
    /**
     * @param array<string, mixed> $changes
     */
    #[DataProvider('refused')]
    public function testAKeyIsRefused(array $changes): void
    {
        $this->expectException(InvalidIdentity::class);

        ServiceAccount::fromJson(Authority::serviceAccount($changes)[0]);
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function refused(): iterable
    {
        yield 'another kind of key' => [['type' => 'authorized_user']];
        yield 'no address' => [['client_email' => 'nobody']];
        yield 'a token endpoint that is not Google' => [['token_uri' => 'https://example.org/token']];
        yield 'an identifier that is not hexadecimal' => [['private_key_id' => "a\nb"]];
        yield 'an identifier ended by a line' => [['private_key_id' => "ab\n"]];
        yield 'no private key' => [['private_key' => 'nothing']];
        yield 'a private key that is no text' => [['private_key' => null]];
        yield 'a value too deep' => [['more' => [[[[[[[]]]]]]]]];
    }

    public function testWhatGoogleAddsIsIgnored(): void
    {
        self::assertSame('wallet@example.iam.gserviceaccount.com', ServiceAccount::fromJson(Authority::serviceAccount(['more' => [[[[[[]]]]]]])[0])->clientEmail);
    }

    public function testAShortKeyIsRefused(): void
    {
        $this->expectException(InvalidIdentity::class);

        ServiceAccount::fromJson(Authority::serviceAccount(bits: 1024)[0]);
    }

    public function testTheKeyIsNeitherShownNorSerialized(): void
    {
        $account = ServiceAccount::fromJson(Authority::serviceAccount()[0]);
        self::assertStringContainsString('[clientEmail] => wallet@example.iam.gserviceaccount.com', print_r($account, true));
        self::assertStringContainsString('[privateKey] => (hidden)', print_r($account, true));
        self::assertStringContainsString('[keyId] => abc123', print_r($account, true));
        self::assertStringNotContainsString('JWK', print_r($account, true));

        $this->expectException(LogicException::class);
        serialize($account);
    }
}
