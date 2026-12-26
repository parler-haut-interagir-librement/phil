<?php

declare(strict_types=1);

namespace Phil\ThemeBuilder\Web;

use Phil\ThemeBuilder\ColorInput;
use Phil\ThemeBuilder\ContrastTarget;
use Phil\ThemeBuilder\Format\DtcgFormat;
use Phil\ThemeBuilder\Format\ShadcnFormat;
use Phil\ThemeBuilder\PaletteTheme;
use Phil\ThemeBuilder\Theme;
use Phil\ThemeBuilder\ThemeBuilder;
use Phil\UxCss\Color\Oklch;
use Phil\UxCss\Token\Scheme;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Twig\Environment;

/**
 * The page where a person chooses the colours of a theme and sees it before the site does. It writes nothing: every
 * address gives the theme of its own parameters, and the application keeps the file it is given.
 */
final readonly class ThemePreviewController
{
    public const string PAGE_ROUTE = 'phil_theme_builder';

    public const string RESULT_ROUTE = 'phil_theme_builder_result';

    public const string STYLESHEET_ROUTE = 'phil_theme_builder_stylesheet';

    public const string FILE_ROUTE = 'phil_theme_builder_file';

    private const string FALLBACK_COLOR = '#1a5fb4';

    /**
     * @param string|null $attribute the role, or the attribute of a voter, asked on every address; null when the
     *                               application guards them otherwise
     */
    public function __construct(
        private ThemeBuilder $builder,
        private Environment $twig,
        private ?AuthorizationCheckerInterface $authorization = null,
        private ?string $attribute = 'ROLE_ADMIN',
        private string $layout = '@PhilThemeBuilder/layout.html.twig',
    ) {
    }

    public function page(Request $request): Response
    {
        return $this->html('@PhilThemeBuilder/page.html.twig', $this->preview($request), ['layout' => $this->layout, 'targets' => ContrastTarget::cases()]);
    }

    /**
     * What changes in the page with the colours, for its script.
     */
    public function result(Request $request): Response
    {
        return $this->html('@PhilThemeBuilder/_result.html.twig', $this->preview($request));
    }

    public function stylesheet(Request $request): Response
    {
        return $this->uncached(new Response($this->preview($request)->css(), Response::HTTP_OK, ['Content-Type' => 'text/css; charset=UTF-8']));
    }

    /**
     * The theme to keep. One that breaks the contrast rule is no more given here than by `Theme::css()`.
     */
    public function file(Request $request, ThemeFile $file): Response
    {
        $preview = $this->preview($request);
        $theme = $preview->palette instanceof PaletteTheme ? $preview->palette->theme : null;

        if (!$theme instanceof Theme || !$theme->isAccessible()) {
            return $this->html('@PhilThemeBuilder/page.html.twig', $preview, ['layout' => $this->layout, 'targets' => ContrastTarget::cases()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $content = match ($file) {
            ThemeFile::Css => $theme->css(),
            ThemeFile::Dtcg => new DtcgFormat($this->builder)->write($theme),
            ThemeFile::Shadcn => new ShadcnFormat($this->builder)->write($theme),
        };

        return $this->uncached(new Response($content, Response::HTTP_OK, [
            'Content-Type' => $file->mediaType(),
            'Content-Disposition' => HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, $file->filename()),
        ]));
    }

    private function preview(Request $request): ThemePreview
    {
        if (null !== $this->attribute && true !== $this->authorization?->isGranted($this->attribute)) {
            throw new AccessDeniedException('This user builds no theme.');
        }

        $brand = $this->builder->sheet()->resolve('--phil-color-brand-fill-loud', Scheme::Light);

        return ThemePreview::of(
            ThemeChoice::fromRequest($request, $brand instanceof Oklch ? ColorInput::toHex($brand) : self::FALLBACK_COLOR),
            $this->builder,
        );
    }

    /**
     * @param array<string, mixed> $context
     */
    private function html(string $template, ThemePreview $preview, array $context = [], int $status = Response::HTTP_OK): Response
    {
        return $this->uncached(new Response($this->twig->render($template, [...$context, 'preview' => $preview]), $status));
    }

    private function uncached(Response $response): Response
    {
        $response->headers->set('Cache-Control', 'private, no-store');
        $response->headers->set('X-Content-Type-Options', 'nosniff');

        return $response;
    }
}
