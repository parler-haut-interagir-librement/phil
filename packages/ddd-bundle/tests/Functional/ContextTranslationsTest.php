<?php

declare(strict_types=1);

namespace Phil\DddBundle\Tests\Functional;

use Override;
use Phil\DddBundle\PhilDddBundle;
use Phil\DddBundle\Tests\Functional\App\TestKernel;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Component\HttpKernel\KernelInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The catalog of `App/src/Membership/Infrastructure/translations/`, reached by the translator of the application
 * without a line of `translation` configuration.
 */
#[CoversClass(PhilDddBundle::class)]
final class ContextTranslationsTest extends FunctionalTestCase
{
    public function testTheTranslatorReadsTheCatalogOfAContext(): void
    {
        self::assertSame('No member has this identifier.', $this->translator()->trans('member.unknown', [], 'membership', 'en'));
    }

    public function testSwitchedOffTheCatalogOfAContextIsNotRead(): void
    {
        self::ensureKernelShutdown();
        self::bootKernel(['configuration' => [...TestKernel::CONFIGURATION, 'context_translations' => false]]);

        self::assertSame('member.unknown', $this->translator()->trans('member.unknown', [], 'membership', 'en'));
    }

    /**
     * @param array<array-key, mixed> $options
     */
    #[Override]
    protected static function createKernel(array $options = []): KernelInterface
    {
        $configuration = $options['configuration'] ?? TestKernel::CONFIGURATION;
        self::assertIsArray($configuration);

        /** @var array<string, mixed> $configuration */
        return new TestKernel('test', true, $configuration);
    }

    private function translator(): TranslatorInterface
    {
        return $this->service('translator', TranslatorInterface::class);
    }
}
