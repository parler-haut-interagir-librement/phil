<?php

declare(strict_types=1);

namespace Phil\TranslationUi\Tests\Unit\Fixture;

use Override;
use Twig\Environment;
use Twig\Loader\ArrayLoader;

/**
 * Keeps what a page is drawn with, in place of drawing it.
 */
final class Drawn extends Environment
{
    public string $template = '';

    /** @var array<mixed> */
    public array $context = [];

    public function __construct()
    {
        parent::__construct(new ArrayLoader());
    }

    /**
     * @param array<mixed> $context
     */
    #[Override]
    public function render($name, array $context = []): string
    {
        $this->template = \is_string($name) ? $name : '';
        $this->context = $context;

        return 'drawn';
    }
}
