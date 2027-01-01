<?php

declare(strict_types=1);

namespace Phil\DirectoryBundle\Infrastructure\Form;

use Override;
use Phil\DirectoryBundle\Domain\Enum\ClaimRole;
use Phil\DirectoryBundle\Domain\Enum\FormerAuthor;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\Form\SubmitButton;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * What an administrator answers to a claim: accepted, as an editor or as the owner, or refused with a reason, which a
 * refusal alone needs. When the listing has an author, the option `author`, accepting an owner also says what becomes of
 * them: nothing is chosen beforehand.
 *
 * @extends AbstractType<array<string, mixed>>
 */
final class ClaimDecisionType extends AbstractType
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
            ->add('role', EnumType::class, [
                'label' => 'phil_directory.claim_role',
                'class' => ClaimRole::class,
                'data' => ClaimRole::Editor,
                'expanded' => true,
                'choice_label' => static fn (ClaimRole $role): string => 'phil_directory.claim_role_'.$role->value,
            ]);

        if (null !== $options['author']) {
            // Not required by the browser, which would hold back a refusal or an editor.
            $builder->add('former_author', EnumType::class, [
                'label' => 'phil_directory.claim_former_author',
                'label_translation_parameters' => ['%author%' => $options['author']],
                'class' => FormerAuthor::class,
                'expanded' => true,
                'required' => false,
                'placeholder' => false,
                'choice_label' => static fn (FormerAuthor $former): string => 'phil_directory.claim_former_author_'.$former->value,
            ]);
        }

        $builder
            ->add('accept', SubmitType::class, ['label' => 'phil_directory.claim_accept'])
            ->add('reason', WordsType::class, ['label' => 'phil_directory.claim_reason', 'required' => false])
            ->add('refuse', SubmitType::class, ['label' => 'phil_directory.claim_refuse']);

        $builder->addEventListener(FormEvents::POST_SUBMIT, function (FormEvent $event): void {
            $form = $event->getForm();
            $reason = $form->get('reason');

            if (self::refuses($form->get('refuse'))) {
                if (null === $reason->getData()) {
                    $reason->addError($this->errors->error('phil_directory.words_empty'));
                }

                return;
            }

            if ($form->has('former_author') && ClaimRole::Owner === $form->get('role')->getData() && null === $form->get('former_author')->getData()) {
                $form->get('former_author')->addError($this->errors->error('phil_directory.claim_former_author_missing'));
            }
        });
    }

    public static function refuses(mixed $button): bool
    {
        return $button instanceof SubmitButton && $button->isClicked();
    }

    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['translation_domain' => 'phil_directory', 'author' => null]);
        $resolver->setAllowedTypes('author', ['string', 'null']);
    }
}
