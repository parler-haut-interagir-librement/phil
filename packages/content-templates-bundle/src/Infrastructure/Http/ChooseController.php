<?php

declare(strict_types=1);

namespace Phil\ContentTemplatesBundle\Infrastructure\Http;

use DateTimeZone;
use Phil\ContentTemplates\Context;
use Phil\ContentTemplates\Exception\InvalidTemplate;
use Phil\ContentTemplates\Purpose;
use Phil\ContentTemplates\RenderedContent;
use Phil\ContentTemplates\Scope;
use Phil\ContentTemplates\Template;
use Phil\ContentTemplates\TemplateLibrary;
use Phil\ContentTemplates\TemplateRenderer;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

/**
 * The page where a person picks a template: the templates offered for a purpose in a container, or everywhere, side by
 * side with the preview of the one selected — the default at first —, its fields with their prompts and its guiding
 * questions. It changes nothing: using the template is the application's own page, which the `use_route` names.
 *
 * Who may pick in a container is the application's voter, asked for the attribute `PHIL_CONTENT_TEMPLATES_CHOOSE` on
 * the Scope.
 */
final readonly class ChooseController
{
    public const string CHOOSE = 'phil_content_templates_choose';

    public const string CHOOSE_IN = 'phil_content_templates_choose_in';

    public const string ATTRIBUTE = 'PHIL_CONTENT_TEMPLATES_CHOOSE';

    public function __construct(
        private TemplateLibrary $library,
        private TemplateRenderer $renderer,
        private AuthorizationCheckerInterface $authorization,
        private Pages $pages,
        private UrlGeneratorInterface $urls,
        private ?string $useRoute = null,
        private string $timezone = 'UTC',
    ) {
    }

    public function choose(Request $request, string $purpose, ?string $type = null, ?string $id = null): Response
    {
        $for = Purpose::tryFrom($purpose) ?? throw new NotFoundHttpException('No such purpose of templates.');
        $scope = $this->scope($type, $id);

        if (!$this->authorization->isGranted(self::ATTRIBUTE, $scope)) {
            throw new AccessDeniedException('Picking a template there is not allowed.');
        }

        $offered = $this->library->offered($for, $scope);
        $default = $this->library->defaultFor($for, $scope);
        $wanted = $request->query->getString('template');
        $selected = array_find($offered, static fn (Template $template): bool => $template->id === $wanted) ?? $default ?? $offered[0] ?? null;

        $preview = $selected instanceof Template ? $this->preview($selected, $request->getLocale()) : null;

        return $this->pages->render('choose.html.twig', [
            'purpose' => $for,
            'scope' => $scope,
            'templates' => $offered,
            'default' => $default?->id,
            'selected' => $selected,
            'preview' => $preview?->text,
            'preview_lang' => !$preview instanceof RenderedContent || '' === $preview->locale ? null : str_replace('_', '-', $preview->locale),
            'choose_route' => $scope->isGlobal() ? self::CHOOSE : self::CHOOSE_IN,
            'choose_parameters' => ['purpose' => $for->value, ...($scope->isGlobal() ? [] : ['type' => $scope->type, 'id' => $scope->id])],
            'use_url' => $selected instanceof Template && null !== $this->useRoute
                ? $this->urls->generate($this->useRoute, ['template' => $selected->id, 'purpose' => $for->value, 'type' => $scope->type, 'id' => $scope->id])
                : null,
        ]);
    }

    private function scope(?string $type, ?string $id): Scope
    {
        if (null === $type || null === $id) {
            return Scope::global();
        }

        try {
            return Scope::container($type, $id);
        } catch (InvalidTemplate) {
            throw new NotFoundHttpException('No such container.');
        }
    }

    /**
     * Labels hold 200 characters and a body 1 000 tags, each row field one row: a preview stays far below the bounds of
     * a filled text.
     */
    private function preview(Template $template, string $locale): RenderedContent
    {
        return $this->renderer->preview($template, Context::of([], new DateTimeZone($this->timezone)), $locale);
    }
}
