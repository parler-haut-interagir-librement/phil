<?php

declare(strict_types=1);

namespace Phil\LiveStreamBundle\Tests\Unit;

use Phil\LiveStreamBundle\Application\Contract\LiveStatus;
use Phil\LiveStreamBundle\Application\StatusRefresher;
use Phil\LiveStreamBundle\Domain\Service\CaptionSegmenter;
use Phil\LiveStreamBundle\Domain\Service\MediaPlaylistReader;
use Phil\LiveStreamBundle\Domain\Service\SimilarQuestions;
use Phil\LiveStreamBundle\Infrastructure\Html\FacadeHtml;
use Phil\LiveStreamBundle\Infrastructure\JsonLd\LiveStreamJsonLd;
use Phil\LiveStreamBundle\Infrastructure\Owncast\OwncastStatus;
use Phil\LiveStreamBundle\PhilLiveStreamBundle;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Extension\ExtensionInterface;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\HttpClient\MockHttpClient;

#[CoversClass(PhilLiveStreamBundle::class)]
final class PhilLiveStreamBundleTest extends TestCase
{
    public function testTheConfigurationIsEnabledByDefault(): void
    {
        self::assertTrue($this->load([])->getParameter('phil_live_stream.enabled'));
    }

    public function testDisabledItRegistersNothing(): void
    {
        $container = $this->load([['enabled' => false]]);

        self::assertFalse($container->getParameter('phil_live_stream.enabled'));
        self::assertFalse($container->hasDefinition(SimilarQuestions::class));
    }

    public function testTheAlias(): void
    {
        self::assertSame('phil_live_stream', $this->extension()->getAlias());
    }

    public function testTheServicesWithTheirDefaults(): void
    {
        $container = $this->load([]);

        foreach ([MediaPlaylistReader::class, CaptionSegmenter::class, FacadeHtml::class, LiveStreamJsonLd::class] as $service) {
            self::assertTrue($container->hasDefinition($service), $service);
        }

        self::assertSame([90], $container->getDefinition(SimilarQuestions::class)->getArguments());
        self::assertEquals([new Reference('http_client'), 5.0], $container->getDefinition(OwncastStatus::class)->getArguments());
        self::assertSame(OwncastStatus::class, (string) $container->getAlias(LiveStatus::class));
        self::assertEquals([
            new Reference(LiveStatus::class),
            new Reference('clock'),
            new Reference('event_dispatcher', ContainerInterface::NULL_ON_INVALID_REFERENCE),
        ], $container->getDefinition(StatusRefresher::class)->getArguments());
    }

    public function testTheSettings(): void
    {
        $container = $this->load([['similarity_threshold' => 80, 'owncast_timeout' => 2.5]]);

        self::assertSame([80], $container->getDefinition(SimilarQuestions::class)->getArguments());
        self::assertSame(2.5, $container->getDefinition(OwncastStatus::class)->getArgument(1));
    }

    public function testTheServicesBuild(): void
    {
        $container = $this->load([]);
        $container->register('http_client', MockHttpClient::class);
        $container->register('event_dispatcher', EventDispatcher::class);
        $container->register('clock', MockClock::class);

        foreach ([SimilarQuestions::class, MediaPlaylistReader::class, CaptionSegmenter::class, FacadeHtml::class, LiveStreamJsonLd::class, StatusRefresher::class] as $service) {
            $container->getDefinition($service)->setPublic(true);
        }

        $container->compile(true);

        $similarity = $container->get(SimilarQuestions::class);
        self::assertInstanceOf(SimilarQuestions::class, $similarity);
        self::assertSame(90, $similarity->threshold);
        self::assertInstanceOf(StatusRefresher::class, $container->get(StatusRefresher::class));
        self::assertInstanceOf(FacadeHtml::class, $container->get(FacadeHtml::class));
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function invalidSettings(): iterable
    {
        yield 'a threshold below 50' => [['similarity_threshold' => 49]];
        yield 'a threshold above 100' => [['similarity_threshold' => 101]];
        yield 'a timeout below half a second' => [['owncast_timeout' => 0.4]];
        yield 'a timeout above 30 seconds' => [['owncast_timeout' => 30.1]];
    }

    /**
     * @param array<string, mixed> $settings
     */
    #[DataProvider('invalidSettings')]
    public function testTheBounds(array $settings): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->load([$settings]);
    }

    public function testTheBoundsAreIncluded(): void
    {
        self::assertSame([50], $this->load([['similarity_threshold' => 50, 'owncast_timeout' => 0.5]])->getDefinition(SimilarQuestions::class)->getArguments());
        self::assertSame(30.0, $this->load([['similarity_threshold' => 100, 'owncast_timeout' => 30.0]])->getDefinition(OwncastStatus::class)->getArgument(1));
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
        $extension = new PhilLiveStreamBundle()->getContainerExtension();
        self::assertInstanceOf(ExtensionInterface::class, $extension);

        return $extension;
    }
}
