<?php

declare(strict_types=1);

namespace Phil\MediaBundle\Tests\Functional\BackOffice;

use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use Phil\MediaBundle\Infrastructure\Form\MediaPickerType;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\HttpFoundation\Response;
use Twig\Environment;

/**
 * A page of the dashboard with a form that holds a medium, as an EasyAdmin CRUD with a `MediaField` renders it.
 */
#[AdminRoute(path: '/cover', name: 'cover')]
final readonly class CoverPage
{
    public function __construct(
        private FormFactoryInterface $forms,
        private Environment $twig,
    ) {
    }

    #[AdminRoute(path: '/', name: 'edit')]
    public function edit(): Response
    {
        $form = $this->forms->createBuilder(FormType::class, null, ['csrf_protection' => false])
            ->add('cover', MediaPickerType::class, ['collection' => 'covers'])
            ->getForm();

        return new Response($this->twig->createTemplate('{{ form_widget(form.cover) }}')->render(['form' => $form->createView()]));
    }
}
