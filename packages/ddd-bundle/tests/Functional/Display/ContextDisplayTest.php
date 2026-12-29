<?php

declare(strict_types=1);

namespace Phil\DddBundle\Tests\Functional\Display;

use Override;
use Phil\DddBundle\PhilDddBundle;
use Phil\DddBundle\Tests\Functional\Display\App\DisplayKernel;
use Phil\DddBundle\Tests\Functional\FunctionalTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\AssetMapper\AssetMapperInterface;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Filesystem\Path;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\KernelInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;

/**
 * What the contexts of `App/` display, reached under names that carry the context, without a line of `twig` or
 * `stimulus` configuration.
 */
#[CoversClass(PhilDddBundle::class)]
final class ContextDisplayTest extends KernelTestCase
{
    private const string LOADER = '@symfony/stimulus-bundle/controllers.js';

    private ?string $copy = null;

    #[Override]
    protected function setUp(): void
    {
        FunctionalTestCase::skipWithoutEventDispatcher();
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        if (null !== $this->copy) {
            new Filesystem()->remove($this->copy);
        }
    }

    public function testEachContextHasItsTwigNamespace(): void
    {
        self::bootKernel();

        self::assertSame("The preview of Billing.\n", $this->render('@Billing/show.html.twig'));
        self::assertSame("The preview of Ordering.\n", $this->render('@Ordering/show.html.twig'));
        self::assertSame("Shared with every context.\n", $this->render('@Shared/show.html.twig'));
        self::assertSame("The greeting of the bundle.\n", $this->render('@Greeting/show.html.twig'));
    }

    public function testTheSameAssetOfTwoContextsIsServedAtTwoAddresses(): void
    {
        self::bootKernel();

        self::assertStringContainsString('<title>Billing</title>', $this->served('billing/images/logo.svg'));
        self::assertStringContainsString('<title>Ordering</title>', $this->served('ordering/images/logo.svg'));
    }

    /**
     * The folder below `controllers/` carries the context: StimulusBundle takes the identifier from the path below a
     * controller path, and has no prefix to configure.
     */
    public function testTheSameControllerOfTwoContextsHasTwoIdentifiersAndTwoFiles(): void
    {
        self::bootKernel();

        $controllers = $this->controllers();

        self::assertSame('billing/controllers/billing/preview_controller.js', $controllers['billing--preview'] ?? null);
        self::assertSame('ordering/controllers/ordering/preview_controller.js', $controllers['ordering--preview'] ?? null);
        self::assertStringContainsString("previewed = 'billing'", $this->served($controllers['billing--preview']));
        self::assertStringContainsString("previewed = 'ordering'", $this->served($controllers['ordering--preview']));
    }

    public function testTheControllersOfTheApplicationStay(): void
    {
        self::bootKernel();

        self::assertSame('controllers/menu_controller.js', $this->controllers()['menu'] ?? null);
    }

    public function testATranslationOfSharedWinsOverTheOneOfABundle(): void
    {
        self::bootKernel();
        $translator = self::getContainer()->get('translator');
        self::assertInstanceOf(TranslatorInterface::class, $translator);

        self::assertSame('Hello from Shared', $translator->trans('hello', [], 'greeting', 'en'));
        self::assertSame('Bye from the bundle', $translator->trans('bye', [], 'greeting', 'en'));
    }

    public function testSwitchedOffNothingOfTheContextsIsReached(): void
    {
        self::bootKernel(['configuration' => ['context_assets' => false, 'context_templates' => false]]);

        self::assertFalse($this->twig()->getLoader()->exists('@Billing/show.html.twig'));
        self::assertNull($this->assets()->getAsset('billing/images/logo.svg'));
        self::assertSame(['menu'], array_keys($this->controllers()));
    }

    /**
     * In debug, the second kernel finds the container of the first in the cache. A process keeps the freshness of a
     * container it has checked: one test, one rebuild.
     */
    public function testAContextThatAppearsRebuildsTheContainer(): void
    {
        $directory = $this->copy();
        self::bootKernel(['directory' => $directory]);
        self::assertFalse($this->twig()->getLoader()->exists('@Shipping/parcel/show.html.twig'));
        self::ensureKernelShutdown();

        new Filesystem()->dumpFile($directory.'/src/Shipping/Infrastructure/templates/parcel/show.html.twig', 'The parcel.');
        new Filesystem()->dumpFile($directory.'/src/Shipping/Infrastructure/assets/images/logo.svg', '<svg/>');
        self::bootKernel(['directory' => $directory]);

        self::assertSame('The parcel.', $this->render('@Shipping/parcel/show.html.twig'));
        self::assertSame('<svg/>', $this->served('shipping/images/logo.svg'));
    }

    /**
     * The container is rebuilt with the new controller path. AssetMapper keeps the script that registers the
     * controllers in a cache of its own, which watches only the paths it knew: that one has to be cleared.
     */
    public function testTheFirstControllerOfAContextRebuildsTheContainer(): void
    {
        $directory = $this->copy();
        new Filesystem()->mkdir($directory.'/src/Shared/Infrastructure/assets');
        self::bootKernel(['directory' => $directory]);
        self::assertArrayNotHasKey('shared--dialog', $this->controllers());
        self::ensureKernelShutdown();

        new Filesystem()->dumpFile($directory.'/src/Shared/Infrastructure/assets/controllers/shared/dialog_controller.js', 'export default class {}');
        new Filesystem()->remove($directory.'/var/cache/asset_mapper');
        self::bootKernel(['directory' => $directory]);

        self::assertArrayHasKey('shared--dialog', $this->controllers());
    }

    private function copy(): string
    {
        $this->copy = sys_get_temp_dir().'/phil-ddd-bundle-test/'.bin2hex(random_bytes(8));
        new Filesystem()->mirror(__DIR__.'/App', $this->copy);

        return $this->copy;
    }

    /**
     * @param array<array-key, mixed> $options
     */
    #[Override]
    protected static function createKernel(array $options = []): KernelInterface
    {
        $directory = $options['directory'] ?? __DIR__.'/App';
        self::assertIsString($directory);
        $configuration = $options['configuration'] ?? [];
        self::assertIsArray($configuration);

        /** @var array<string, mixed> $configuration */
        return new DisplayKernel('test', true, $directory, $configuration);
    }

    private function twig(): Environment
    {
        $twig = self::getContainer()->get('twig');
        self::assertInstanceOf(Environment::class, $twig);

        return $twig;
    }

    private function render(string $template): string
    {
        return $this->twig()->render($template);
    }

    private function assets(): AssetMapperInterface
    {
        $assets = self::getContainer()->get('asset_mapper');
        self::assertInstanceOf(AssetMapperInterface::class, $assets);

        return $assets;
    }

    /**
     * What a browser receives at the public address of an asset.
     */
    private function served(string $logicalPath): string
    {
        $path = $this->assets()->getPublicPath($logicalPath);
        self::assertNotNull($path, $logicalPath);
        self::assertNotNull(self::$kernel);

        $response = self::$kernel->handle(Request::create($path));
        self::assertSame(200, $response->getStatusCode(), $path);

        return $response instanceof BinaryFileResponse ? $response->getFile()->getContent() : (string) $response->getContent();
    }

    /**
     * The controllers of the script that registers them, as a browser receives it: `import controller_0 from "<path>"`,
     * then `"<identifier>": controller_0`.
     *
     * @return array<string, string> the logical path of each controller, by identifier
     */
    private function controllers(): array
    {
        $directory = \dirname((string) $this->assets()->getPublicPath(self::LOADER));
        $loader = $this->served(self::LOADER);
        preg_match_all('/import (controller_\d+) from "([^"]+)"/', $loader, $imports);
        $paths = array_combine($imports[1], $imports[2]);
        preg_match_all('/"([^"]+)": (controller_\d+)/', $loader, $identifiers);

        return array_map(
            static fn (string $variable): string => Path::makeRelative(Path::makeAbsolute($paths[$variable], $directory), '/assets'),
            array_combine($identifiers[1], $identifiers[2]),
        );
    }
}
