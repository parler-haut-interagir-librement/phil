<?php

declare(strict_types=1);

namespace Phil\FieldLayoutBundle\Tests\Fixtures;

use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Validator\Constraints\NotBlank;

/**
 * The form types of the fields the layout `course` places.
 */
final class CourseFields
{
    /**
     * @return array<string, mixed>
     */
    public static function fields(): array
    {
        return [
            'title' => [TextType::class, ['constraints' => [new NotBlank()]]],
            'online' => [CheckboxType::class, ['required' => false]],
            'room' => [TextType::class, ['constraints' => [new NotBlank()]]],
            'price' => TextType::class,
            'topics' => [ChoiceType::class, ['choices' => ['Health' => 'health', 'Safety' => 'safety'], 'multiple' => true, 'expanded' => true]],
            'notes' => [TextareaType::class, ['required' => false]],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function stored(): array
    {
        return ['title' => 'First aid', 'online' => false, 'room' => 'B-12', 'price' => '80', 'topics' => ['health'], 'notes' => null, 'kept' => 'outside the layout'];
    }
}
