<?php

declare(strict_types=1);

namespace Phil\DirectoryBundle\Infrastructure\Form;

use Override;
use Phil\Contact\ContactCard;
use Phil\ContactBundle\Infrastructure\Form\ContactCardType;
use Phil\DirectoryBundle\Domain\Model\Listing;
use Phil\DirectoryBundle\Domain\ValueObject\ListingContact;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * A person or a role to reach about a listing: a contact card, whether everyone sees it, and the account of the person.
 *
 * @extends AbstractType<array<string, mixed>>
 */
final class ListingContactType extends AbstractType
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
            ->add('card', ContactCardType::class, ['label' => false, 'required' => false])
            ->add('public', CheckboxType::class, ['label' => 'phil_directory.contact_public', 'required' => false])
            ->add('account', TextType::class, ['label' => 'phil_directory.contact_account', 'help' => 'phil_directory.contact_account_help', 'required' => false]);
        WrittenEntries::addControls($builder);

        $builder->addEventListener(FormEvents::POST_SUBMIT, function (FormEvent $event): void {
            $card = $event->getForm()->get('card');
            $account = $event->getForm()->get('account');
            $user = $account->getData();

            if (!$card->getData() instanceof ContactCard && WrittenEntries::isRead($card)) {
                $event->getForm()->addError($this->errors->error('phil_directory.contact_empty'));
            }

            if (\is_string($user) && \strlen($user) > Listing::MAX_USER_BYTES) {
                $account->addError($this->errors->error('phil_directory.editor_too_long'));
            }
        });
    }

    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['translation_domain' => 'phil_directory', 'error_bubbling' => false]);
    }

    /**
     * @param array<array-key, mixed> $entry of a valid form
     *
     * @return array{card: array<string, mixed>, public: bool, account: string|null}
     */
    public static function toContent(array $entry): array
    {
        $card = $entry['card'] ?? null;
        $account = $entry['account'] ?? null;

        return ListingContact::of($card instanceof ContactCard ? $card : ContactCard::of(), true === ($entry['public'] ?? null), \is_string($account) ? $account : null)->toArray();
    }

    /**
     * @return array<string, mixed>
     */
    public static function fromContact(ListingContact $contact, int $position): array
    {
        return ['position' => $position, 'card' => $contact->card, 'public' => $contact->public, 'account' => $contact->account];
    }
}
