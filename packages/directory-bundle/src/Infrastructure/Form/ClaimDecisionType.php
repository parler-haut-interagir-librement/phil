<?php

declare(strict_types=1);

namespace Phil\DirectoryBundle\Infrastructure\Form;

use Override;
use Phil\DirectoryBundle\Domain\Enum\ClaimRole;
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
 * refusal alone needs.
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
            ])
            ->add('accept', SubmitType::class, ['label' => 'phil_directory.claim_accept'])
            ->add('reason', WordsType::class, ['label' => 'phil_directory.claim_reason', 'required' => false])
            ->add('refuse', SubmitType::class, ['label' => 'phil_directory.claim_refuse']);

        $builder->addEventListener(FormEvents::POST_SUBMIT, function (FormEvent $event): void {
            $reason = $event->getForm()->get('reason');
            $text = $reason->getData();

            if (self::refuses($event->getForm()->get('refuse')) && (!\is_string($text) || '' === trim($text))) {
                $reason->addError($this->errors->error('phil_directory.words_empty'));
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
        $resolver->setDefault('translation_domain', 'phil_directory');
    }
}
