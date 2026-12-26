<?php

declare(strict_types=1);

namespace Phil\ThemeBuilder\Tests\Unit\Web;

use DOMDocument;
use DOMNameSpaceNode;
use DOMNode;
use DOMNodeList;
use DOMXPath;
use Phil\ThemeBuilder\ContrastTarget;
use Phil\ThemeBuilder\Format\DtcgFormat;
use Phil\ThemeBuilder\Format\ShadcnFormat;
use Phil\ThemeBuilder\Tests\Unit\PhilUx;
use Phil\ThemeBuilder\ThemeBuilder;
use Phil\ThemeBuilder\Web\ThemeFile;
use Phil\ThemeBuilder\Web\ThemePreviewController;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

#[CoversClass(ThemePreviewController::class)]
#[CoversClass(ThemeFile::class)]
final class ThemePreviewControllerTest extends TestCase
{
    /** Surfaces between the tones, on which no palette passes. */
    private const string HOPELESS = '--phil-color-surface: oklch(0.6 0 0);';

    /**
     * @return iterable<string, array{string}>
     */
    public static function locales(): iterable
    {
        yield 'English' => ['en'];
        yield 'French' => ['fr'];
    }

    #[DataProvider('locales')]
    public function testThePageHoldsItsForm(string $locale): void
    {
        $response = $this->controller(locale: $locale)->page(new Request(['brand' => '#f5c211', 'with_accent' => '1', 'accent' => '#000080', 'contrast' => 'AAA']));
        $page = $this->read($response);

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('no-store, private', $response->headers->get('Cache-Control'));
        self::assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
        self::assertSame($locale, $this->one($page, '//html/@lang'));
        self::assertSame('en' === $locale ? 'Theme colours' : 'Couleurs du thème', $this->one($page, '//title'));
        self::assertSame('#f5c211', $this->one($page, '//input[@name="brand"]/@value'));
        self::assertSame('#000080', $this->one($page, '//input[@name="accent"]/@value'));
        self::assertSame('AAA', $this->one($page, '//input[@name="contrast"][@checked]/@value'));
        self::assertSame('1', $this->one($page, 'count(//input[@name="with_accent"][@checked])'));
        self::assertSame('2', $this->one($page, 'count(//section[contains(@class, "phil-theme-preview")]/@data-theme)'));
        self::assertSame('3', $this->one($page, 'count(//a[@download])'));
        self::assertSame('1', $this->one($page, 'count(//link[@rel="stylesheet"][starts-with(@href, "/preview.css?brand=%23f5c211&contrast=AAA&with_accent=1&accent=%23000080")])'));
        // The colour lost in the light scheme, with the one that would be kept, and the other in the dark one.
        self::assertSame(PhilUx::builder()->suggest('#f5c211', target: ContrastTarget::AAA), $this->one($page, '//div[@data-status]/p/code'));

        // Every text is translated: a key left as it is has a dot between two words and no space.
        self::assertDoesNotMatchRegularExpression('/(?:^|\s)[a-z]+\.[a-z_]+(?:\s|$)/m', (string) preg_replace('/--[\w-]+/', '', $page->documentElement->textContent ?? ''));
    }

    public function testEveryIdIsThereOnceAndEveryLabelHasItsField(): void
    {
        $page = $this->read($this->controller()->page(new Request()));
        $xpath = new DOMXPath($page);
        $ids = [];

        foreach ($this->nodes($xpath, '//@id') as $id) {
            $ids[] = $id->nodeValue;
        }

        self::assertNotSame([], $ids);
        self::assertSame($ids, array_values(array_unique($ids)));

        foreach ($this->nodes($xpath, '//label/@for | //@aria-labelledby') as $reference) {
            self::assertContains($reference->nodeValue, $ids);
        }

        foreach ($this->nodes($xpath, '//@aria-describedby') as $reference) {
            foreach (explode(' ', (string) $reference->nodeValue) as $id) {
                self::assertContains($id, $ids);
            }
        }
    }

    public function testWithoutAChoiceThePageStartsFromTheColourOfTheSite(): void
    {
        self::assertSame('#1a5fb4', $this->one($this->read($this->controller(PhilUx::builder('--phil-color-brand-fill-loud: oklch(0.4923 0.1506 256.36);'))->page(new Request())), '//input[@name="brand"]/@value'));
        self::assertSame('#1a5fb4', $this->one($this->read($this->controller(PhilUx::builder('--phil-color-brand-fill-loud: linktext;'))->page(new Request())), '//input[@name="brand"]/@value'));
        self::assertSame('#ff0000', $this->one($this->read($this->controller(PhilUx::builder('--phil-color-brand-fill-loud: light-dark(oklch(0.6280 0.2577 29.23), oklch(0 0 0));'))->page(new Request())), '//input[@name="brand"]/@value'));
    }

    public function testAColourItCannotReadIsExplainedInThePage(): void
    {
        $response = $this->controller()->page(new Request(['brand' => '<b>red</b>']));
        $page = $this->read($response);

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('Error: theme colours', $this->one($page, '//title'));
        self::assertSame('0', $this->one($page, 'count(//b)'));
        self::assertSame('<b>red</b>', $this->one($page, '//input[@id="phil-color-brand"]/@value'));
        self::assertSame('true', $this->one($page, '//input[@id="phil-color-brand"]/@aria-invalid'));
        self::assertStringStartsWith('This is not a colour', $this->one($page, '//p[@id="phil-color-brand-problem"]'));
        self::assertSame('', $this->one($page, '//p[@id="phil-color-accent-problem"]'));
        self::assertSame('No theme: a colour has to be corrected.', $this->one($page, '//@data-status'));
        self::assertSame('0', $this->one($page, 'count(//a[@download] | //link)'));
    }

    public function testTheResultIsTheSameWithoutThePage(): void
    {
        $response = $this->controller()->result(new Request(['brand' => '#ffff00']));
        $page = $this->read($response);

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('no-store, private', $response->headers->get('Cache-Control'));
        self::assertStringStartsWith('<div class="phil-theme-result"', trim((string) preg_replace('/^\s+/', '', (string) $response->getContent())));
        self::assertSame('This theme reaches every contrast asked for.', $this->one($page, '//@data-status'));
        self::assertStringContainsString('in the light scheme, a tone of its palette stands for it', $this->one($page, '//div[@data-status]'));
    }

    public function testAThemeThatFailsSaysWhereAndGivesNoFile(): void
    {
        $controller = $this->controller(PhilUx::builder(self::HOPELESS));
        $page = $this->read($controller->result(new Request()));

        self::assertMatchesRegularExpression('/^\d+ pairs of colours of this theme lack contrast\.$/D', $this->one($page, '//@data-status'));
        self::assertMatchesRegularExpression('~--phil-color-text on --phil-color-surface, Dark scheme — \d\.\d\d:1, below 4\.5:1~u', (string) preg_replace('/\s+/u', ' ', $this->one($page, '//ul[1]')));
        self::assertSame('0', $this->one($page, 'count(//a[@download])'));

        $response = $controller->file(new Request(), ThemeFile::Css);
        self::assertSame(422, $response->getStatusCode());
        self::assertNull($response->headers->get('Content-Disposition'));
        self::assertSame('Theme colours', $this->one($this->read($response), '//title'));
    }

    public function testAViolationNamesItsStateOrThatItCannotBeChecked(): void
    {
        $page = $this->read($this->controller(PhilUx::builder('--phil-color-danger-on-loud: canvastext; --phil-color-info-fill-loud: oklch(0.6 0 0); --phil-color-info-on-loud: oklch(0 0 0);'), 'fr')->result(new Request()));
        $violations = (string) preg_replace('/\s+/u', ' ', $this->one($page, '//ul[1]'));

        self::assertStringContainsString('--phil-color-danger-on-loud sur --phil-color-danger-fill-loud, Thème clair — ne peut pas être vérifiée', $violations);
        self::assertMatchesRegularExpression('/--phil-color-info-on-loud sur --phil-color-info-fill-loud, Thème clair, au survol — \d,\d\d:1, sous 4,5:1/u', $violations);
    }

    public function testTheStylesheetOfThePreview(): void
    {
        $response = $this->controller()->stylesheet(new Request(['brand' => '#1a5fb4']));

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('text/css; charset=UTF-8', $response->headers->get('Content-Type'));
        self::assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
        self::assertStringStartsWith('.phil-theme-preview {', (string) $response->getContent());
        self::assertSame('', $this->controller()->stylesheet(new Request(['brand' => 'x']))->getContent());
    }

    public function testEachFileIsTheThemeOfItsAddress(): void
    {
        $builder = PhilUx::builder();
        $theme = $builder->palette('#1a5fb4', '#7a3e9d')->theme;
        $request = new Request(['brand' => '#1a5fb4', 'with_accent' => '1', 'accent' => '#7a3e9d']);

        foreach ([
            [ThemeFile::Css, 'theme.css', 'text/css; charset=UTF-8', $theme->css()],
            [ThemeFile::Dtcg, 'theme.tokens.json', 'application/json', new DtcgFormat($builder)->write($theme)],
            [ThemeFile::Shadcn, 'theme.shadcn.css', 'text/css; charset=UTF-8', new ShadcnFormat($builder)->write($theme)],
        ] as [$file, $name, $type, $content]) {
            $response = $this->controller()->file($request, $file);

            self::assertSame(200, $response->getStatusCode());
            self::assertSame($type, $response->headers->get('Content-Type'));
            self::assertSame('attachment; filename='.$name, $response->headers->get('Content-Disposition'));
            self::assertSame('no-store, private', $response->headers->get('Cache-Control'));
            self::assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
            self::assertSame($content, $response->getContent());
        }
    }

    public function testAFileOfAColourItCannotReadIsThePageAgain(): void
    {
        $response = $this->controller()->file(new Request(['brand' => 'x']), ThemeFile::Dtcg);

        self::assertSame(422, $response->getStatusCode());
        self::assertSame('Error: theme colours', $this->one($this->read($response), '//title'));
    }

    public function testEveryAddressAsksForTheAttribute(): void
    {
        $authorization = $this->createMock(AuthorizationCheckerInterface::class);
        $authorization->expects(self::exactly(4))->method('isGranted')->with('THEME')->willReturn(false);
        $this->assertRefused(new ThemePreviewController(PhilUx::builder(), Page::twig(), $authorization, 'THEME'));

        // Without security, nobody is anyone.
        $this->assertRefused(new ThemePreviewController(PhilUx::builder(), Page::twig()));

        $granted = $this->createMock(AuthorizationCheckerInterface::class);
        $granted->expects(self::once())->method('isGranted')->with('ROLE_ADMIN')->willReturn(true);
        self::assertSame(200, new ThemePreviewController(PhilUx::builder(), Page::twig(), $granted)->page(new Request())->getStatusCode());
    }

    private function assertRefused(ThemePreviewController $controller): void
    {
        foreach ([$controller->page(...), $controller->result(...), $controller->stylesheet(...), static fn (Request $request): Response => $controller->file($request, ThemeFile::Css)] as $address) {
            try {
                $address(new Request());
            } catch (AccessDeniedException) {
                continue;
            }

            self::fail('An address answered.');
        }
    }

    private function controller(?ThemeBuilder $builder = null, string $locale = 'en'): ThemePreviewController
    {
        return new ThemePreviewController($builder ?? PhilUx::builder(), Page::twig($locale), attribute: null);
    }

    private function read(Response $response): DOMDocument
    {
        $document = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="UTF-8">'.$response->getContent());
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        return $document;
    }

    /**
     * @return DOMNodeList<DOMNameSpaceNode|DOMNode>
     */
    private function nodes(DOMXPath $xpath, string $expression): DOMNodeList
    {
        $nodes = $xpath->query($expression);
        self::assertInstanceOf(DOMNodeList::class, $nodes);

        return $nodes;
    }

    private function one(DOMDocument $document, string $expression): string
    {
        $value = new DOMXPath($document)->evaluate('string('.$expression.')');
        self::assertIsString($value);

        return trim($value);
    }
}
