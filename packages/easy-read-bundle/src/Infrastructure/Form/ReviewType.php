<?php

declare(strict_types=1);

namespace Phil\EasyReadBundle\Infrastructure\Form;

use Override;
use Phil\EasyRead\Exception\InvalidVersion;
use Phil\EasyRead\Text;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * A review of a version under review: approved or not, and a comment, which a rejection requires since it says what to
 * change. The data is an array with the keys `approved`, a boolean, and `comment`, ready for `EasyRead::review()`;
 * the application gives the role the reviewer holds.
 *
 * @extends AbstractType<array{approved: ?bool, comment: ?string}>
 */
final class ReviewType extends AbstractType
{
    private readonly FormErrors $errors;

    public function __construct(?TranslatorInterface $translator = null)
    {
        $this->errors = new FormErrors($translator);
    }

    #[Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('approved', ChoiceType::class, [
                'choices' => ['form.approve' => true, 'form.reject' => false],
                'expanded' => true,
                'label' => 'form.approved',
            ])
            ->add('comment', TextareaType::class, [
                'label' => 'form.comment',
                'required' => false,
                'attr' => ['maxlength' => Text::MAX_LINE],
            ]);

        $builder->addEventListener(FormEvents::POST_SUBMIT, function (FormEvent $event): void {
            $form = $event->getForm();
            /** @var array{approved?: ?bool, comment?: ?string} $data */
            $data = $form->getData() ?? [];
            $comment = $data['comment'] ?? null;

            if (null === $comment) {
                if (false === ($data['approved'] ?? null)) {
                    $form->get('comment')->addError($this->errors->error('form.error.comment_required'));
                }

                return;
            }

            try {
                Text::line($comment, 'A comment');
            } catch (InvalidVersion) {
                $form->get('comment')->addError($this->errors->error('form.error.comment'));
            }
        });
    }

    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['translation_domain' => FormErrors::DOMAIN]);
    }
}
