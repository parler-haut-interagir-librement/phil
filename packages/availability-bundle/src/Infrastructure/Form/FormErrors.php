<?php

declare(strict_types=1);

namespace Phil\AvailabilityBundle\Infrastructure\Form;

use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;

/**
 * The errors of a form by the identifier of the control each leads to, for the summary above it.
 */
final class FormErrors
{
    /**
     * @param FormInterface<mixed> $form
     *
     * @return array<string, list<string>>
     */
    public static function of(FormInterface $form, FormView $view): array
    {
        $errors = [];

        foreach ($form->getErrors(true) as $error) {
            $errors[self::control($error->getOrigin(), $form, $view)][] = $error->getMessage();
        }

        return $errors;
    }

    /**
     * @param FormInterface<mixed>|null $origin
     * @param FormInterface<mixed>      $root
     */
    private static function control(?FormInterface $origin, FormInterface $root, FormView $view): string
    {
        $names = [];

        while ($origin instanceof FormInterface && $origin !== $root) {
            array_unshift($names, $origin->getName());
            $origin = $origin->getParent();
        }

        foreach ($names as $name) {
            if (!isset($view->children[$name])) {
                break;
            }

            $view = $view->children[$name];
        }

        // A group of checkboxes takes no focus: its first one does.
        if (true === ($view->vars['expanded'] ?? false) && [] !== $view->children) {
            $view = array_first($view->children);
        }

        $id = $view->vars['id'] ?? null;

        return \is_string($id) ? $id : '';
    }
}
