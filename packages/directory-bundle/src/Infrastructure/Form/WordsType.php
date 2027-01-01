<?php

declare(strict_types=1);

namespace Phil\DirectoryBundle\Infrastructure\Form;

use Override;
use Phil\DirectoryBundle\Domain\ValueObject\Words;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * What a person writes to another about a listing, as `Words` accepts it, with its error on the field.
 *
 * @extends AbstractType<string>
 */
final class WordsType extends AbstractType
{
    private readonly FormErrors $errors;

    public function __construct(?TranslatorInterface $translator = null)
    {
        $this->errors = new FormErrors($translator);
    }

    #[Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->addEventListener(FormEvents::POST_SUBMIT, function (FormEvent $event) use ($options): void {
            $text = $event->getForm()->getData();
            $problem = Words::problem(\is_string($text) ? $text : '');

            if (null !== $problem && ('empty' !== $problem || true === $options['required'])) {
                $event->getForm()->addError($this->errors->error('phil_directory.words_'.$problem, ['%max%' => Words::MAX_LENGTH]));
            }
        });
    }

    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['translation_domain' => 'phil_directory', 'attr' => ['rows' => 5, 'maxlength' => Words::MAX_LENGTH]]);
    }

    #[Override]
    public function getParent(): string
    {
        return TextareaType::class;
    }
}
