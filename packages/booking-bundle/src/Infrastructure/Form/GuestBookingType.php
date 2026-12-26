<?php

declare(strict_types=1);

namespace Phil\BookingBundle\Infrastructure\Form;

use Override;
use Phil\BookingBundle\Domain\ValueObject\GuestDetails;
use Phil\FormsBundle\Domain\Model\Form;
use Phil\FormsBundle\Infrastructure\Form\EntryType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Email;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;

/**
 * What the page asks to book: a name, an address, a note, the type's own questions when it has some, and the package
 * that pays when the person signed in has one. Its CSRF token is stateless: the page starts no session, and works inside
 * another site's frame.
 *
 * @extends AbstractType<array<string, mixed>>
 */
final class GuestBookingType extends AbstractType
{
    public const string CSRF_TOKEN_ID = 'phil_booking_guest';

    #[Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name', TextType::class, [
                'label' => 'form.name',
                'constraints' => [new NotBlank(), new Length(max: GuestDetails::NAME_LENGTH)],
                'attr' => ['autocomplete' => 'name', 'maxlength' => GuestDetails::NAME_LENGTH],
            ])
            ->add('email', EmailType::class, [
                'label' => 'form.email',
                'help' => 'form.email_help',
                'constraints' => [new NotBlank(), new Email(mode: Email::VALIDATION_MODE_HTML5), new Length(max: GuestDetails::EMAIL_LENGTH)],
                'attr' => ['autocomplete' => 'email', 'maxlength' => GuestDetails::EMAIL_LENGTH],
            ])
            ->add('note', TextareaType::class, [
                'label' => 'form.note',
                'required' => false,
                'constraints' => [new Length(max: GuestDetails::NOTE_LENGTH)],
                'attr' => ['maxlength' => GuestDetails::NOTE_LENGTH, 'rows' => 4],
            ]);

        /** @var array<string, string> $packages */
        $packages = $options['packages'];

        if ([] !== $packages) {
            $builder->add('package', ChoiceType::class, [
                'label' => 'form.package',
                'required' => false,
                'placeholder' => 'form.package_none',
                'choices' => $packages,
                'choice_translation_domain' => false,
            ]);
        }

        if ($options['questions'] instanceof Form) {
            // The proof of work of phil/spam-protection-bundle needs a script, and the page works without one: the limit
            // by network and the CSRF token protect the questions as they do the rest of the form.
            $builder->add('answers', EntryType::class, ['label' => false, 'phil_form' => $options['questions'], 'full_choices' => $options['full_choices'], 'spam_protection' => false]);
        }
    }

    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'translation_domain' => 'phil_booking',
            'csrf_token_id' => self::CSRF_TOKEN_ID,
            'questions' => null,
            'full_choices' => [],
            'packages' => [],
        ]);
        $resolver->setAllowedTypes('full_choices', 'array');
        $resolver->setAllowedTypes('packages', 'string[]');
    }

    #[Override]
    public function getBlockPrefix(): string
    {
        return 'phil_booking_guest';
    }
}
