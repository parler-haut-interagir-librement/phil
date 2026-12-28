<?php

declare(strict_types=1);

namespace Phil\ContentTemplates\Contract;

use Phil\ContentTemplates\Purpose;
use Phil\ContentTemplates\Scope;
use Phil\ContentTemplates\Template;

/**
 * Where the templates and the default template of each scope live.
 */
interface TemplateStoreInterface
{
    /**
     * Adds the template, or replaces the one of the same identifier. In the same transaction, forgets the defaults that
     * name it where it is no longer offered: for another purpose and, unless it is global, in another scope.
     */
    public function save(Template $template): void;

    public function get(string $id): ?Template;

    /**
     * Removes the template and every default that names it; nothing when it does not exist.
     */
    public function remove(string $id): void;

    /**
     * The templates of the purpose in any of the scopes, in any order.
     *
     * @param list<Scope> $scopes
     *
     * @return list<Template>
     */
    public function of(Purpose $purpose, array $scopes): array;

    /**
     * Sets, or with null clears, the default template of the purpose in the scope.
     */
    public function setDefault(Scope $scope, Purpose $purpose, ?string $id): void;

    public function defaultOf(Scope $scope, Purpose $purpose): ?string;
}
