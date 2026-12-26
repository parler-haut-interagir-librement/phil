<?php

declare(strict_types=1);

namespace Phil\BookingBundle\Tests\Unit\Http;

use Phil\BookingBundle\Infrastructure\Form\GuestBookingType;
use Phil\BookingBundle\Infrastructure\Http\GuestForms;
use Phil\FormsBundle\Domain\Exception\InvalidEntry;
use Phil\FormsBundle\Domain\Field\FieldType;
use Phil\FormsBundle\Domain\Model\Form;
use Phil\FormsBundle\Domain\ValueObject\Field;
use Phil\FormsBundle\Infrastructure\Form\EntryType;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Form\Extension\Validator\ValidatorExtension;
use Symfony\Component\Form\Forms;
use Symfony\Component\Translation\Loader\ArrayLoader;
use Symfony\Component\Translation\Translator;
use Symfony\Component\Validator\Validation;

#[CoversClass(GuestForms::class)]
final class GuestFormsTest extends TestCase
{
    public function testARefusalOfTheAnswersIsPutOnItsQuestion(): void
    {
        $factory = Forms::createFormFactoryBuilder()
            ->addExtension(new ValidatorExtension(Validation::createValidator()))
            ->addTypes([new GuestBookingType(), new EntryType(clock: new MockClock())])
            ->getFormFactory();
        $translator = new Translator('en');
        $translator->addLoader('array', new ArrayLoader());
        $translator->addResource('array', ['phil_forms.error.too_young' => 'From %age% years old.', 'phil_forms.error.full' => 'Taken meanwhile.'], 'en', 'phil_forms');

        $forms = new GuestForms($factory, $translator);
        self::assertNull($forms->holder());

        $questions = Form::create('intake', 'Intake', [Field::of('goal', 'Your goal', FieldType::Text), Field::of('born', 'Born on', FieldType::BirthDate, minAge: 14)]);
        $form = $factory->create(GuestBookingType::class, null, ['csrf_token_id' => null, 'questions' => $questions]);
        $forms->refuse($form, InvalidEntry::with(['born' => 'too_young', 'gone' => 'full']));

        self::assertSame("ERROR: Taken meanwhile.\n", (string) $form->getErrors());
        self::assertSame("ERROR: From 14 years old.\n", (string) $form->get('answers')->get('born')->getErrors());
        self::assertCount(0, $form->get('answers')->get('goal')->getErrors());

        $bare = $factory->create(EntryType::class, null, ['phil_form' => $questions, 'spam_protection' => false]);
        $forms->refuse($bare, InvalidEntry::with(['born' => 'too_young']));
        self::assertSame("ERROR: From 14 years old.\n", (string) $bare->get('born')->getErrors());
    }
}
