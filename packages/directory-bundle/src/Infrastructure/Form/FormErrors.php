<?php

declare(strict_types=1);

namespace Phil\DirectoryBundle\Infrastructure\Form;

use Symfony\Component\Form\FormError;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The errors the forms add, by key of the domain `phil_directory`, translated when a translator is there.
 *
 * @internal
 */
final readonly class FormErrors
{
    public function __construct(
        private ?TranslatorInterface $translator = null,
    ) {
    }

    /**
     * @param string             $key        a key of the domain `phil_directory`
     * @param array<string, int> $parameters
     */
    public function error(string $key, array $parameters = []): FormError
    {
        return new FormError($this->translator?->trans($key, $parameters, 'phil_directory') ?? $key, $key, $parameters);
    }
}
