<?php

declare(strict_types=1);

namespace Phil\DirectoryBundle\Infrastructure\Form;

use Closure;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\CollectionType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormTypeInterface;

/**
 * A list of entries a form adds, orders and removes without JavaScript: empty entries follow those written, each has a
 * rank and a box that removes it, and an entry left empty is dropped.
 *
 * @internal
 */
final class WrittenEntries
{
    /** The fields that hold a value in an entry nobody filled in. */
    private const array CHOICES = ['position' => true, 'public' => true, 'role' => true, 'type' => true, 'currency' => true];

    /**
     * @param FormBuilderInterface<array<string, mixed>|null>       $builder
     * @param class-string<FormTypeInterface<array<string, mixed>>> $type
     * @param int                                                   $empty   how many empty entries follow
     */
    public static function add(FormBuilderInterface $builder, string $name, string $type, int $empty): void
    {
        $entries = $builder->create($name, CollectionType::class, [
            'label' => false,
            'entry_type' => $type,
            'entry_options' => ['label' => false],
            'allow_add' => true,
            'allow_delete' => true,
            'prototype' => false,
            'required' => false,
        ]);

        $entries->addEventListener(FormEvents::PRE_SET_DATA, static function (FormEvent $event) use ($empty): void {
            $written = self::items($event->getData());
            $event->setData(array_pad($written, \count($written) + $empty, null));
        });
        // Before the listener of the collection, which makes an entry of each item.
        $entries->addEventListener(FormEvents::PRE_SUBMIT, static function (FormEvent $event): void {
            $event->setData(array_filter(self::items($event->getData()), static fn (mixed $entry): bool => \is_array($entry) && !isset($entry['remove']) && self::isWritten($entry)));
        }, \PHP_INT_MAX);
        $builder->add($entries);
    }

    /**
     * The rank of an entry and the box that removes it.
     *
     * @param FormBuilderInterface<array<string, mixed>|null> $builder
     */
    public static function addControls(FormBuilderInterface $builder): void
    {
        $builder
            ->add('position', IntegerType::class, ['label' => 'phil_directory.position', 'required' => false, 'attr' => ['min' => 1]])
            ->add('remove', CheckboxType::class, ['label' => 'phil_directory.entry_remove', 'required' => false]);
    }

    /**
     * The entries of a submitted list by their rank, those without one last; the same rank keeps the order of the form.
     *
     * @template T
     *
     * @param Closure(array<array-key, mixed>): T $convert
     *
     * @return list<T>
     */
    public static function ordered(mixed $entries, Closure $convert): array
    {
        $entries = array_filter(self::items($entries), is_array(...));
        usort($entries, static fn (array $a, array $b): int => ($a['position'] ?? \PHP_INT_MAX) <=> ($b['position'] ?? \PHP_INT_MAX));

        return array_map($convert, $entries);
    }

    /**
     * Whether what was typed in a field and in those it holds was understood; otherwise an error says so already.
     *
     * @param FormInterface<mixed> $field
     */
    public static function isRead(FormInterface $field): bool
    {
        return $field->isSynchronized() && array_all($field->all(), self::isRead(...));
    }

    /**
     * @return array<array-key, mixed>
     */
    private static function items(mixed $entries): array
    {
        return \is_array($entries) ? $entries : [];
    }

    /**
     * @param array<array-key, mixed> $entry
     */
    private static function isWritten(array $entry): bool
    {
        return array_any(
            array_diff_key($entry, self::CHOICES),
            static fn (mixed $value): bool => \is_array($value) ? self::isWritten($value) : \is_string($value) && '' !== trim($value),
        );
    }
}
