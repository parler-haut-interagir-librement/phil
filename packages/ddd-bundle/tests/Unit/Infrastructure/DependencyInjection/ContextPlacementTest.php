<?php

declare(strict_types=1);

namespace Phil\DddBundle\Tests\Unit\Infrastructure\DependencyInjection;

use LogicException;
use Override;
use Phil\DddBundle\Infrastructure\DependencyInjection\ContextPlacement;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Resource\ClassExistenceResource;
use Symfony\Component\Config\Resource\ReflectionClassResource;
use Symfony\Component\Config\Resource\SelfCheckingResourceInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\Filesystem\Filesystem;

#[CoversClass(ContextPlacement::class)]
final class ContextPlacementTest extends TestCase
{
    private const string MAPPING = __DIR__.'/../../../Functional/Mapping/App';

    private string $project;

    #[Override]
    protected function setUp(): void
    {
        $this->project = sys_get_temp_dir().'/phil-ddd-bundle-test/'.bin2hex(random_bytes(8));
        new Filesystem()->mkdir($this->project.'/src');
    }

    #[Override]
    protected function tearDown(): void
    {
        new Filesystem()->remove($this->project);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function inPlace(): iterable
    {
        yield 'a template' => ['src/OrderManagement/Infrastructure/templates/order/show.html.twig'];
        yield 'a script' => ['src/OrderManagement/Infrastructure/assets/lib/total.js'];
        yield 'a controller' => ['src/OrderManagement/Infrastructure/assets/controllers/order_management/list/preview_controller.js'];
        yield 'a file that is no script' => ['src/OrderManagement/Infrastructure/assets/preview_controller.json'];
        yield 'a catalog' => ['src/OrderManagement/Infrastructure/translations/order_management.fr.yaml'];
        yield 'an ICU catalog' => ['src/OrderManagement/Infrastructure/translations/order_management+intl-icu.fr_CA.yaml'];
        yield 'a message of a bundle, translated again by Shared' => ['src/Shared/Infrastructure/translations/validators.fr.yaml'];
        yield 'a file of another kind' => ['src/OrderManagement/README.md'];
        yield 'a class that is no entity' => ['src/Kernel.php'];
        yield 'the base template' => ['templates/base.html.twig'];
        yield 'a layout' => ['templates/layout/page.html.twig'];
        yield 'a template of a bundle' => ['templates/bundles/TwigBundle/Exception/error.html.twig'];
        yield 'an entry point' => ['assets/app.js'];
        yield 'a package' => ['assets/vendor/@hotwired/turbo/turbo.index.js'];
        yield 'a main style sheet' => ['assets/styles/app.css'];
        yield 'a configuration' => ['config/packages/twig.yaml'];
    }

    #[DataProvider('inPlace')]
    public function testAFileInItsPlacePasses(string $file): void
    {
        $this->expectNotToPerformAssertions();
        new Filesystem()->dumpFile($this->project.'/'.$file, '');

        $this->check();
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function outOfPlace(): iterable
    {
        yield 'a template in another layer' => ['src/OrderManagement/Application/show.html.twig', 'OrderManagement/Infrastructure/templates/'];
        yield 'a template in a folder that only starts the same' => ['src/OrderManagement/Infrastructure/templates_old/show.html.twig', 'OrderManagement/Infrastructure/templates/'];
        yield 'a template in no context' => ['src/show.html.twig', '<Context>/Infrastructure/templates/'];
        yield 'a script in another folder' => ['src/OrderManagement/Infrastructure/total.js', 'OrderManagement/Infrastructure/assets/'];
        yield 'a controller without the folder of its context' => ['src/OrderManagement/Infrastructure/assets/controllers/preview_controller.js', 'OrderManagement/Infrastructure/assets/controllers/order_management/'];
        yield 'a controller in the folder of another context' => ['src/OrderManagement/Infrastructure/assets/controllers/billing/preview-controller.js', 'OrderManagement/Infrastructure/assets/controllers/order_management/'];
        yield 'a controller in no context' => ['src/preview_controller.js', '<Context>/Infrastructure/assets/controllers/<context>/'];
        yield 'a YAML file in another folder' => ['src/OrderManagement/Infrastructure/config/routes.yaml', 'OrderManagement/Infrastructure/translations/'];
        yield 'a catalog of another domain' => ['src/OrderManagement/Infrastructure/translations/messages.fr.yaml', 'OrderManagement/Infrastructure/translations/order_management.<locale>.yaml'];
        yield 'a catalog without a language' => ['src/OrderManagement/Infrastructure/translations/order_management.yaml', 'OrderManagement/Infrastructure/translations/order_management.<locale>.yaml'];
        yield 'a catalog of a longer domain' => ['src/OrderManagement/Infrastructure/translations/my_order_management.fr.yaml', 'OrderManagement/Infrastructure/translations/order_management.<locale>.yaml'];
        yield 'a catalog of a domain that only looks the same' => ['src/Order_Desk/Infrastructure/translations/order-desk.fr.yaml', 'Order_Desk/Infrastructure/translations/order.desk.<locale>.yaml'];
        yield 'a catalog of Shared in another folder' => ['src/Shared/validators.fr.yaml', 'Shared/Infrastructure/translations/'];
        yield 'a global template' => ['templates/order/show.html.twig', '<Context>/Infrastructure/templates/'];
        yield 'a second global template' => ['templates/order/base.html.twig', '<Context>/Infrastructure/templates/'];
        yield 'a global controller' => ['assets/controllers/preview_controller.js', '<Context>/Infrastructure/assets/controllers/<context>/'];
        yield 'a global controller at the root' => ['assets/preview_controller.js', '<Context>/Infrastructure/assets/controllers/<context>/'];
        yield 'a global script' => ['assets/lib/total.js', '<Context>/Infrastructure/assets/'];
        yield 'a global catalog' => ['translations/messages.fr.yaml', '<Context>/Infrastructure/translations/'];
    }

    #[DataProvider('outOfPlace')]
    public function testAFileOutOfItsPlaceStopsTheBuild(string $file, string $expected): void
    {
        new Filesystem()->dumpFile($this->project.'/'.$file, '');

        $this->expectException(LogicException::class);
        $this->expectExceptionMessageIs("These files are out of the place \"phil_ddd.context_placement\" asks for:\n - ".$file.': expected in '.$expected);

        $this->check();
    }

    public function testEveryFileIsNamedAtOnce(): void
    {
        new Filesystem()->dumpFile($this->project.'/src/Billing/show.html.twig', '');
        new Filesystem()->dumpFile($this->project.'/translations/messages.fr.yaml', '');

        $this->expectException(LogicException::class);
        $this->expectExceptionMessageIsOrContains(" - src/Billing/show.html.twig: expected in Billing/Infrastructure/templates/\n - translations/messages.fr.yaml: expected in <Context>/Infrastructure/translations/");

        $this->check();
    }

    /**
     * `Billing` and `Ordering` hold their entity in their domain, `Legacy` does not.
     */
    public function testAnEntityBelongsToADomain(): void
    {
        $builder = new ContainerBuilder();

        try {
            new ContextPlacement($builder, self::MAPPING)->check(self::MAPPING.'/src');
            self::fail('The entity of Legacy is out of place.');
        } catch (LogicException $logicException) {
            self::assertStringEndsWith("asks for:\n - src/Legacy/Stamp.php: expected in Legacy/Domain/", $logicException->getMessage());
        }

        self::assertCount(3, array_filter($builder->getResources(), static fn (object $resource): bool => $resource instanceof ReflectionClassResource));
    }

    /**
     * A file that names the attribute without carrying it, or whose class cannot be loaded, is not an entity.
     */
    public function testAClassThatIsNotAnEntityBelongsAnywhere(): void
    {
        $this->expectNotToPerformAssertions();
        new Filesystem()->dumpFile($this->project.'/src/Billing/Reader.php', "<?php\n\nnamespace App\\Billing;\n\nuse Doctrine\\ORM\\Mapping\\Entity;\n\nfinal class Reader\n{\n}\n");
        new Filesystem()->dumpFile($this->project.'/src/Billing/functions.php', "<?php\n\n// Doctrine\\ORM\\Mapping\\Entity\n");

        $this->check();
    }

    /**
     * Such a file is not looked up as a class: one that cannot be loaded would add a resource to watch.
     */
    #[TestWith(['use Doctrine\\ORM\\Mapping\\Embeddable;'])]
    #[TestWith(['// The Entity of another library.'])]
    public function testAFileThatDoesNotNameTheAttributeIsNotLoaded(string $line): void
    {
        new Filesystem()->dumpFile($this->project.'/src/Billing/Missing.php', "<?php\n\nnamespace App\\Billing;\n\n".$line."\n");

        $builder = new ContainerBuilder();
        new ContextPlacement($builder, $this->project)->check($this->project.'/src');

        self::assertSame([], array_filter($builder->getResources(), static fn (object $resource): bool => $resource instanceof ClassExistenceResource));
    }

    /**
     * The namespace is the statement, not a comment that quotes one.
     */
    public function testACommentIsNotTheNamespace(): void
    {
        new Filesystem()->dumpFile($this->project.'/src/Billing/Missing.php', "<?php\n\n// Moved from the namespace App\\Old;\nnamespace App\\Billing;\n\nuse Doctrine\\ORM\\Mapping\\Entity;\n");

        $builder = new ContainerBuilder();
        // The container watches a missing class only when an autoloader outside vendor/ could find it one day, as the
        // one of an application finds App\: installed on its own, the bundle has none.
        $loader = static function (string $class): void {};
        spl_autoload_register($loader);

        try {
            new ContextPlacement($builder, $this->project)->check($this->project.'/src');
        } finally {
            spl_autoload_unregister($loader);
        }

        self::assertContains('App\\Billing\\Missing', array_map(strval(...), $builder->getResources()));
    }

    /**
     * The parent comes from a package that is not installed: the class cannot be an entity the application uses.
     */
    public function testAClassWhoseParentIsMissingIsLeftAlone(): void
    {
        $this->expectNotToPerformAssertions();
        $file = $this->project.'/src/Billing/OrphanStamp.php';
        new Filesystem()->dumpFile($file, "<?php\n\nnamespace App\\Billing;\n\nuse Doctrine\\ORM\\Mapping\\Entity;\n\n#[Entity]\nfinal class OrphanStamp extends \\Missing\\Stamp\n{\n}\n");
        $loader = static function (string $class) use ($file): void {
            if ('App\Billing\OrphanStamp' === $class) {
                require $file;
            }
        };
        spl_autoload_register($loader);

        try {
            $this->check();
        } finally {
            spl_autoload_unregister($loader);
        }
    }

    public function testASourceDirectoryOutsideTheProjectIsNamedInFull(): void
    {
        new Filesystem()->dumpFile($this->project.'/src/show.html.twig', '');
        new Filesystem()->mkdir($this->project.'/application');

        $this->expectException(LogicException::class);
        $this->expectExceptionMessageIsOrContains(' - '.realpath($this->project).'/src/show.html.twig: expected in');

        new ContextPlacement(new ContainerBuilder(), $this->project.'/application')->check($this->project.'/src');
    }

    /**
     * A new file, or a folder that appears, builds the container again; a template of a layout does not.
     */
    public function testTheFoldersAreWatched(): void
    {
        $filesystem = new Filesystem();
        $filesystem->mkdir([$this->project.'/templates/layout', $this->project.'/assets/vendor']);

        $builder = new ContainerBuilder();
        new ContextPlacement($builder, $this->project)->check($this->project.'/src');
        $resources = $builder->getResources();
        // Written to the cache, a resource records what it watches.
        serialize($resources);

        self::assertSame(0, $this->stale($resources));

        $filesystem->dumpFile($this->project.'/templates/layout/page.html.twig', '');
        $filesystem->dumpFile($this->project.'/assets/vendor/turbo.js', '');
        self::assertSame(0, $this->stale($resources));

        $filesystem->dumpFile($this->project.'/src/Billing/show.html.twig', '');
        self::assertSame(1, $this->stale($resources));

        $filesystem->mkdir($this->project.'/translations');
        self::assertSame(2, $this->stale($resources));
    }

    /**
     * @param array<array-key, mixed> $resources
     */
    private function stale(array $resources): int
    {
        return \count(array_filter($resources, static fn (mixed $resource): bool => $resource instanceof SelfCheckingResourceInterface && !$resource->isFresh(time() + 1)));
    }

    private function check(): void
    {
        new ContextPlacement(new ContainerBuilder(), $this->project)->check($this->project.'/src');
    }
}
