<?php

declare(strict_types=1);

namespace Phil\ContentTemplates;

use Override;
use Phil\ContentTemplates\Contract\TemplateStoreInterface;

/**
 * The templates in memory, for tests, scripts, and templates the application writes in its code.
 */
final class InMemoryTemplateStore implements TemplateStoreInterface
{
    /** @var array<string, Template> */
    private array $templates = [];

    /** @var array<string, ?string> template identifier by purpose and scope key, null once cleared */
    private array $defaults = [];

    public function __construct(Template ...$templates)
    {
        foreach ($templates as $template) {
            $this->save($template);
        }
    }

    #[Override]
    public function save(Template $template): void
    {
        $this->templates[$template->id] = $template;
        $purpose = $template->purpose->value.'|';
        $this->defaults = array_filter(
            $this->defaults,
            static fn (?string $default, string $key): bool => $default !== $template->id
                || ($template->scope->isGlobal() ? str_starts_with($key, $purpose) : $key === $purpose.$template->scope->key()),
            \ARRAY_FILTER_USE_BOTH,
        );
    }

    #[Override]
    public function get(string $id): ?Template
    {
        return $this->templates[$id] ?? null;
    }

    #[Override]
    public function remove(string $id): void
    {
        unset($this->templates[$id]);
        $this->defaults = array_filter($this->defaults, static fn (?string $default): bool => $default !== $id);
    }

    #[Override]
    public function of(Purpose $purpose, array $scopes): array
    {
        $keys = array_map(static fn (Scope $scope): string => $scope->key(), $scopes);

        return array_values(array_filter(
            $this->templates,
            static fn (Template $template): bool => $template->purpose === $purpose && \in_array($template->scope->key(), $keys, true),
        ));
    }

    #[Override]
    public function setDefault(Scope $scope, Purpose $purpose, ?string $id): void
    {
        $this->defaults[$purpose->value.'|'.$scope->key()] = $id;
    }

    #[Override]
    public function defaultOf(Scope $scope, Purpose $purpose): ?string
    {
        return $this->defaults[$purpose->value.'|'.$scope->key()] ?? null;
    }
}
