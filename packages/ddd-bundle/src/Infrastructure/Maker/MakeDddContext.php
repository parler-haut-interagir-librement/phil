<?php

declare(strict_types=1);

namespace Phil\DddBundle\Infrastructure\Maker;

use Override;
use Phil\DddBundle\Application\Maker\DddSkeleton;
use Symfony\Component\Console\Input\InputInterface;

/**
 * `make:ddd:context`: the three layers of a new bounded context, the `Model`, `ValueObject` and `Repository` folders of
 * its domain, the `translations`, `assets` and `templates` folders of its infrastructure, and its README.
 *
 * ```console
 * $ bin/console make:ddd:context Catalog
 * ```
 */
final class MakeDddContext extends AbstractDddMaker
{
    /**
     * @param bool $hasQueryBus whether `phil_ddd.query_bus` names a bus: only then does the context get a `Query` folder
     */
    public function __construct(private readonly bool $hasQueryBus = false)
    {
    }

    #[Override]
    public static function getCommandName(): string
    {
        return 'make:ddd:context';
    }

    public static function getCommandDescription(): string
    {
        return 'Create a bounded context: src/<Context>/{Domain,Application,Infrastructure} and a README';
    }

    #[Override]
    protected function nameExample(): null
    {
        return null;
    }

    #[Override]
    protected function what(): string
    {
        return 'context';
    }

    #[Override]
    protected function files(DddSkeleton $skeleton, string $context, string $name): array
    {
        return $skeleton->context($context, $this->hasQueryBus);
    }

    #[Override]
    protected function next(DddSkeleton $skeleton, InputInterface $input): array
    {
        $context = $this->argument($input, 'context');
        $domain = $skeleton->translationDomain($context);

        return [
            \sprintf('Next: describe the context in src/%s/README.md. Its entities go in src/%s/Domain/Model, mapped', $context, $context),
            'by Doctrine attributes, its values in Domain/ValueObject, and the interfaces of its repositories, named',
            '*RepositoryInterface, in Domain/Repository. Map Domain/Model in config/packages/doctrine.yaml, and add',
            \sprintf('"%s" to the contexts of the Deptrac rules, whose Domain admits Doctrine\\ORM\\Mapping and phil/ddd only.', $context),
            \sprintf('Its messages for people go in src/%s/Infrastructure/translations/, in the "%s" translation domain.', $context, $domain),
            \sprintf('Its templates go in Infrastructure/templates/, named @%s/..., and its assets in Infrastructure/assets/, named', $context),
            \sprintf('%s/..., with its Stimulus controllers in assets/controllers/%s/: clear the cache once for Stimulus to see', $context, $domain),
            'this new folder.',
        ];
    }
}
