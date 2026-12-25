<?php

declare(strict_types=1);

namespace Phil\ShoppableImages\Tests\Browser\App;

use Override;
use Phil\ShoppableImages\AddToCart;
use Phil\ShoppableImages\Editor\EditedImage;
use Phil\ShoppableImages\Editor\HotspotDraft;
use Phil\ShoppableImages\Editor\HotspotEditorRenderer;
use Phil\ShoppableImages\Editor\SubmittedHotspots;
use Phil\ShoppableImages\Hotspot;
use Phil\ShoppableImages\InMemoryProductCards;
use Phil\ShoppableImages\Position;
use Phil\ShoppableImages\ProductCard;
use Phil\ShoppableImages\ShoppableImage;
use Phil\ShoppableImages\ShoppableImageRenderer;
use RuntimeException;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;
use Twig\Environment;

/**
 * The application the browser suite drives, installed as doc/installation.md says: AssetMapper maps the `assets/` of
 * the application without a namespace and those of the library as `@phil/shoppable-images`, and StimulusBundle enables
 * both controllers, with their style sheets, from `assets/controllers.json`. The project directory holds
 * `vendor/phil/shoppable-images`, a link to the library, where StimulusBundle looks for its `package.json`.
 *
 * Every page is served under a Content-Security-Policy without `unsafe-inline`. `/` shows an image, `/?in=scroller`
 * the same in an element that scrolls, `/editor` the editor, `/editor?hotspots=50` with that many hotspots, and
 * `/cart` what a form sent.
 */
final class BrowserKernel extends Kernel
{
    use MicroKernelTrait;

    #[Override]
    public function getProjectDir(): string
    {
        $directory = $this->varDir().'/project';

        foreach (['vendor/phil/shoppable-images' => \dirname(__DIR__, 3), 'assets' => __DIR__.'/assets'] as $link => $target) {
            $link = $directory.'/'.$link;
            if (is_link($link)) {
                continue;
            }
            if (!is_dir(\dirname($link)) && !mkdir(\dirname($link), 0o777, true) && !is_dir(\dirname($link))) {
                throw new RuntimeException('Cannot make '.\dirname($link).'.');
            }
            symlink($target, $link);
        }

        return $directory;
    }

    #[Override]
    public function getCacheDir(): string
    {
        return $this->varDir().'/cache';
    }

    #[Override]
    public function getLogDir(): string
    {
        return $this->varDir().'/log';
    }

    public function image(Request $request): Response
    {
        $cart = new AddToCart('/cart', ['sku' => 'LAMP', 'quantity' => '1']);
        $html = new ShoppableImageRenderer(new InMemoryProductCards(
            new ProductCard('LAMP', 'Brass lamp', '/lamp', '$49.00', $cart),
            new ProductCard('SOFA', 'Velvet sofa', '/sofa', '$900.00'),
            new ProductCard('RUG', 'Wool rug', '/rug'),
        ))->render(new ShoppableImage('/salon.svg', 'A living room with a lamp, a sofa and a rug', 1200, 800, [
            new Hotspot(Position::percent(25, 50), 'LAMP'),
            new Hotspot(Position::percent(100, 0), 'SOFA'),
            new Hotspot(Position::percent(0, 100), 'RUG'),
        ]), 'salon');

        return $this->page($request, match ($request->query->get('in')) {
            'scroller' => '<div class="scroller" tabindex="0" role="region" aria-label="Living room">'.$html.'<div class="after"></div></div>',
            default => $html.'<div class="after"></div>',
        });
    }

    public function editor(Request $request): Response
    {
        $image = new EditedImage('/salon.svg', 'A living room', 1200, 800, array_fill(0, $request->query->getInt('hotspots', 2), new HotspotDraft('LAMP', '25', '50')));

        if ($request->isMethod('POST')) {
            $submitted = SubmittedHotspots::read($request->request->all()['hotspots'] ?? null);
            if ($submitted->isValid()) {
                return new JsonResponse(array_map(static fn (Hotspot $hotspot): array => [$hotspot->sku, $hotspot->position->left(), $hotspot->position->top()], $submitted->hotspots()));
            }
            $image = $image->with($submitted);
        }

        return $this->page($request, '<form method="post" action="/editor">'.new HotspotEditorRenderer()->render($image, 'spots', 'hotspots', ['LAMP' => 'Brass lamp']).'<button id="save">Save</button></form>');
    }

    public function cart(Request $request): JsonResponse
    {
        return new JsonResponse($request->request->all());
    }

    public function picture(): Response
    {
        return new Response('<svg xmlns="http://www.w3.org/2000/svg" width="1200" height="800"><rect width="1200" height="800" fill="#c9b79c"/></svg>', headers: ['Content-Type' => 'image/svg+xml']);
    }

    /**
     * Its bundles, read from the directory of the class rather than from the project directory.
     */
    private function getBundlesPath(): string
    {
        return __DIR__.'/config/bundles.php';
    }

    private function page(Request $request, string $content): Response
    {
        $twig = $this->getContainer()->get('browser.twig');
        \assert($twig instanceof Environment);

        return new Response(
            $twig->render('page.html.twig', ['content' => $content, 'dir' => 'rtl' === $request->query->get('dir') ? 'rtl' : 'ltr']),
            headers: ['Content-Security-Policy' => "default-src 'self'; script-src 'nonce-browser' 'strict-dynamic'; style-src 'self'"],
        );
    }

    private function configureContainer(ContainerConfigurator $container): void
    {
        $container->extension('framework', [
            'secret' => 'browser',
            'http_method_override' => false,
            'router' => ['utf8' => true],
            'asset_mapper' => [
                'paths' => [
                    'assets/' => '',
                    'vendor/phil/shoppable-images/assets' => '@phil/shoppable-images',
                    \dirname(__DIR__).'/node_modules/@hotwired/stimulus/dist' => 'stimulus',
                ],
                'importmap_path' => __DIR__.'/importmap.php',
                'importmap_polyfill' => false,
                'server' => true,
            ],
        ]);
        $container->extension('twig', ['default_path' => __DIR__.'/templates']);
        $container->services()->alias('browser.twig', 'twig')->public();
        $container->extension('stimulus', ['controller_paths' => [__DIR__.'/assets'], 'controllers_json' => __DIR__.'/assets/controllers.json']);
    }

    private function configureRoutes(RoutingConfigurator $routes): void
    {
        $routes->add('image', '/')->controller('kernel::image');
        $routes->add('editor', '/editor')->controller('kernel::editor');
        $routes->add('cart', '/cart')->controller('kernel::cart')->methods(['POST']);
        $routes->add('picture', '/salon.svg')->controller('kernel::picture');
    }

    private function varDir(): string
    {
        return sys_get_temp_dir().'/phil-shoppable-images-browser/'.hash('xxh128', __DIR__);
    }
}
