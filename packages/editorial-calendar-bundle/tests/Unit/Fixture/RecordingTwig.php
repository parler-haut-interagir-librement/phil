<?php

declare(strict_types=1);

namespace Phil\EditorialCalendarBundle\Tests\Unit\Fixture;

use Override;
use Twig\Environment;
use Twig\Loader\ArrayLoader;
use Twig\TemplateWrapper;

/**
 * Keeps what the last page was given instead of drawing it.
 */
final class RecordingTwig extends Environment
{
    /** @var array<array-key, mixed> */
    public array $context = [];

    public function __construct()
    {
        parent::__construct(new ArrayLoader());
    }

    /**
     * @param array<array-key, mixed> $context
     */
    #[Override]
    public function render($name, array $context = []): string
    {
        $this->context = $context;

        return $name instanceof TemplateWrapper ? '' : $name;
    }
}
