<?php

declare(strict_types=1);

namespace Phil\DirectoryBundle\Infrastructure\Form;

use Override;
use Phil\Address\Address;
use Phil\Address\AddressArray;
use Phil\AddressBundle\Infrastructure\Form\AddressType;
use Phil\Contact\ContactCard;
use Phil\Contact\ContactCardArray;
use Phil\ContactBundle\Infrastructure\Form\ContactCardType;
use Phil\ContentBundle\Domain\Capability\CapabilityText;
use Phil\CustomFieldsBundle\Infrastructure\Form\CustomFieldsType;
use Phil\DirectoryBundle\Application\Genre;
use Phil\DirectoryBundle\Domain\ValueObject\ListingContact;
use Phil\DirectoryBundle\Infrastructure\Money\PriceLine;
use Phil\Geo\Coordinates;
use Phil\GeoBundle\Infrastructure\Form\CoordinatesType;
use Phil\OpeningHours\OpeningHours;
use Phil\OpeningHours\OpeningHoursArray;
use Phil\OpeningHoursBundle\Infrastructure\Form\OpeningHoursType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\CallbackTransformer;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * A listing as its author writes it: its name, its slug, its summary, its description in Markdown, how to reach it, its
 * address, its place on a map, and the listings it is related to — a choice per relation of its genre, given by the
 * option `relations`. The options `fields`, `categories`, `opening_hours`, `contacts` and `prices` add what the genre does. `toContent()` gives the data of content-bundle; `fromContent()` the form's from a draft.
 *
 * @extends AbstractType<array<string, mixed>>
 */
final class ListingType extends AbstractType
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
            ->add('excerptTitle', TextType::class, ['label' => 'phil_directory.name', 'attr' => ['maxlength' => CapabilityText::LINE_LENGTH]])
            ->add('slug', TextType::class, ['label' => 'phil_directory.slug', 'required' => false, 'attr' => ['maxlength' => CapabilityText::LINE_LENGTH]])
            ->add('excerptDescription', TextareaType::class, ['label' => 'phil_directory.summary', 'required' => false])
            ->add('bodySource', TextareaType::class, ['label' => 'phil_directory.description', 'required' => false])
            ->add('contact', ContactCardType::class, ['label' => false, 'required' => false])
            ->add('address', AddressType::class, ['label' => false, 'required' => false])
            ->add('location', CoordinatesType::class, ['label' => 'phil_directory.location', 'required' => false]);

        $builder->addEventListener(FormEvents::POST_SUBMIT, function (FormEvent $event): void {
            foreach (['excerptTitle' => 'phil_directory.name_too_long', 'slug' => 'phil_directory.slug_too_long'] as $name => $error) {
                $field = $event->getForm()->get($name);
                $text = $field->getData();

                if (\is_string($text) && 1 === preg_match('/\A.{'.CapabilityText::LINE_LENGTH.'}./us', $text)) {
                    $field->addError($this->errors->error($error, ['%max%' => CapabilityText::LINE_LENGTH]));
                }
            }
        });

        if (null !== $options['fields']) {
            $builder->add('fields', CustomFieldsType::class, ['label' => false, 'schema' => $options['fields']]);
        }

        if ([] !== $options['categories']) {
            /** @var array<string, string> $categories */
            $categories = $options['categories'];
            $builder->add('categories', ChoiceType::class, [
                'label' => 'phil_directory.categories',
                'choices' => array_keys($categories),
                'choice_label' => static fn (string $id): string => $categories[$id] ?? $id,
                'choice_translation_domain' => false,
                'multiple' => true,
                'required' => false,
            ]);
        }

        if (true === $options['opening_hours']) {
            $builder->add('openingHours', OpeningHoursType::class, ['label' => 'phil_directory.opening_hours', 'required' => false]);
        }

        if (true === $options['contacts']) {
            WrittenEntries::add($builder, 'contacts', ListingContactType::class, 1);
        }

        if (true === $options['prices']) {
            WrittenEntries::add($builder, 'prices', PriceLineType::class, 3);
        }

        /** @var list<array{key: string, title: string, multiple: bool, choices: array<string, string>}> $relations */
        $relations = $options['relations'];

        if ([] === $relations) {
            return;
        }

        $related = $builder->create('related', FormType::class, ['label' => false, 'required' => false]);

        foreach ($relations as $relation) {
            $field = $builder->create($relation['key'], ChoiceType::class, [
                'label' => $relation['title'],
                // The choices, listings of the site, follow it.
                'translation_domain' => false,
                'choices' => array_keys($relation['choices']),
                'choice_label' => static fn (string $id): string => $relation['choices'][$id] ?? $id,
                'multiple' => $relation['multiple'],
                'required' => false,
            ]);

            if (!$relation['multiple']) {
                // One listing at most: the model is still a list, of one identifier or none.
                $field->addModelTransformer(new CallbackTransformer(
                    static fn (mixed $ids): ?string => \is_array($ids) && \is_string($ids[0] ?? null) ? $ids[0] : null,
                    static fn (mixed $id): array => \is_string($id) && '' !== $id ? [$id] : [],
                ));
            }

            $related->add($field);
        }

        $builder->add($related);
    }

    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefault('translation_domain', 'phil_directory');
        $resolver->setDefault('relations', []);
        $resolver->setAllowedTypes('relations', 'array');
        $resolver->setDefaults(['fields' => null, 'categories' => [], 'opening_hours' => false, 'contacts' => false, 'prices' => false]);
        $resolver->setAllowedTypes('fields', ['null', 'string']);
        $resolver->setAllowedTypes('categories', 'string[]');
        $resolver->setAllowedTypes('opening_hours', 'bool');
        $resolver->setAllowedTypes('contacts', 'bool');
        $resolver->setAllowedTypes('prices', 'bool');
        $resolver->setInfo('fields', "The schema of the genre's own fields.");
        $resolver->setInfo('categories', "The names of the genre's categories, by identifier.");
        $resolver->setInfo('opening_hours', 'Whether the listing has opening hours.');
        $resolver->setInfo('contacts', 'Whether the listing has contact cards, each public or reserved.');
        $resolver->setInfo('prices', 'Whether the listing has prices.');
    }

    /**
     * The data of content-bundle a submitted form gives; a field left empty clears its value.
     *
     * @param array<string, mixed> $form
     *
     * @return array<string, mixed>
     */
    public static function toContent(array $form): array
    {
        $contact = $form['contact'] ?? null;
        $address = $form['address'] ?? null;
        $location = $form['location'] ?? null;
        $body = $form['bodySource'] ?? null;

        $hours = $form['openingHours'] ?? null;

        // What the genre adds is written only when the form asks for it.
        $added = array_intersect_key($form, ['fields' => true, 'categories' => true]);

        if (\array_key_exists('openingHours', $form)) {
            $added['openingHours'] = $hours instanceof OpeningHours ? OpeningHoursArray::from($hours) : null;
        }

        if (\array_key_exists('contacts', $form)) {
            $added['contacts'] = WrittenEntries::ordered($form['contacts'], ListingContactType::toContent(...));
        }

        if (\array_key_exists('prices', $form)) {
            $added['prices'] = WrittenEntries::ordered($form['prices'], PriceLineType::toContent(...));
        }

        return $added + self::withRelated($form, [
            'excerptTitle' => $form['excerptTitle'] ?? null,
            'slug' => $form['slug'] ?? null,
            'excerptDescription' => $form['excerptDescription'] ?? null,
            'bodySource' => $body,
            'bodyFormat' => null === $body ? null : 'markdown',
            'contact' => $contact instanceof ContactCard && !$contact->isEmpty() ? ContactCardArray::from($contact) : null,
            'address' => $address instanceof Address ? AddressArray::from($address) : null,
            'location' => $location instanceof Coordinates ? $location->toString() : null,
        ]);
    }

    /**
     * The form's data from a draft normalized by content-bundle, with what the genre given adds.
     *
     * @param array<string, mixed> $draft
     *
     * @return array<string, mixed>
     */
    public static function fromContent(array $draft, ?Genre $genre = null): array
    {
        $added = [];

        if (null !== $genre?->fields) {
            $added['fields'] = $draft['fields'] ?? [];
        }

        if (null !== $genre?->categories) {
            $added['categories'] = $draft['categories'] ?? [];
        }

        if (true === $genre?->openingHours) {
            $added['openingHours'] = null === ($draft['openingHours'] ?? null) ? null : OpeningHoursArray::to($draft['openingHours']);
        }

        $contacts = $draft['contacts'] ?? null;
        $prices = $draft['prices'] ?? null;

        if (true === $genre?->contacts) {
            $contacts = ListingContact::list(\is_array($contacts) ? $contacts : []);
            $added['contacts'] = array_map(ListingContactType::fromContact(...), $contacts, self::ranks($contacts));
        }

        if (true === $genre?->prices) {
            $prices = array_map(PriceLine::from(...), \is_array($prices) ? array_values($prices) : []);
            $added['prices'] = array_map(PriceLineType::fromLine(...), $prices, self::ranks($prices));
        }

        $location = $draft['location'] ?? null;

        return $added + self::withRelated($draft, [
            'excerptTitle' => $draft['excerptTitle'] ?? null,
            'slug' => $draft['slug'] ?? null,
            'excerptDescription' => $draft['excerptDescription'] ?? null,
            'bodySource' => $draft['bodySource'] ?? null,
            'contact' => null === ($draft['contact'] ?? null) ? null : ContactCardArray::to($draft['contact']),
            'address' => null === ($draft['address'] ?? null) ? null : AddressArray::to($draft['address']),
            'location' => \is_string($location) ? Coordinates::fromString($location) : null,
        ]);
    }

    /**
     * @param list<object> $entries
     *
     * @return list<int>
     */
    private static function ranks(array $entries): array
    {
        return [] === $entries ? [] : range(1, \count($entries));
    }

    /**
     * The related listings carried from one side to the other, when there are some: a form without relations
     * leaves a listing's alone.
     *
     * @param array<string, mixed> $from
     * @param array<string, mixed> $to
     *
     * @return array<string, mixed>
     */
    private static function withRelated(array $from, array $to): array
    {
        return \is_array($from['related'] ?? null) ? $to + ['related' => $from['related']] : $to;
    }
}
