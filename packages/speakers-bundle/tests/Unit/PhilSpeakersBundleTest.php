<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Tests\Unit;

use Phil\SpeakersBundle\PhilSpeakersBundle;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\ExtensionInterface;

#[CoversClass(PhilSpeakersBundle::class)]
final class PhilSpeakersBundleTest extends TestCase
{
    public function testTheConfigurationIsEnabledByDefault(): void
    {
        self::assertTrue($this->load([])->getParameter('phil_speakers.enabled'));
    }

    public function testTheConfigurationCanBeDisabled(): void
    {
        self::assertFalse($this->load([['enabled' => false]])->getParameter('phil_speakers.enabled'));
    }

    public function testTheAlias(): void
    {
        self::assertSame('phil_speakers', $this->extension()->getAlias());
    }

    /**
     * @param list<array<string, mixed>> $configs
     */
    private function load(array $configs): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $this->extension()->load($configs, $container);

        return $container;
    }

    private function extension(): ExtensionInterface
    {
        $extension = new PhilSpeakersBundle()->getContainerExtension();
        self::assertInstanceOf(ExtensionInterface::class, $extension);

        return $extension;
    }
}
