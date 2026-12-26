<?php

declare(strict_types=1);

namespace Phil\BookingBundle\Tests\Unit\Infrastructure;

use Phil\BookingBundle\Domain\ValueObject\GuestDetails;
use Phil\BookingBundle\Infrastructure\Form\GuestBookingType;
use Phil\FormsBundle\Domain\Field\FieldType;
use Phil\FormsBundle\Domain\Model\Form;
use Phil\FormsBundle\Domain\ValueObject\Field;
use Phil\FormsBundle\Infrastructure\Form\EntryType;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Form\Extension\Validator\ValidatorExtension;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\Forms;
use Symfony\Component\OptionsResolver\Exception\InvalidOptionsException;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Validation;

#[CoversClass(GuestBookingType::class)]
final class GuestBookingTypeTest extends TestCase
{
    public function testTheOptions(): void
    {
        $resolver = new OptionsResolver();
        new GuestBookingType()->configureOptions($resolver);

        self::assertSame(['translation_domain' => 'phil_booking', 'csrf_token_id' => 'phil_booking_guest', 'questions' => null, 'full_choices' => [], 'packages' => []], $resolver->resolve());
        self::assertSame('phil_booking_guest', new GuestBookingType()->getBlockPrefix());
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function refused(): iterable
    {
        yield 'choices' => [['full_choices' => 'a']];
        yield 'packages' => [['packages' => ['Package 1' => 1]]];
    }

    /**
     * @param array<string, mixed> $options
     */
    #[DataProvider('refused')]
    public function testTheOptionsRefused(array $options): void
    {
        $resolver = new OptionsResolver();
        new GuestBookingType()->configureOptions($resolver);
        $this->expectException(InvalidOptionsException::class);

        $resolver->resolve($options);
    }

    public function testTheQuestionsAskNoProofOfTheBrowser(): void
    {
        $questions = Form::create('intake', 'Intake', [Field::of('goal', 'Your goal', FieldType::Text)]);
        $form = $this->form(['questions' => $questions, 'full_choices' => ['goal' => ['x']]]);
        $answers = $form->get('answers')->getConfig();

        self::assertSame([$questions, ['goal' => ['x']], false, false], [$answers->getOption('phil_form'), $answers->getOption('full_choices'), $answers->getOption('label'), $answers->getOption('spam_protection')]);
    }

    public function testTheFieldsAndWhatTheyRefuse(): void
    {
        $form = $this->form(['packages' => ['Package 1' => 'p-1']]);
        self::assertSame(
            ['name' => 'form.name', 'email' => 'form.email', 'note' => 'form.note', 'package' => 'form.package'],
            array_map(static fn (FormInterface $field): mixed => $field->getConfig()->getOption('label'), $form->all()),
        );
        self::assertSame([false, false], [$form->get('package')->isRequired(), $form->get('package')->getConfig()->getOption('choice_translation_domain')]);

        $form->submit(['name' => 'Ada', 'email' => '', 'note' => str_repeat("a\r\n", intdiv(GuestDetails::NOTE_LENGTH, 2))]);
        self::assertSame([1, 0, 0], [$form->get('email')->getErrors()->count(), $form->get('name')->getErrors()->count(), $form->get('note')->getErrors()->count()]);
    }

    /**
     * @param array<string, mixed> $options
     *
     * @return FormInterface<array<string, mixed>|null>
     */
    private function form(array $options): FormInterface
    {
        return Forms::createFormFactoryBuilder()
            ->addExtension(new ValidatorExtension(Validation::createValidator()))
            ->addTypes([new GuestBookingType(), new EntryType(clock: new MockClock())])
            ->getFormFactory()
            ->create(GuestBookingType::class, null, ['csrf_token_id' => null] + $options);
    }
}
