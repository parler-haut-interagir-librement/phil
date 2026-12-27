<?php

declare(strict_types=1);

namespace Phil\LivePreviewBundle\Tests\Functional;

use Phil\LivePreviewBundle\Application\Contract\PreviewTarget;
use Phil\LivePreviewBundle\Application\PreviewMode;
use Phil\LivePreviewBundle\Application\PreviewRequest;
use Phil\LivePreviewBundle\Tests\Functional\App\ArticleRepository;
use Phil\LivePreviewBundle\Tests\Functional\App\ArticleType;
use Phil\LivePreviewBundle\Tests\Functional\App\Entity\Article;
use Phil\LivePreviewBundle\Tests\Functional\App\TestKernel;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Form\Form;
use Symfony\Component\Form\FormFactoryInterface;
use Twig\Environment;

/**
 * The target of `doc/usage.md`, run as it is written, in both languages, on the classes of the test application.
 */
#[CoversNothing]
final class DocumentationTest extends TestCase
{
    public function testTheTargetOfTheDocumentationRendersAnArticle(): void
    {
        // TwigBundle has its form extension only where symfony/form is required for production, as in the monorepo.
        if (!ContainerBuilder::willBeAvailable('symfony/form', Form::class, ['symfony/twig-bundle'])) {
            self::markTestSkipped('The application of the tests needs the monorepo.');
        }

        $code = [];

        foreach (['doc/usage.md', 'doc/fr/usage.md'] as $page) {
            self::assertSame(1, preg_match('/```php\n(.+?)```/s', (string) file_get_contents(\dirname(__DIR__, 2).'/'.$page), $matches), $page);
            $code[] = $matches[1];
        }

        self::assertSame($code[0], $code[1]);

        class_alias(Article::class, 'App\Entity\Article');
        class_alias(ArticleRepository::class, 'App\Repository\ArticleRepository');
        class_alias(ArticleType::class, 'App\Form\ArticleType');
        $file = TestKernel::root().'/ArticlePreview.php';
        new Filesystem()->dumpFile($file, "<?php\n\nnamespace App\\Preview;\n\n".$code[0]);

        require $file;

        self::assertSame(1, preg_match('/^final (?:readonly )?class (\w+)/m', $code[0], $matches));
        $documented = 'App\Preview\\'.$matches[1];
        self::assertTrue(class_exists($documented, false));

        $kernel = new TestKernel('test', true);
        $kernel->boot();
        $kernel->resetDatabase();

        $container = $kernel->getContainer()->get('test.service_container');
        self::assertInstanceOf(ContainerInterface::class, $container);
        $target = new ReflectionClass($documented)->newInstance($container->get(ArticleRepository::class), $container->get(FormFactoryInterface::class), $container->get(Environment::class));
        self::assertInstanceOf(PreviewTarget::class, $target);

        self::assertSame(['article', ['page', 'card']], [$target->name(), array_map(static fn (PreviewMode $mode): string => $mode->name, $target->modes())]);
        $subject = $target->subject('1');
        self::assertInstanceOf(Article::class, $subject);
        $page = $target->render($subject, new PreviewRequest($target->modes()[0], '1', ['article' => ['title' => 'Typed']], 'en'));
        self::assertStringContainsString('<h1>Typed</h1>', $page->html);
        self::assertSame('A saved title', $subject->title);
        $kernel->shutdown();
    }
}
