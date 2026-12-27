<?php

declare(strict_types=1);

namespace Phil\LivePreviewBundle\Tests\Unit\Infrastructure\Twig;

use Override;
use Phil\LivePreviewBundle\Application\Contract\PreviewTarget;
use Phil\LivePreviewBundle\Application\Exception\PreviewNotFound;
use Phil\LivePreviewBundle\Application\PreviewMarkers;
use Phil\LivePreviewBundle\Application\PreviewMode;
use Phil\LivePreviewBundle\Application\PreviewPage;
use Phil\LivePreviewBundle\Application\PreviewRequest;
use Phil\LivePreviewBundle\Application\PreviewTargets;
use Phil\LivePreviewBundle\Infrastructure\Twig\LivePreviewExtension;
use Phil\LivePreviewBundle\Infrastructure\Twig\PreviewPanel;
use Phil\LivePreviewBundle\PhilLivePreviewBundle;
use Phil\LivePreviewBundle\Tests\Unit\Fixture\NoteTarget;
use Phil\LivePreviewBundle\Tests\Unit\Fixture\Words;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use stdClass;
use Stringable;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;
use Symfony\Component\Translation\TranslatableMessage;
use Twig\Environment;
use Twig\Loader\ArrayLoader;
use Twig\RuntimeLoader\FactoryRuntimeLoader;

#[CoversClass(LivePreviewExtension::class)]
#[CoversClass(PreviewPanel::class)]
final class PreviewPanelTest extends TestCase
{
    #[DataProvider('identifiers')]
    public function testEveryModeHasItsAddress(int|string|Stringable|null $id, string $suffix): void
    {
        self::assertSame([
            ['label' => 'Page', 'url' => '/render/note/page'.$suffix],
            ['label' => 'Email', 'url' => '/render/note/email'.$suffix],
        ], $this->panel('note', $id)['modes']);
    }

    /**
     * @return iterable<string, array{int|string|Stringable|null, string}>
     */
    public static function identifiers(): iterable
    {
        yield 'a new content' => [null, ''];
        yield 'a number' => [7, '/7'];
        yield 'a text' => ['0', '/0'];
        yield 'an object' => [new class implements Stringable {
            #[Override]
            public function __toString(): string
            {
                return '01K-a';
            }
        }, '/01K-a'];
    }

    public function testWhatTheTemplateReceives(): void
    {
        $panel = $this->panel('note', null);

        self::assertSame(['article-form', '/frame', 250], [$panel['form'], $panel['frame'], $panel['debounce']]);
        self::assertSame([
            ['label' => 'Phone', 'width' => 390, 'height' => 844],
            ['label' => 'Tablet', 'width' => 820, 'height' => 1180],
            ['label' => 'Desktop', 'width' => 1280, 'height' => 800],
        ], $panel['devices']);
    }

    public function testASizeIsCalledByItsLabelElseByItsName(): void
    {
        $size = ['width' => 200, 'height' => 300];
        $devices = $this->panel('note', null, devices: [
            'phone' => ['label' => 'Pocket'] + $size,
            'watch' => ['label' => null] + $size,
            '720' => ['label' => null] + $size,
        ])['devices'];

        self::assertIsArray($devices);
        self::assertSame(['Pocket', 'watch', '720'], array_column($devices, 'label'));
    }

    /**
     * Every text the controller asks for is written, and none is said in the words of the headers behind it.
     */
    #[DataProvider('languages')]
    public function testEveryMessageOfTheController(string $locale): void
    {
        $words = Words::of($locale);
        $messages = $this->panel('note', null, $locale)['messages'];
        self::assertIsArray($messages);
        $expected = [];

        foreach ($words as $key => $text) {
            if (1 === preg_match('/^phil_live_preview\.(?:message|level)\.(\w+)$/D', $key, $matches)) {
                $expected[$matches[1]] = $text;
                self::assertDoesNotMatchRegularExpression('/X-Frame|frame-|Policy|https?:|<|\b[45]\d\d\b/i', $text);
            }
        }

        ksort($expected);
        ksort($messages);
        self::assertSame($expected, $messages);

        $asked = '';

        foreach (['live_preview_controller.js', 'lib/client.js', 'lib/diagnosis.js'] as $file) {
            $asked .= file_get_contents(PhilLivePreviewBundle::CONTROLLERS_DIR.'/'.$file);
        }

        foreach (array_keys($messages) as $key) {
            self::assertTrue(str_contains($asked, $key) || \in_array($key, ['error', 'warning', 'notice'], true), $key);
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function languages(): iterable
    {
        yield 'English' => ['en'];
        yield 'French' => ['fr'];
    }

    public function testTheCatalogsHaveTheSameKeys(): void
    {
        self::assertSame(array_keys(Words::of('en')), array_keys(Words::of('fr')));
    }

    public function testALabelIsTranslatedByTheApplication(): void
    {
        $target = new class implements PreviewTarget {
            #[Override]
            public function name(): string
            {
                return 'event';
            }

            #[Override]
            public function modes(): array
            {
                return [new PreviewMode('page', new TranslatableMessage('phil_live_preview.panel', domain: 'phil_live_preview'))];
            }

            #[Override]
            public function subject(?string $id): stdClass
            {
                return new stdClass();
            }

            #[Override]
            public function render(object $subject, PreviewRequest $request): PreviewPage
            {
                return new PreviewPage('');
            }
        };

        self::assertSame([['label' => 'Aperçu', 'url' => '/render/event/page']], $this->panel('event', null, 'fr', target: $target)['modes']);
    }

    public function testAnUnknownTargetIsRefused(): void
    {
        $this->expectException(PreviewNotFound::class);
        $this->panelOf(new NoteTarget(), 'en', [])->render(new Environment(new ArrayLoader([])), 'poem', null, 'form');
    }

    public function testTheTwigFunctions(): void
    {
        $markers = new PreviewMarkers();
        $twig = new Environment(new ArrayLoader([
            'page' => '<p{{ preview_field("a[b]") }}{{ preview_block("7") }}>{{ is_live_preview() ? "preview" : "published" }}</p>',
            'edit' => '{{ live_preview_panel("note", 7, "form") }}',
            PreviewPanel::TEMPLATE => '<i>{{ form }}</i>',
        ]), ['strict_variables' => true]);
        $twig->addExtension(new LivePreviewExtension($markers));
        $twig->addRuntimeLoader(new FactoryRuntimeLoader([PreviewPanel::class => fn (): PreviewPanel => $this->panelOf(new NoteTarget(), 'en', [])]));

        self::assertSame('<p>published</p>', $twig->render('page'));
        self::assertSame('<p data-preview-field="a[b]" data-preview-block="7">preview</p>', $markers->during(static fn (): string => $twig->load('page')->render()));
        self::assertSame('<i>form</i>', $twig->render('edit'));
    }

    /**
     * @param array<array-key, array{label: ?string, width: int, height: int}> $devices
     *
     * @return array<array-key, mixed>
     */
    private function panel(string $name, int|string|Stringable|null $id, string $locale = 'en', array $devices = PhilLivePreviewBundle::DEVICES, PreviewTarget $target = new NoteTarget()): array
    {
        $twig = new Environment(new ArrayLoader([PreviewPanel::TEMPLATE => '{{ _context|json_encode|raw }}']));
        $context = json_decode($this->panelOf($target, $locale, $devices)->render($twig, $name, $id, 'article-form'), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($context);

        return $context;
    }

    /**
     * @param array<array-key, array{label: ?string, width: int, height: int}> $devices
     */
    private function panelOf(PreviewTarget $target, string $locale, array $devices): PreviewPanel
    {
        $routes = new RouteCollection();
        $routes->add('phil_live_preview_frame', new Route('/frame'));
        $routes->add('phil_live_preview_render', new Route('/render/{target}/{mode}/{id}', ['id' => null]));

        return new PreviewPanel(new PreviewTargets([$target]), new UrlGenerator($routes, new RequestContext()), Words::translator($locale), $devices, 250);
    }
}
