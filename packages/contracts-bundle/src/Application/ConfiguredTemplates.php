<?php

declare(strict_types=1);

namespace Phil\ContractsBundle\Application;

use Phil\ContractsBundle\Domain\Template\ContractTemplate;
use Phil\ContractsBundle\Domain\Template\DocumentFormat;
use Phil\ContractsBundle\Domain\Template\SigningOrder;
use Phil\ContractsBundle\Domain\Template\TemplateCatalog;

/**
 * The templates of the bundle's configuration, `phil_contracts.templates`, read into a catalogue: once when the
 * container is built, so that a wrong template fails there, then for the service.
 *
 * @phpstan-type TemplateConfig array{version: int, title: string, format: string, body: string, signers: list<string>, order: string, signing_days: int|null, term_months: int|null}
 */
final class ConfiguredTemplates
{
    /**
     * @param array<string, TemplateConfig> $templates
     */
    public static function catalog(array $templates, int $signingDays): TemplateCatalog
    {
        $catalog = [];

        foreach ($templates as $code => $template) {
            $catalog[] = new ContractTemplate(
                $code,
                $template['version'],
                $template['title'],
                DocumentFormat::from($template['format']),
                $template['body'],
                $template['signers'],
                SigningOrder::from($template['order']),
                $template['signing_days'] ?? $signingDays,
                $template['term_months'],
            );
        }

        return new TemplateCatalog($catalog);
    }
}
