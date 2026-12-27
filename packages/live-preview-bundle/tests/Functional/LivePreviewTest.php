<?php

declare(strict_types=1);

namespace Phil\LivePreviewBundle\Tests\Functional;

use Doctrine\ORM\EntityManagerInterface;
use Override;
use Phil\LivePreviewBundle\Application\PageChecks;
use Phil\LivePreviewBundle\Infrastructure\Check\AccessibilityPreviewCheck;
use Phil\LivePreviewBundle\Infrastructure\DependencyInjection\LivePreviewServices;
use Phil\LivePreviewBundle\Infrastructure\Http\FrameController;
use Phil\LivePreviewBundle\Infrastructure\Http\PreviewController;
use Phil\LivePreviewBundle\Infrastructure\Http\Routes;
use Phil\LivePreviewBundle\Infrastructure\Security\SecurityPreviewAccess;
use Phil\LivePreviewBundle\Infrastructure\Twig\PreviewPanel;
use Phil\LivePreviewBundle\PhilLivePreviewBundle;
use Phil\LivePreviewBundle\Tests\Functional\App\Entity\Article;
use Phil\LivePreviewBundle\Tests\Functional\App\TestKernel;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\AssetMapper\AssetMapperInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Form\Form;
use Symfony\Component\Security\Core\User\InMemoryUser;

/**
 * The bundle in an application that edits articles with a form, an entity and voters.
 */
#[CoversClass(AccessibilityPreviewCheck::class)]
#[CoversClass(FrameController::class)]
#[CoversClass(LivePreviewServices::class)]
#[CoversClass(PageChecks::class)]
#[CoversClass(PhilLivePreviewBundle::class)]
#[CoversClass(PreviewController::class)]
#[CoversClass(PreviewPanel::class)]
#[CoversClass(SecurityPreviewAccess::class)]
final class LivePreviewTest extends TestCase
{
    private const string ARTICLE = '/admin/_preview/render/article/page';

    private const array PANEL = ['HTTP_X_PHIL_LIVE_PREVIEW' => '1', 'HTTP_SEC_FETCH_SITE' => 'same-origin'];

    private ?TestKernel $kernel = null;

    #[Override]
    protected function setUp(): void
    {
        // TwigBundle has its form extension only where symfony/form is required for production, as in the monorepo.
        if (!ContainerBuilder::willBeAvailable('symfony/form', Form::class, ['symfony/twig-bundle'])) {
            self::markTestSkipped('The application of the tests needs the monorepo.');
        }
    }

    #[Override]
    protected function tearDown(): void
    {
        $this->kernel?->shutdown();
    }

    public function testThePreviewShowsTheInputAndSavesNothing(): void
    {
        $browser = $this->browser('ada');
        $body = $this->preview($browser, self::ARTICLE.'/1', [
            ['article[title]', 'A <b>new</b> title'], ['article[body]', '<p>Typed</p>'], ['article[tags][]', 'dice'], ['article[tags][]', 'maps'],
            ['article[date][year]', '2027'], ['article[date][month]', '2'], ['article[date][day]', '28'],
        ]);

        self::assertSame(200, $browser->getResponse()->getStatusCode());
        self::assertIsString($body['html']);
        $page = new Crawler($body['html']);
        self::assertSame('A <b>new</b> title', $page->filter('h1[data-preview-field="article[title]"]')->text());
        self::assertSame('Typed', $page->filter('div[data-preview-field="article[body]"]:not([data-preview-block]) p')->text());
        self::assertSame('dice and maps', $page->filter('[data-preview-field="article[tags]"]')->text());
        self::assertSame('2027-02-28', $page->filter('[data-preview-field="article[date]"]')->text());
        self::assertStringContainsString('Being edited', $page->text());

        // Neither the preview nor a flush that comes after it, from elsewhere, writes the input.
        $entityManager = $this->entityManager();
        $entityManager->flush();
        $entityManager->clear();
        self::assertSame('A saved title', $entityManager->find(Article::class, 1)?->title);
        self::assertSame(1, $entityManager->getRepository(Article::class)->count());
    }

    public function testTheChecksOfThePage(): void
    {
        $body = $this->preview($this->browser('ada'), self::ARTICLE.'/1', [['article[title]', 'Dice'], ['article[body]', '<img src="/dice.png">']]);

        self::assertIsArray($body['checks']);
        self::assertSame([['error', '<img src="/dice.png">'], ['warning', null]], array_map(null, array_column($body['checks'], 'level'), array_column($body['checks'], 'detail')));

        $card = $this->preview($this->browser('ada'), '/admin/_preview/render/article/card/1', [['article[title]', 'Dice']]);
        self::assertNull($card['checks']);
    }

    /**
     * Whoever may only read an article learns nothing from its preview, not even that it exists, unless the application
     * asks for the right to read.
     */
    #[DataProvider('people')]
    public function testWhoMayPreview(string $environment, ?string $name, string $article, int $status): void
    {
        $browser = $this->browser($name, $environment);
        $body = $this->preview($browser, self::ARTICLE.$article, [['article[title]', 'Typed']]);

        self::assertSame($status, $browser->getResponse()->getStatusCode());

        if (404 === $status) {
            $missing = $this->browser('ada', $environment);
            self::assertSame($this->preview($missing, self::ARTICLE.'/999', []), $body);
            self::assertSame(404, $missing->getResponse()->getStatusCode());
        }
    }

    /**
     * @return iterable<string, array{string, ?string, string, int}>
     */
    public static function people(): iterable
    {
        yield 'the editor' => ['test', 'ada', '/1', 200];
        yield 'a reader' => ['test', 'bob', '/1', 404];
        yield 'a visitor' => ['test', null, '/1', 404];
        yield 'a new article' => ['test', 'bob', '', 200];
        yield 'a new article of a visitor' => ['test', null, '', 404];
        yield 'a reader, with the right to read' => ['read', 'bob', '/1', 200];
        yield 'a visitor, with the right to read' => ['read', null, '/1', 404];
    }

    public function testAnAccountBlockedSinceTheFormWasOpenedSeesNothing(): void
    {
        $browser = $this->browser('ada');
        $browser->request('GET', '/admin/articles/1');
        self::assertSame(200, $browser->getResponse()->getStatusCode());
        // The user of the session is no longer one of the provider: Symfony signs the person out.
        $browser->loginUser(new InMemoryUser('erased', 'secret', ['ROLE_USER']));
        $this->preview($browser, self::ARTICLE, [['article[title]', 'Typed']]);

        self::assertSame(404, $browser->getResponse()->getStatusCode());
    }

    #[DataProvider('addresses')]
    public function testAnAddressThatNoPanelWrites(string $path): void
    {
        $browser = $this->browser('ada');
        $browser->request('POST', '/admin/_preview/render/'.$path, server: self::PANEL, content: '{"fields":[]}');

        self::assertSame(404, $browser->getResponse()->getStatusCode());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function addresses(): iterable
    {
        yield 'a NUL byte in the identifier' => ['article/page/1%00'];
        yield 'an identifier too long' => ['article/page/'.str_repeat('1', 129)];
        yield 'a line feed at the end' => ['article/page/1%0A'];
        yield 'another target' => ['poem/page/1'];
        yield 'another mode' => ['article/poster/1'];
        yield 'an identifier that is no number' => ['article/page/one'];
        yield 'a number no integer holds' => ['article/page/'.str_repeat('9', 30)];
    }

    public function testAFormLongerThanPhpReadsIsReadWhole(): void
    {
        $most = (int) \ini_get('max_input_vars');
        $fields = array_fill(0, min(1999, $most + 500), ['other[]', 'x']);
        $fields[] = ['article[title]', 'The last field'];
        $body = $this->preview($this->browser('ada'), self::ARTICLE.'/1', $fields);

        self::assertGreaterThan($most, \count($fields));
        self::assertIsString($body['html']);
        self::assertStringContainsString('The last field</h1>', $body['html']);
    }

    public function testTheFrameKeepsItsPolicyAndHoldsNothing(): void
    {
        $browser = $this->browser('ada');
        $browser->request('GET', '/admin/_preview/frame');

        $response = $browser->getResponse();

        self::assertSame(200, $response->getStatusCode());
        self::assertSame(FrameController::POLICY, $response->headers->get('Content-Security-Policy'));
        self::assertSame('SAMEORIGIN', $response->headers->get('X-Frame-Options'));
        self::assertTrue($response->headers->hasCacheControlDirective('no-store'));
    }

    #[DataProvider('languages')]
    public function testThePanelBesideTheForm(string $language, string $heading, string $phone): void
    {
        $browser = $this->browser('ada');
        $panel = $browser->request('GET', '/admin/articles/1', server: ['HTTP_ACCEPT_LANGUAGE' => $language])->filter('section.phil-live-preview');

        self::assertSame($heading, $panel->filter('h2')->text());
        self::assertSame('article-form', $panel->attr('data-phil--live-preview-bundle--live-preview-form-value'));
        self::assertSame([self::ARTICLE.'/1', '/admin/_preview/render/article/card/1'], $panel->filter('select[data-slot=select] option')->extract(['value']));
        self::assertSame($phone, $panel->filter('button[data-slot=button][data-phil--live-preview-bundle--live-preview-width-param="390"]')->text());
        self::assertCount(1, $panel->filter('button[hidden]'));
        self::assertCount(4, $panel->filter('[role=group] > button'));
        self::assertSame('/admin/_preview/frame', $panel->filter('iframe')->attr('src'));
        self::assertStringNotContainsString('phil_live_preview.', $panel->html());

        // The page of the form is no preview: its own fields carry no mark.
        self::assertStringNotContainsString('data-preview-', (string) $browser->getResponse()->getContent());
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function languages(): iterable
    {
        yield 'English' => ['en', 'Preview', 'Phone'];
        yield 'French' => ['fr', 'Aperçu', 'Téléphone'];
    }

    public function testAssetMapperServesTheControllerAndTheStylesheet(): void
    {
        $this->browser('ada');
        $mapper = $this->service(AssetMapperInterface::class);

        foreach (['@phil/live-preview-bundle/live_preview_controller.js', '@phil/live-preview-bundle/lib/document.js', 'phil-live-preview/live-preview.css'] as $path) {
            self::assertNotNull($mapper->getAsset($path), $path);
        }
    }

    /**
     * Read from the `package.json` of the bundle and the entry of `controllers.json` its documentation gives.
     */
    public function testStimulusNamesTheControllerAsThePanelDoes(): void
    {
        $filesystem = new Filesystem();
        $project = TestKernel::root().'/project';
        $filesystem->mkdir([$project.'/vendor/phil', $project.'/assets/controllers']);
        $filesystem->symlink(\dirname(__DIR__, 2), $project.'/vendor/phil/live-preview-bundle');
        self::assertSame(1, preg_match('/```json\n(.+?)```/s', (string) file_get_contents(\dirname(__DIR__, 2).'/doc/installation.md'), $matches));
        $filesystem->dumpFile($project.'/assets/controllers.json', '{"entrypoints": {}, '.substr(trim($matches[1]), 1));

        $this->kernel = new TestKernel('stimulus', true);
        $this->kernel->boot();

        $loader = $this->service(AssetMapperInterface::class)->getAsset('@symfony/stimulus-bundle/controllers.js');
        self::assertNotNull($loader);
        self::assertMatchesRegularExpression('/eagerControllers = \{"phil--live-preview-bundle--live-preview": \w+\};/', (string) $loader->content);
    }

    /**
     * Without Symfony Security no one may preview, unless the application says who: the container is sound all the same.
     */
    public function testWithoutTheOptionalPackages(): void
    {
        $this->kernel = new TestKernel('minimal', true);
        $browser = new KernelBrowser($this->kernel);
        $this->preview($browser, '/admin/_preview/render/note/page/1', [['text', 'Hi']]);
        self::assertSame(404, $browser->getResponse()->getStatusCode());

        $browser->request('GET', '/admin/_preview/frame');
        self::assertSame(200, $browser->getResponse()->getStatusCode());
        self::assertSame(Routes::FRAME, $browser->getRequest()->attributes->get('_route'));
    }

    /**
     * @param list<array{string, string}> $fields
     *
     * @return array<array-key, mixed>
     */
    private function preview(KernelBrowser $browser, string $path, array $fields): array
    {
        $browser->request('POST', $path, server: self::PANEL, content: json_encode(['fields' => $fields], \JSON_THROW_ON_ERROR));
        $body = json_decode((string) $browser->getResponse()->getContent(), true);
        self::assertIsArray($body, (string) $browser->getResponse()->getContent());
        self::assertTrue($browser->getResponse()->headers->hasCacheControlDirective('no-store'));

        return $body;
    }

    private function browser(?string $name, string $environment = 'test'): KernelBrowser
    {
        if ($this->kernel instanceof TestKernel) {
            $this->kernel->shutdown();
        }

        $this->kernel = new TestKernel($environment, true);
        $this->kernel->boot();
        $this->kernel->resetDatabase();

        $browser = new KernelBrowser($this->kernel);

        if (null !== $name) {
            $browser->loginUser(new InMemoryUser($name, 'secret', ['ROLE_USER']));
        }

        return $browser;
    }

    private function entityManager(): EntityManagerInterface
    {
        return $this->service(EntityManagerInterface::class);
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $id
     *
     * @return T
     */
    private function service(string $id): object
    {
        $container = $this->kernel?->getContainer()->get('test.service_container');
        self::assertInstanceOf(ContainerInterface::class, $container);
        $service = $container->get($id);
        self::assertInstanceOf($id, $service);

        return $service;
    }
}
