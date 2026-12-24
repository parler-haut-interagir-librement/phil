<?php

declare(strict_types=1);

namespace Phil\DataTableBundle\Infrastructure\Twig;

use Phil\DataTableBundle\Application\View\CellView;
use Twig\Attribute\AsTwigFunction;
use Twig\Environment;

/**
 * `phil_data_table_cell()`, for the templates of the bundle: a cell of `Column::block()` drawn through the cell themes of the application.
 */
final readonly class DataTableExtension
{
    public function __construct(
        private CellBlocks $cells,
    ) {
    }

    #[AsTwigFunction(name: 'phil_data_table_cell', needsEnvironment: true, isSafe: ['html'])]
    public function cell(Environment $twig, CellView $cell): string
    {
        return $this->cells->render($twig, $cell);
    }
}
