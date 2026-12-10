<?php

declare(strict_types=1);

namespace Phil\EasyReadBundle\Infrastructure\Form;

use Symfony\Component\Form\FormError;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The errors the forms add, by key of the domain `phil_easy_read`, translated when a translator is there.
 */
final readonly class FormErrors
{
    public const string DOMAIN = 'phil_easy_read';

    public function __construct(
        private ?TranslatorInterface $translator = null,
    ) {
    }

    public function error(string $key): FormError
    {
        return new FormError($this->translator?->trans($key, [], self::DOMAIN) ?? $key, $key);
    }
}
