<?php

declare(strict_types=1);

namespace Phil\EasyReadBundle\Infrastructure\Form;

use Override;
use Phil\EasyRead\Exception\InvalidVersion;
use Phil\EasyRead\Text;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The new text of a draft or of a version under review, for `EasyRead::revise()`: the data is an array with the key
 * `text`, given the current text to start from; the bounds of the library are checked on submission.
 *
 * @extends AbstractType<array{text: ?string}>
 */
final class ReviseType extends AbstractType
{
    private readonly FormErrors $errors;

    public function __construct(?TranslatorInterface $translator = null)
    {
        $this->errors = new FormErrors($translator);
    }

    #[Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('text', TextareaType::class, [
            'label' => 'form.text',
            'attr' => ['maxlength' => Text::MAX_BODY, 'rows' => 12],
        ]);

        $builder->addEventListener(FormEvents::POST_SUBMIT, function (FormEvent $event): void {
            $form = $event->getForm();
            /** @var array{text?: ?string} $data */
            $data = $form->getData() ?? [];

            try {
                Text::body($data['text'] ?? '');
            } catch (InvalidVersion) {
                $form->get('text')->addError($this->errors->error('form.error.text'));
            }
        });
    }

    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['translation_domain' => FormErrors::DOMAIN]);
    }
}
