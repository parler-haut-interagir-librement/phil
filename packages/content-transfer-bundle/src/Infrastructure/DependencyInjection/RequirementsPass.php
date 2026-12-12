<?php

declare(strict_types=1);

namespace Phil\ContentTransferBundle\Infrastructure\DependencyInjection;

use Override;
use Phil\ContentTransfer\Contract\SourceSiteInterface;
use Phil\ContentTransfer\Contract\TargetSiteInterface;
use Phil\ContentTransferBundle\Application\ContentTransfers;
use Phil\ContentTransferBundle\Infrastructure\Http\ExportController;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Exception\LogicException;

/**
 * Stops the container from building, with what to do, when the import is on and the application gave no target site,
 * or the export is on and it gave no source site: the library reads and writes no record itself.
 */
final readonly class RequirementsPass implements CompilerPassInterface
{
    #[Override]
    public function process(ContainerBuilder $container): void
    {
        if ($container->hasDefinition(ContentTransfers::class) && !$container->has(TargetSiteInterface::class)) {
            throw new LogicException(\sprintf('phil/content-transfer-bundle imports into the application\'s records: set "phil_content_transfer.import.target" to the service implementing %s, alias that interface to it, or set "phil_content_transfer.import.enabled" to false.', TargetSiteInterface::class));
        }

        if ($container->hasDefinition(ExportController::class) && !$container->has(SourceSiteInterface::class)) {
            throw new LogicException(\sprintf('phil/content-transfer-bundle exports the application\'s records: set "phil_content_transfer.export.source" to the service implementing %s, or alias that interface to it.', SourceSiteInterface::class));
        }
    }
}
