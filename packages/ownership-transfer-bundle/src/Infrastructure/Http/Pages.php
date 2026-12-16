<?php

declare(strict_types=1);

namespace Phil\OwnershipTransferBundle\Infrastructure\Http;

use Symfony\Component\HttpFoundation\Response;
use Twig\Environment;

/**
 * The bundle's pages rendered inside the layout they extend: the bundle's own, a whole HTML page, unless
 * `phil_ownership_transfer.layout` names the application's, which defines the blocks `title` and `content`.
 */
final readonly class Pages
{
    public const string DEFAULT_LAYOUT = '@PhilOwnershipTransfer/layout.html.twig';

    public function __construct(
        private Environment $twig,
        private string $layout = self::DEFAULT_LAYOUT,
    ) {
    }

    /**
     * @param array<string, mixed> $context
     */
    public function render(string $template, array $context = [], int $status = Response::HTTP_OK): Response
    {
        return new Response($this->twig->render('@PhilOwnershipTransfer/'.$template.'.html.twig', ['ownership_transfer_layout' => $this->layout, ...$context]), $status);
    }
}
