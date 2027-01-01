<?php

declare(strict_types=1);

namespace Phil\ContactFormBundle\Infrastructure\Form;

use Override;
use Phil\ContactFormBundle\Application\ConsentProof;
use Phil\ContactFormBundle\Application\ContactMessage;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * The "write to us" form, to a `ContactMessage`, protected by `phil/spam-protection-bundle`: its subject and message
 * are read by the content rules. When the application protects its forms from CSRF, the token is stateless: the page
 * starts no session. A consent the configuration asks for is a box of its own, never ticked in advance nor required; its
 * value tells the text the page showed, and a text changed since is asked for again.
 *
 * @extends AbstractType<ContactMessage>
 */
final class ContactFormType extends AbstractType
{
    /** The identifier of the form's CSRF token, which the bundle declares stateless. */
    public const string CSRF_TOKEN_ID = 'phil_contact_form';

    public function __construct(
        private readonly ?ConsentRequest $consent = null,
    ) {
    }

    #[Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name', TextType::class, ['label' => 'contact_form.name', 'attr' => ['autocomplete' => 'name', 'maxlength' => 100]])
            ->add('email', EmailType::class, ['label' => 'contact_form.email', 'attr' => ['autocomplete' => 'email', 'maxlength' => 254]])
            ->add('subject', TextType::class, ['label' => 'contact_form.subject', 'required' => false, 'attr' => ['maxlength' => 150]])
            ->add('message', TextareaType::class, ['label' => 'contact_form.message', 'attr' => ['rows' => 8, 'maxlength' => 5000]]);

        $consent = $this->consent;

        if ($consent instanceof ConsentRequest) {
            $box = $builder->create('consent', CheckboxType::class, [
                'label' => $consent->text(),
                'value' => $consent->fingerprint(),
                'translation_domain' => false,
                'required' => false,
                'getter' => static fn (ContactMessage $message): bool => $message->consent instanceof ConsentProof,
                'setter' => static function (ContactMessage $message, bool $ticked) use ($consent): void {
                    $message->consent = $ticked ? $consent->given() : null;
                },
            ]);
            // On the box, not on the form: submitting a field clears the errors given to it earlier.
            $box->addEventListener(FormEvents::PRE_SUBMIT, static function (FormEvent $event) use ($consent): void {
                $sent = $event->getData();

                if (null !== $sent && $consent->fingerprint() !== $sent) {
                    $event->setData(null);
                    $event->getForm()->addError(new FormError($consent->changed()));
                }
            });
            $builder->add($box);
        }
    }

    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => ContactMessage::class,
            'csrf_token_id' => self::CSRF_TOKEN_ID,
            'translation_domain' => 'phil_contact_form',
            'spam_protection' => ['scope' => 'contact_form', 'content_fields' => ['subject', 'message']],
        ]);
    }
}
