<?php

declare(strict_types=1);

namespace Phil\CustomFieldsBundle\Tests\Unit\Infrastructure;

use LogicException;
use Phil\CustomFields\Audience;
use Phil\CustomFields\Condition;
use Phil\CustomFields\Field;
use Phil\CustomFields\FieldSet;
use Phil\CustomFields\FieldType;
use Phil\CustomFields\Record;
use Phil\CustomFields\Validator;
use Phil\CustomFields\Violation;
use Phil\CustomFields\ViolationCode;
use Phil\CustomFields\Visibility;
use Phil\CustomFieldsBundle\Application\Contract\SchemaSourceInterface;
use Phil\CustomFieldsBundle\Application\Exposures;
use Phil\CustomFieldsBundle\Application\FieldValues;
use Phil\CustomFieldsBundle\Application\Schema;
use Phil\CustomFieldsBundle\Application\Schemas;
use Phil\CustomFieldsBundle\Infrastructure\Form\CustomFieldsType;
use Phil\CustomFieldsBundle\Tests\Fixtures\Courses;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\Forms;
use Symfony\Component\OptionsResolver\Exception\InvalidOptionsException;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Contracts\Translation\TranslatorInterface;

#[CoversClass(CustomFieldsType::class)]
final class CustomFieldsTypeTest extends TestCase
{
    private const array STORED = ['hours' => '7.5', 'code' => 'A1', 'rate' => '80.00', 'grade_note' => 'Strict'];

    public function testTheFieldsThePublicMayEdit(): void
    {
        $form = $this->form(Courses::fieldSet(), self::STORED);

        self::assertSame(['hours', 'level', 'summary', 'code', 'seats', 'online', 'starts', 'topics'], array_keys($form->all()));
        self::assertSame([TextType::class, ChoiceType::class, TextareaType::class, TextType::class, TextType::class, CheckboxType::class, DateType::class, ChoiceType::class], array_map(static fn (FormInterface $child): string => $child->getConfig()->getType()->getInnerType()::class, array_values($form->all())));
    }

    public function testTheOptionsOfEachChild(): void
    {
        $form = $this->form(Courses::fieldSet(), self::STORED);
        $option = static fn (string $key, string $name): mixed => $form->get($key)->getConfig()->getOption($name);

        self::assertSame(['Training hours', false, '[hours]', false], [$option('hours', 'label'), $option('hours', 'translation_domain'), (string) $form->get('hours')->getPropertyPath(), $option('hours', 'error_bubbling')]);
        self::assertSame(['inputmode' => 'decimal', 'min' => '0', 'max' => '100'], $option('hours', 'attr'));
        self::assertSame(['inputmode' => 'numeric', 'min' => '1'], $option('seats', 'attr'));
        self::assertSame(['maxlength' => 12], $option('code', 'attr'));
        self::assertSame(['maxlength' => 500], $option('summary', 'attr'));
        self::assertSame(['min' => '2026-01-01'], $option('starts', 'attr'));
        self::assertSame(['single_text', 'string', 'Y-m-d', 'This value is not valid.'], [$option('starts', 'widget'), $option('starts', 'input'), $option('starts', 'input_format'), $option('starts', 'invalid_message')]);
        self::assertSame([true, false, true, false, false, false, false], [$option('hours', 'required'), $option('level', 'required'), $option('code', 'required'), $option('seats', 'required'), $option('online', 'required'), $option('starts', 'required'), $option('topics', 'required')]);
        self::assertSame(['Beginner' => 'Beginner', 'Advanced' => 'Advanced'], $option('level', 'choices'));
        self::assertSame(['', false, false, 'This value is not one of the choices.'], [$option('level', 'placeholder'), $option('level', 'choice_translation_domain'), $option('level', 'multiple'), $option('level', 'invalid_message')]);
        self::assertSame([true, true, false, 'This value is not one of the choices.'], [$option('topics', 'multiple'), $option('topics', 'expanded'), $option('topics', 'choice_translation_domain'), $option('topics', 'invalid_message')]);
        self::assertSame(['Safety' => 'Safety', 'Health' => 'Health', 'Law' => 'Law'], $option('topics', 'choices'));
    }

    public function testTheFormBubblesNoErrorToItsParent(): void
    {
        self::assertFalse($this->form(Courses::fieldSet())->getConfig()->getOption('error_bubbling'));
    }

    /**
     * @param array<string, mixed> $options
     */
    #[DataProvider('wrongOptions')]
    public function testAnOptionOfTheWrongTypeIsRefused(array $options): void
    {
        $this->expectException(InvalidOptionsException::class);

        $this->form(\array_key_exists('field_set', $options) || \array_key_exists('schema', $options) ? null : Courses::fieldSet(), [], $options);
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function wrongOptions(): iterable
    {
        yield 'field set' => [['field_set' => 'course']];
        yield 'schema' => [['schema' => 5]];
        yield 'categories' => [['categories' => 'safety']];
        yield 'categories of another type' => [['categories' => [1]]];
        yield 'chosen' => [['chosen' => 'translation']];
        yield 'audience' => [['audience' => ['staff']]];
        yield 'output' => [['output' => 'array']];
        yield 'related' => [['related' => 'none']];
    }

    public function testTheOptionsAreDescribed(): void
    {
        $resolver = new OptionsResolver();
        $this->type()->configureOptions($resolver);

        self::assertSame('The field set of the record; or give "schema".', $resolver->getInfo('field_set'));
        self::assertSame('The name of the schema whose field set the record has, with "categories" and "chosen".', $resolver->getInfo('schema'));
        self::assertSame('The audience of the page: "public" or "staff", which needs the staff permission.', $resolver->getInfo('audience'));
        self::assertSame('What a valid submission gives: "stored", the stored values, or "record", the Record.', $resolver->getInfo('output'));
    }

    public function testAFieldThatIsNotRequiredIsNotRequiredByItsChild(): void
    {
        $form = $this->form(new FieldSet([
            new Field('note', FieldType::Text, 'Note'),
            new Field('story', FieldType::LongText, 'Story'),
            new Field('price', FieldType::Decimal, 'Price'),
            new Field('count', FieldType::Integer, 'Count'),
        ]));

        foreach (['note', 'story', 'price', 'count'] as $key) {
            self::assertFalse($form->get($key)->getConfig()->getOption('required'), $key);
        }
    }

    public function testAFormulaIsNeverEdited(): void
    {
        $type = $this->type();

        $this->expectException(LogicException::class);
        $this->expectExceptionMessageIsOrContains('The formula "cost" is computed, never edited.');

        new ReflectionMethod($type, 'child')->invoke($type, Courses::fieldSet()->field('cost'));
    }

    public function testAnEmptiedValueIsCleared(): void
    {
        $form = $this->form(Courses::fieldSet(), self::STORED + ['summary' => 'Old summary']);
        $form->submit(['hours' => '7.5', 'code' => 'A1', 'summary' => '']);

        self::assertTrue($form->isValid(), (string) $form->getErrors(true));
        self::assertIsArray($form->getData());
        self::assertArrayNotHasKey('summary', $form->getData());
    }

    public function testEveryViolationIsShownEvenAfterAHiddenOne(): void
    {
        $fieldSet = new FieldSet([
            new Field('budget', FieldType::Decimal, 'Budget', visibility: Visibility::Internal),
            new Field('title', FieldType::Text, 'Title', max: 3),
        ]);
        $form = $this->form($fieldSet, ['budget' => 'cheap']);
        $form->submit(['title' => 'Too long']);

        self::assertSame(['A value this form does not show is refused: ask the people who run the site to fix it.'], $this->messages($form));
        self::assertSame(['This value is too long: 3 at most.'], $this->messages($form->get('title')));
    }

    public function testARequiredChoiceHasNoEmptyChoice(): void
    {
        $form = $this->form(new FieldSet([new Field('level', FieldType::Choice, 'Level', required: true, choices: ['A', 'B'])]));

        self::assertNull($form->get('level')->getConfig()->getOption('placeholder'));
        self::assertTrue($form->get('level')->getConfig()->getOption('required'));
    }

    public function testTheStaffEditsTheInternalFieldsButNeverAFormula(): void
    {
        $form = $this->form(Courses::fieldSet(), self::STORED, ['audience' => Audience::Staff], ['ROLE_ADMIN', 'ROLE_GRADER']);

        self::assertSame(['hours', 'level', 'summary', 'code', 'seats', 'online', 'starts', 'topics', 'rate', 'grade_note'], array_keys($form->all()));
        self::assertSame(Audience::Staff, $this->form(Courses::fieldSet(), [], ['audience' => 'staff'])->getConfig()->getOption('audience'));
    }

    public function testAnUnknownAudienceIsRefused(): void
    {
        $this->expectException(InvalidOptionsException::class);
        $this->expectExceptionMessageIsOrContains('The audience is "public" or "staff", not "everyone".');

        $this->form(Courses::fieldSet(), [], ['audience' => 'everyone']);
    }

    public function testAValidSubmissionGivesTheStoredValuesAndKeepsWhatItDoesNotShow(): void
    {
        $form = $this->form(Courses::fieldSet(), self::STORED + ['gone' => 'x', 'cost' => 1]);
        $form->submit(['hours' => '12', 'level' => 'Advanced', 'code' => 'B2', 'online' => '1', 'starts' => '2026-12-01', 'topics' => ['Law', 'Safety']]);

        self::assertTrue($form->isValid(), (string) $form->getErrors(true));
        self::assertSame(['hours' => '12.0', 'level' => 'Advanced', 'code' => 'B2', 'online' => true, 'starts' => '2026-12-01', 'topics' => ['Safety', 'Law'], 'rate' => '80.00', 'grade_note' => 'Strict'], $form->getData());
    }

    public function testViolationsAreShownBesideTheirFields(): void
    {
        $form = $this->form(Courses::fieldSet(), self::STORED);
        $form->submit(['hours' => '7.25', 'code' => str_repeat('x', 13), 'seats' => '0', 'topics' => ['Law', 'Safety', 'Health']]);

        self::assertFalse($form->isValid());
        self::assertSame(['This value has too many decimals: 1 at most.'], $this->messages($form->get('hours')));
        self::assertSame(['This value is too long: 12 at most.'], $this->messages($form->get('code')));
        self::assertSame(['This value is too small: 1 at least.'], $this->messages($form->get('seats')));
        self::assertSame(['This value is too long: 2 at most.'], $this->messages($form->get('topics')));
        self::assertSame([], $this->messages($form));
        self::assertIsArray($form->getData());

        $error = $form->get('hours')->getErrors()[0];
        self::assertInstanceOf(FormError::class, $error);
        self::assertSame(['violation.too_precise', ['%limit%' => '1']], [$error->getMessageTemplate(), $error->getMessageParameters()]);
        self::assertInstanceOf(Violation::class, $error->getCause());
        self::assertSame(ViolationCode::TooPrecise, $error->getCause()->code);
    }

    public function testARequiredValueLeftEmpty(): void
    {
        $form = $this->form(Courses::fieldSet());
        $form->submit(['hours' => '', 'code' => 'A1']);

        self::assertSame(['This value is required.'], $this->messages($form->get('hours')));
        self::assertSame(['violation.required', ['%limit%' => '']], [$form->get('hours')->getErrors()[0]->getMessageTemplate(), $form->get('hours')->getErrors()[0]->getMessageParameters()]);
    }

    public function testAValueTheFormDoesNotShowIsReportedOnTheForm(): void
    {
        $form = $this->form(Courses::fieldSet(), ['rate' => 'cheap']);
        $form->submit(['hours' => '1', 'code' => 'A1']);

        self::assertFalse($form->isValid());
        self::assertSame(['A value this form does not show is refused: ask the people who run the site to fix it.'], $this->messages($form));
    }

    public function testAValueTheChildCouldNotReadIsReportedOnce(): void
    {
        $form = $this->form(new FieldSet([new Field('starts', FieldType::Date, 'Starts', required: true)]));
        $form->submit(['starts' => 'tomorrow']);

        self::assertFalse($form->isValid());
        self::assertSame(['This value is not valid.'], $this->messages($form->get('starts')));
    }

    public function testTheTranslatorWordsTheMessages(): void
    {
        $translator = new class implements TranslatorInterface {
            /**
             * @param array<mixed> $parameters
             */
            public function trans(string $id, array $parameters = [], ?string $domain = null, ?string $locale = null): string
            {
                return $domain.':'.$id.json_encode($parameters);
            }

            public function getLocale(): string
            {
                return 'fr';
            }
        };
        $form = Forms::createFormFactoryBuilder()->addType($this->type($translator))->getFormFactory()->create(CustomFieldsType::class, [], ['field_set' => Courses::fieldSet()]);
        $form->submit(['hours' => '-1', 'code' => 'A1']);

        self::assertSame(['phil_custom_fields:violation.below_minimum{"%limit%":"0"}'], $this->messages($form->get('hours')));
        self::assertSame('phil_custom_fields:violation.invalid[]', $form->get('starts')->getConfig()->getOption('invalid_message'));
        self::assertSame('phil_custom_fields', $form->getConfig()->getOption('translation_domain'));
    }

    public function testASecretIsWrittenNeverShownAndKeptWhenLeftEmpty(): void
    {
        $form = $this->form(Courses::withSecret(), ['title' => 'Safety', 'access_code' => '1234'], ['output' => 'record', 'audience' => Audience::Staff], ['ROLE_ADMIN']);

        self::assertSame(PasswordType::class, $form->get('access_code')->getConfig()->getType()->getInnerType()::class);
        self::assertSame([false, true, ['autocomplete' => 'off']], [$form->get('access_code')->getConfig()->getOption('required'), $form->get('access_code')->getConfig()->getOption('always_empty'), $form->get('access_code')->getConfig()->getOption('attr')]);
        self::assertSame('', $form->createView()['access_code']->vars['value']);

        $form->submit(['title' => 'Health', 'access_code' => '']);
        $record = $form->getData();
        self::assertInstanceOf(Record::class, $record);
        self::assertSame(['title' => 'Health'], $record->stored());
        self::assertSame(['access_code' => '1234'], $record->secrets());

        $form = $this->form(Courses::withSecret(), ['title' => 'Safety', 'access_code' => '1234'], ['output' => 'record', 'audience' => Audience::Staff], ['ROLE_ADMIN']);
        $form->submit(['title' => 'Safety', 'access_code' => '9876']);
        self::assertInstanceOf(Record::class, $form->getData());
        self::assertSame(['access_code' => '9876'], $form->getData()->secrets());
    }

    public function testThePublicNeverWritesASecretButKeepsIt(): void
    {
        $form = $this->form(Courses::withSecret(), ['title' => 'Safety', 'access_code' => '1234'], ['output' => 'record']);

        self::assertFalse($form->has('access_code'));
        $form->submit(['title' => 'Health']);
        self::assertInstanceOf(Record::class, $form->getData());
        self::assertSame(['access_code' => '1234'], $form->getData()->secrets());
    }

    public function testStoredValuesOfAFieldSetWithSecretsAreRefused(): void
    {
        $this->expectException(InvalidOptionsException::class);
        $this->expectExceptionMessageIsOrContains('give "output: record"');

        $this->form(Courses::withSecret());
    }

    public function testTheFieldSetOfASchema(): void
    {
        $form = $this->form(null, [], ['schema' => 'course', 'categories' => ['safety'], 'chosen' => ['translation']]);
        self::assertSame(['title', 'certificate', 'translator'], array_keys($form->all()));

        $form = $this->form(null, [], ['schema' => 'course', 'categories' => [1 => 'safety']]);
        self::assertSame(['title', 'certificate'], array_keys($form->all()));
    }

    public function testAFieldSetOrASchemaNotBoth(): void
    {
        $this->expectException(InvalidOptionsException::class);
        $this->expectExceptionMessageIsOrContains('Give a field set or a schema, not both.');

        $this->form(Courses::fieldSet(), [], ['schema' => 'course']);
    }

    public function testAFieldSetOrASchemaIsNeeded(): void
    {
        $this->expectException(InvalidOptionsException::class);
        $this->expectExceptionMessageIsOrContains('Give the field set of the record, or the name of its schema.');

        $this->form(null);
    }

    public function testTheSectionsOfTheView(): void
    {
        $view = $this->form(Courses::fieldSet(), [], ['audience' => Audience::Staff], ['ROLE_ADMIN'])->createView();

        self::assertSame([
            ['label' => null, 'children' => ['hours', 'level', 'seats', 'online', 'starts', 'topics']],
            ['label' => 'Description', 'children' => ['summary', 'code']],
            ['label' => 'Budget', 'children' => ['rate']],
        ], $view->vars['sections']);
        self::assertIsArray($view->vars['block_prefixes']);
        self::assertContains('phil_custom_fields', $view->vars['block_prefixes']);
    }

    public function testRelatedRecordsReachTheFormulas(): void
    {
        $form = $this->form(Courses::fieldSet(), [], ['output' => 'record', 'related' => []]);
        $form->submit(['hours' => '2', 'code' => 'A1']);

        self::assertInstanceOf(Record::class, $form->getData());
        self::assertNull($form->getData()->get('cost'));
    }

    public function testAConditionIsGivenToThePageAndNeverRequiredThere(): void
    {
        $form = $this->form($this->conditional());

        self::assertSame(['data-shown-when' => 'mode', 'data-shown-when-values' => '["à venir/2"]'], $form->get('starts')->getConfig()->getOption('row_attr'));
        self::assertSame([], $form->get('mode')->getConfig()->getOption('row_attr'));
        self::assertFalse($form->get('starts')->isRequired());
    }

    public function testAHiddenFieldNeitherBlocksTheFormNorLosesItsValue(): void
    {
        $form = $this->form($this->conditional(), ['mode' => 'à venir/2', 'starts' => '2027-01-02', 'extra' => true, 'note' => 'Old']);
        $form->submit(['mode' => 'now', 'starts' => 'not a date', 'note' => 'forged']);

        self::assertTrue($form->isSynchronized());
        self::assertTrue($form->get('starts')->isSynchronized());
        self::assertTrue($form->isValid());
        self::assertSame(['mode' => 'now', 'starts' => '2027-01-02', 'extra' => false, 'note' => 'Old'], $form->getData());
    }

    public function testAShownFieldIsReadAndRequired(): void
    {
        $form = $this->form($this->conditional());
        $form->submit(['mode' => ' à venir/2 ', 'starts' => '2027-03-04', 'extra' => 'on', 'note' => 'New']);
        self::assertSame(['mode' => 'à venir/2', 'starts' => '2027-03-04', 'extra' => true, 'note' => 'New'], $form->getData());

        $form = $this->form($this->conditional());
        $form->submit(['mode' => 'à venir/2', 'starts' => '']);
        self::assertFalse($form->isValid());
        self::assertSame(['This value is required.'], $this->messages($form->get('starts')));
    }

    public function testAnUncheckedBoxShowsTheFieldThatWaitsForIt(): void
    {
        $set = new FieldSet([
            new Field('online', FieldType::Boolean, 'Online'),
            new Field('starts', FieldType::Date, 'Starts', shownWhen: new Condition('online', false)),
        ]);
        $form = $this->form($set);
        $form->submit(['starts' => '2027-03-04']);

        self::assertSame(['online' => false, 'starts' => '2027-03-04'], $form->getData());
    }

    public function testAConditionReadsTheStoredValueOfAFieldTheFormDoesNotShow(): void
    {
        $set = new FieldSet([
            new Field('kind', FieldType::Text, 'Kind', visibility: Visibility::Internal),
            new Field('key', FieldType::Text, 'Key', visibility: Visibility::Secret, shownWhen: new Condition('kind', 'x')),
        ]);
        $form = $this->form($set, ['kind' => 'x', 'key' => 's3cret'], ['output' => 'record']);
        $form->submit([]);

        self::assertInstanceOf(Record::class, $form->getData());
        self::assertTrue($form->getData()->isShown('key'));
        self::assertSame(['key' => 's3cret'], $form->getData()->secrets());
    }

    public function testWhatIsNotAFormIsLeftToTheForm(): void
    {
        $form = $this->form($this->conditional());
        $form->submit('text');

        self::assertFalse($form->isSynchronized());
    }

    private function conditional(): FieldSet
    {
        return new FieldSet([
            new Field('mode', FieldType::Text, 'Mode'),
            new Field('starts', FieldType::Date, 'Starts', required: true, shownWhen: new Condition('mode', 'à venir/2')),
            new Field('extra', FieldType::Boolean, 'Extra'),
            new Field('note', FieldType::Text, 'Note', shownWhen: new Condition('extra', true)),
        ]);
    }

    /**
     * @param array<string, mixed> $data
     * @param array<string, mixed> $options
     * @param list<string>         $granted
     *
     * @return FormInterface<array<string, mixed>|Record>
     */
    private function form(?FieldSet $fieldSet, array $data = [], array $options = [], array $granted = []): FormInterface
    {
        $factory = Forms::createFormFactoryBuilder()->addType($this->type(null, $granted))->getFormFactory();

        return $factory->create(CustomFieldsType::class, $data, ($fieldSet instanceof FieldSet ? ['field_set' => $fieldSet] : []) + $options);
    }

    /**
     * @param list<string> $granted
     */
    private function type(?TranslatorInterface $translator = null, array $granted = []): CustomFieldsType
    {
        $source = new class implements SchemaSourceInterface {
            public function names(): array
            {
                return ['course'];
            }

            public function schema(string $name): ?Schema
            {
                return 'course' === $name ? Courses::schema() : null;
            }
        };
        $exposures = new Exposures(Courses::permissions($granted));

        return new CustomFieldsType(new Schemas([$source]), new FieldValues(new Validator(), $exposures), $exposures, $translator);
    }

    /**
     * @template T
     *
     * @param FormInterface<T> $form
     *
     * @return list<string>
     */
    private function messages(FormInterface $form): array
    {
        $messages = [];

        foreach ($form->getErrors() as $error) {
            self::assertInstanceOf(FormError::class, $error);
            $messages[] = $error->getMessage();
        }

        return $messages;
    }
}
