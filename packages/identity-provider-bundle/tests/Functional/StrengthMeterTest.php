<?php

declare(strict_types=1);

namespace Phil\IdentityProviderBundle\Tests\Functional;

use Override;
use Phil\IdentityProviderBundle\Infrastructure\Twig\IdentityExtension;
use Phil\IdentityProviderBundle\Tests\Functional\App\TestKernel;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Component\HttpKernel\KernelInterface;

/**
 * The meter of `password.strength_meter` around the field of a new password.
 */
#[CoversClass(IdentityExtension::class)]
final class StrengthMeterTest extends FunctionalTestCase
{
    /**
     * @param array<array-key, mixed> $options
     */
    #[Override]
    protected static function createKernel(array $options = []): KernelInterface
    {
        return new TestKernel(identity: ['password' => ['strength_meter' => true, 'min_score' => 3]]);
    }

    public function testTheMeterTurnsFromRedAtTheLowestScoreAndNeverRefuses(): void
    {
        $crawler = $this->client->request('GET', '/register');
        self::assertResponseIsSuccessful();

        $recipe = $crawler->filter('[data-controller="password-strength"]');
        self::assertCount(1, $recipe);
        self::assertNull($recipe->attr('data-password-strength-min-score-value'));
        self::assertSame(['Very weak', 'Weak', 'Fair', 'Strong', 'Very strong'], json_decode((string) $recipe->attr('data-password-strength-labels-value'), true, flags: \JSON_THROW_ON_ERROR));
        self::assertCount(1, $recipe->filter('input#phil-identity-password[name="password"][data-password-strength-target="input"][autocomplete="new-password"]'));
        self::assertSame('3', $recipe->filter('meter[data-password-strength-target="meter"]')->attr('low'));
        self::assertCount(1, $recipe->filter('[data-password-strength-target="label"][aria-live="polite"]'));
    }
}
