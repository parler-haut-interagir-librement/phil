<?php

declare(strict_types=1);

namespace Phil\ContractsBundle\Domain\Template;

use Phil\ContractsBundle\Domain\Exception\ContractRefused;

/**
 * The contract templates, by code: the current version of each.
 */
final readonly class TemplateCatalog
{
    /** @var array<string, ContractTemplate> */
    private array $templates;

    /**
     * @param list<ContractTemplate> $templates
     */
    public function __construct(array $templates)
    {
        $byCode = [];

        foreach ($templates as $template) {
            if (isset($byCode[$template->code])) {
                throw ContractRefused::invalidTemplate($template->code, 'another template has the same code');
            }

            $byCode[$template->code] = $template;
        }

        $this->templates = $byCode;
    }

    public function get(string $code): ContractTemplate
    {
        return $this->templates[$code] ?? throw ContractRefused::unknownTemplate($code);
    }

    /**
     * @return list<ContractTemplate>
     */
    public function all(): array
    {
        return array_values($this->templates);
    }
}
