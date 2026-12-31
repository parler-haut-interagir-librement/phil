<?php

declare(strict_types=1);

namespace Phil\WalletPasses\Tests\Unit\Apple;

use LogicException;
use Phil\WalletPasses\Apple\AuthenticationTokens;
use Phil\WalletPasses\Exception\InvalidIdentity;
use Phil\WalletPasses\Tests\Unit\Fixture\Authority;
use Phil\WalletPasses\Tests\Unit\Fixture\Passes;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(AuthenticationTokens::class)]
final class AuthenticationTokensTest extends TestCase
{
    private const string OLD = 'old-secret-of-thirty-two-bytes-ok';

    private const string NEW = 'new-secret-of-thirty-two-bytes-ok';

    public function testTheTokenOfAPassSurvivesARotation(): void
    {
        $before = new AuthenticationTokens(['k1' => self::OLD]);
        $after = new AuthenticationTokens(['k2' => self::NEW, 'k1' => self::OLD]);
        $token = $before->tokenFor(Authority::TYPE, Passes::SERIAL, 'k1');

        self::assertSame('k2', $after->currentKey());
        self::assertSame($token, $after->tokenFor(Authority::TYPE, Passes::SERIAL, 'k1'));
        self::assertTrue($after->matches($token, Authority::TYPE, Passes::SERIAL, 'k1'));
    }

    public function testATokenIsThatOfOnePassAndOneSecret(): void
    {
        $tokens = new AuthenticationTokens(['k2' => self::NEW, 'k1' => self::OLD]);
        $token = $tokens->tokenFor(Authority::TYPE, Passes::SERIAL, 'k1');

        self::assertFalse($tokens->matches($token, Authority::TYPE, 'other', 'k1'));
        self::assertFalse($tokens->matches($token, 'pass.example.other', Passes::SERIAL, 'k1'));
        self::assertFalse($tokens->matches($token, Authority::TYPE, Passes::SERIAL, 'k2'));
        self::assertFalse(new AuthenticationTokens(['k2' => self::NEW])->matches($token, Authority::TYPE, Passes::SERIAL, 'k1'));
    }

    public function testARemovedSecretMakesNoToken(): void
    {
        $this->expectException(InvalidIdentity::class);

        new AuthenticationTokens(['k2' => self::NEW])->tokenFor(Authority::TYPE, Passes::SERIAL, 'k1');
    }

    public function testAShortSecretIsRefused(): void
    {
        $this->expectException(InvalidIdentity::class);

        new AuthenticationTokens(['k1' => str_repeat('a', 31)]);
    }

    /**
     * The tokens already in the passes must not change with a new version of the package.
     */
    public function testATokenNeverChanges(): void
    {
        self::assertSame('3793c0761ead3c3f483d60b856a6c03ca2e8e8a8611e7b03a16cada1443816b8', new AuthenticationTokens(['k1' => str_repeat('a', 32)])->tokenFor('pass.example.ticket', '42', 'k1'));
    }

    public function testASecretIsNeeded(): void
    {
        $this->expectException(InvalidIdentity::class);

        new AuthenticationTokens([]);
    }

    #[DataProvider('names')]
    public function testABadlyNamedSecretIsRefused(int|string $name): void
    {
        $this->expectException(InvalidIdentity::class);

        new AuthenticationTokens([$name => self::OLD]);
    }

    /**
     * @return iterable<string, array{int|string}>
     */
    public static function names(): iterable
    {
        yield 'a number' => [2027];
        yield 'a digit first' => ['1k'];
        yield 'a space after it' => ['k1 '];
        yield 'a line after it' => ["k1\n"];
    }

    public function testTheSecretsAreNeitherShownNorSerialized(): void
    {
        $tokens = new AuthenticationTokens(['k1' => self::OLD]);
        self::assertStringNotContainsString(self::OLD, print_r($tokens, true));
        self::assertStringContainsString('[k1] => (hidden)', print_r($tokens, true));

        $this->expectException(LogicException::class);
        serialize($tokens);
    }
}
