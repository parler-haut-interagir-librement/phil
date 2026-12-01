<?php

declare(strict_types=1);

namespace Phil\DddBundle\Infrastructure\Maker;

use Override;
use Phil\DddBundle\Application\Maker\DddSkeleton;
use Symfony\Component\Console\Input\InputInterface;

/**
 * `make:ddd:identifier`: an identifier in the domain of a context.
 *
 * ```console
 * $ bin/console make:ddd:identifier Catalog Product
 * ```
 *
 * writes `App\Catalog\Domain\ProductId`, and shows how a column maps it: the bundle registers the Doctrine type of
 * each identifier class the container scans, and the lines of `config/services.yaml` that make it scan the identifiers
 * of a domain excluded from the services.
 */
final class MakeDddIdentifier extends AbstractDddMaker
{
    #[Override]
    public static function getCommandName(): string
    {
        return 'make:ddd:identifier';
    }

    public static function getCommandDescription(): string
    {
        return 'Create an identifier of a bounded context';
    }

    #[Override]
    protected function nameExample(): string
    {
        return 'Product';
    }

    #[Override]
    protected function what(): string
    {
        return 'identifier, with or without its Id suffix';
    }

    #[Override]
    protected function files(DddSkeleton $skeleton, string $context, string $name): array
    {
        return $skeleton->identifier($context, $name);
    }

    #[Override]
    protected function next(DddSkeleton $skeleton, InputInterface $input): array
    {
        $class = $skeleton->identifierClass($this->argument($input, 'context'), $this->argument($input, 'name'));

        return [
            \sprintf('Next: map a column with #[ORM\\Column] on a property typed %s; the bundle registers its Doctrine type.', $class),
            '',
            'If config/services.yaml excludes the domains from the services, add their identifiers as resources there:',
            '',
            '    app.identifiers:',
            \sprintf('        namespace: %s\\', $skeleton->rootNamespace),
            \sprintf("        resource: '../%s/*/Domain/**/*Id.php'", $skeleton->sourceDirectory),
        ];
    }
}
