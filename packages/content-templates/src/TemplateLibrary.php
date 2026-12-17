<?php

declare(strict_types=1);

namespace Phil\ContentTemplates;

use Phil\ContentTemplates\Contract\TemplateStoreInterface;
use Phil\ContentTemplates\Exception\InvalidFill;
use Phil\ContentTemplates\Exception\MissingFields;
use Phil\ContentTemplates\Exception\UnknownTemplate;

/**
 * The templates offered where content is written: those of the container, then the global ones, for one purpose — new
 * pages of a book, the canned replies of a help-desk queue, the answers of a moderation team. A template of another
 * container or of another purpose is never offered, nor used, there.
 */
final readonly class TemplateLibrary
{
    public function __construct(
        private TemplateStoreInterface $store,
        private TemplateRenderer $renderer,
    ) {
    }

    /**
     * The templates offered in the container, or everywhere when it is null: the container's own first, then the
     * global ones, each group by label, case ignored, then by identifier.
     *
     * @return list<Template>
     */
    public function offered(Purpose $purpose, ?Scope $container = null): array
    {
        $scopes = $this->scopes($container);
        $templates = $this->store->of($purpose, $scopes);

        $key = static fn (Template $template): array => [$template->scope->isGlobal(), mb_strtolower($template->label, 'UTF-8'), $template->id];
        usort($templates, static fn (Template $a, Template $b): int => $key($a) <=> $key($b));

        return $templates;
    }

    /**
     * The template offered in the container under that identifier.
     *
     * @throws UnknownTemplate when none is
     */
    public function get(string $id, Purpose $purpose, ?Scope $container = null): Template
    {
        $template = $this->store->get($id);

        if (!$template instanceof Template || !$this->isOffered($template, $purpose, $container)) {
            throw UnknownTemplate::of($id);
        }

        return $template;
    }

    /**
     * The default template of the container — a book's template for its new pages —, else the global default, else
     * null. A default no longer offered there is passed over.
     */
    public function defaultFor(Purpose $purpose, ?Scope $container = null): ?Template
    {
        foreach ($this->scopes($container) as $scope) {
            $id = $this->store->defaultOf($scope, $purpose);
            $template = null === $id ? null : $this->store->get($id);

            if ($template instanceof Template && $this->isOffered($template, $purpose, $scope)) {
                return $template;
            }
        }

        return null;
    }

    /**
     * Makes a template offered in the scope its default for the purpose; null clears it.
     *
     * @throws UnknownTemplate when the template is not offered in the scope for the purpose
     */
    public function setDefault(Purpose $purpose, Scope $scope, ?string $id): void
    {
        if (null !== $id) {
            $this->get($id, $purpose, $scope);
        }

        $this->store->setDefault($scope, $purpose, $id);
    }

    /**
     * Fills the template offered in the container, and gives a copy of its text, which keeps no link to it.
     *
     * @param array<string, mixed> $values by field name, as `TemplateRenderer::render()` takes them
     *
     * @throws UnknownTemplate when the template is not offered in the container for the purpose
     * @throws InvalidFill     when the values cannot fill it
     * @throws MissingFields   when required fields are blank
     */
    public function use(string $id, Purpose $purpose, ?Scope $container, array $values = [], ?Context $context = null, ?string $locale = null): RenderedContent
    {
        return $this->renderer->render($this->get($id, $purpose, $container), $values, $context, $locale);
    }

    /**
     * @return list<Scope>
     */
    private function scopes(?Scope $container): array
    {
        return !$container instanceof Scope || $container->isGlobal() ? [Scope::global()] : [$container, Scope::global()];
    }

    private function isOffered(Template $template, Purpose $purpose, ?Scope $container): bool
    {
        return $template->purpose === $purpose
            && ($template->scope->isGlobal() || ($container instanceof Scope && $template->scope->equals($container)));
    }
}
