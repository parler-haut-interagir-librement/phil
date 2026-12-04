<?php

declare(strict_types=1);

namespace Phil\FieldLayoutBundle\Tests\Unit\Infrastructure;

use LogicException;
use Phil\FieldLayout\ArrayLayoutReader;
use Phil\FieldLayout\FieldLayout;
use Phil\FieldLayoutBundle\Application\Contract\ContextProviderInterface;
use Phil\FieldLayoutBundle\Application\LayoutContext;
use Phil\FieldLayoutBundle\Application\Layouts;
use Phil\FieldLayoutBundle\Infrastructure\Form\FieldLayoutType;
use Phil\FieldLayoutBundle\Infrastructure\Form\LayoutState;
use Phil\FieldLayoutBundle\Tests\Fixtures\ConsentType;
use Phil\FieldLayoutBundle\Tests\Fixtures\CountingSource;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use stdClass;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\Forms;
use Symfony\Component\Form\FormView;
use Symfony\Component\OptionsResolver\Exception\InvalidOptionsException;
use Symfony\Component\OptionsResolver\OptionsResolver;

#[CoversClass(FieldLayoutType::class)]
#[CoversClass(LayoutState::class)]
final class FieldLayoutTypeTest extends TestCase
{
    public function testOneChildPerPlacementNamedByItsHandle(): void
    {
        $form = $this->form($this->layout([
            ['field' => 'title', 'label' => 'Course title', 'instructions' => 'As printed.'],
            ['field' => 'title', 'handle' => 'subtitle'],
            ['field' => 'price', 'width' => 2],
        ]), ['title' => [TextType::class, ['label' => 'Own label', 'help' => 'Own help', 'attr' => ['maxlength' => 80]]], 'price' => TextType::class]);

        self::assertSame(['title', 'subtitle', 'price'], array_keys($form->all()));
        $option = static fn (string $handle, string $name): mixed => $form->get($handle)->getConfig()->getOption($name);
        self::assertSame(['Course title', 'As printed.', ['maxlength' => 80]], [$option('title', 'label'), $option('title', 'help'), $option('title', 'attr')]);
        self::assertSame(['Own label', 'Own help'], [$option('subtitle', 'label'), $option('subtitle', 'help')]);
        self::assertNull($option('price', 'label'));
        self::assertSame('[subtitle]', (string) $form->get('subtitle')->getPropertyPath());
        self::assertNull($form->getConfig()->getOption('data_class'));
        self::assertSame([], $form->getConfig()->getOption('empty_data'));
        self::assertFalse($form->getConfig()->getOption('error_bubbling'));
    }

    /**
     * @return iterable<string, array{array<array-key, mixed>, string}>
     */
    public static function badFields(): iterable
    {
        yield 'a field missing' => [['title' => TextType::class], 'The fields and the layout differ on "price"'];
        yield 'a field unplaced' => [['title' => TextType::class, 'price' => TextType::class, 'room' => TextType::class, 'body' => TextType::class], 'differ on "room", "body"'];
        yield 'not a form type' => [['title' => stdClass::class, 'price' => TextType::class], 'The field "title" is a form type class, or [form type class, options].'];
        yield 'options that are not an array' => [['title' => [TextType::class, 'required'], 'price' => TextType::class], 'The field "title" is a form type'];
        yield 'not a class' => [['title' => 3, 'price' => TextType::class], 'The field "title" is a form type'];
    }

    /**
     * @param array<array-key, mixed> $fields
     */
    #[DataProvider('badFields')]
    public function testTheFieldsMustMatchTheLayout(array $fields, string $message): void
    {
        $this->expectException(InvalidOptionsException::class);
        $this->expectExceptionMessageIsOrContains($message);

        $this->form($this->layout([['field' => 'title'], ['field' => 'price']]), $fields);
    }

    public function testAFieldGivenAsATypeWithoutOptions(): void
    {
        $form = $this->form($this->layout([['field' => 'title']]), ['title' => [TextType::class]]);

        self::assertSame(TextType::class, $form->get('title')->getConfig()->getType()->getInnerType()::class);
    }

    public function testALayoutByName(): void
    {
        $source = new CountingSource(['course' => $this->layout([['field' => 'title']])]);
        $form = $this->factory(new Layouts([$source]))->create(FieldLayoutType::class, [], ['layout' => 'course', 'fields' => ['title' => TextType::class]]);

        self::assertSame(['title'], array_keys($form->all()));
        self::assertSame(['course' => 1], $source->asked);
    }

    public function testTheOptions(): void
    {
        $resolver = new OptionsResolver();
        new FieldLayoutType(new Layouts([]), new LayoutContext())->configureOptions($resolver);

        self::assertSame(['layout', 'fields'], $resolver->getRequiredOptions());
        self::assertSame('The layout, or the name of a layout of the configuration or of a source.', $resolver->getInfo('layout'));
        self::assertSame('phil_field_layout', new FieldLayoutType(new Layouts([]), new LayoutContext())->getBlockPrefix());
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function badOptions(): iterable
    {
        yield 'a layout that is neither' => [['layout' => 3]];
        yield 'fields that are no array' => [['fields' => 'title']];
        yield 'a context that is no array' => [['context' => 'is_staff']];
    }

    /**
     * @param array<string, mixed> $options
     */
    #[DataProvider('badOptions')]
    public function testTheOptionsHaveTypes(array $options): void
    {
        $this->expectException(InvalidOptionsException::class);
        $this->form($this->layout([['field' => 'title']]), ['title' => TextType::class], [], $options);
    }

    public function testTheOptionsAreDescribed(): void
    {
        $resolver = new OptionsResolver();
        new FieldLayoutType(new Layouts([]), new LayoutContext())->configureOptions($resolver);

        self::assertSame('The form type of each field the layout places, by field: a type class, or [type class, options].', $resolver->getInfo('fields'));
        self::assertSame('Values of context variables, by name, before those of the providers.', $resolver->getInfo('context'));
    }

    public function testAFieldGivenAsAMapOfItsTypeAndOptions(): void
    {
        $form = $this->form($this->layout([['field' => 'title']]), ['title' => ['type' => TextType::class, 'options' => ['label' => 'Own label']]]);

        self::assertSame('Own label', $form->get('title')->getConfig()->getOption('label'));
    }

    public function testTheViewReadsTheConditionsOnEveryStoredValue(): void
    {
        $form = $this->form($this->layout([
            ['field' => 'title'],
            ['field' => 'room'],
            ['field' => 'note', 'visible_when' => ['==' => [['var' => 'room'], 'B-12']]],
        ]), ['title' => TextType::class, 'room' => TextType::class, 'note' => TextType::class], ['title' => 'T', 'room' => 'B-12']);

        self::assertSame('editable', $this->vars($form->createView()['note'], 'field_layout')['state']);
    }

    public function testTheViewKeepsTheJudgementOfTheSubmission(): void
    {
        $form = $this->form($this->layout([
            ['field' => 'count'],
            ['field' => 'note', 'visible_when' => ['===' => [['var' => 'count'], '07']]],
        ]), ['count' => IntegerType::class, 'note' => TextType::class]);
        $form->submit(['count' => '07', 'note' => 'Sent']);

        self::assertSame('Sent', $form->getData()['note']);
        self::assertSame('editable', $this->vars($form->createView()['note'], 'field_layout')['state']);
    }

    public function testTheViewOfAWrittenChildIsNotDisabledByTheJudgement(): void
    {
        $form = $this->form($this->layout([['field' => 'title'], ['field' => 'room']]), ['title' => TextType::class, 'room' => TextType::class]);
        $form->submit(['title' => 'T', 'room' => 'R']);

        self::assertFalse($form->createView()['title']->vars['disabled']);
        self::assertFalse($form->createView()['room']->vars['disabled']);
    }

    public function testTheChildrenOfADisabledFormStayDisabledInTheView(): void
    {
        $unsubmitted = $this->form($this->layout([['field' => 'title']]), ['title' => TextType::class], ['title' => 'T'], ['disabled' => true]);
        self::assertTrue($unsubmitted->createView()['title']->vars['disabled']);

        $submitted = $this->form($this->layout([['field' => 'title']]), ['title' => TextType::class], ['title' => 'T'], ['disabled' => true]);
        $submitted->submit(['title' => 'X']);
        self::assertTrue($submitted->createView()['title']->vars['disabled']);
    }

    public function testACheckboxIsReadAsExactlyTrueOrFalse(): void
    {
        $form = static fn (mixed $sent, mixed $expected): array => [$sent, $expected];
        foreach ([$form('1', true), $form(null, false)] as [$sent, $expected]) {
            $built = $this->form($this->layout([
                ['field' => 'consent'],
                ['field' => 'note', 'visible_when' => ['===' => [['var' => 'consent'], $expected]]],
            ]), ['consent' => ConsentType::class, 'note' => TextType::class], ['consent' => false, 'note' => 'Stored']);
            $built->submit(['consent' => $sent, 'note' => 'Sent']);

            self::assertSame('Sent', $built->getData()['note']);
        }
    }

    public function testTheControllersJoinAnEmptyAttribute(): void
    {
        $view = $this->form($this->layout([['field' => 'online'], ['field' => 'room', 'visible_when' => ['var' => 'online']]]), ['online' => CheckboxType::class, 'room' => TextType::class], [], ['attr' => ['data-controller' => '']])->createView();

        self::assertSame('phil--form-logic--logic', $this->vars($view, 'attr')['data-controller']);
    }

    public function testAHiddenPlacementIsNeitherReadNorWrittenAndAReadOnlyOneKeepsItsValue(): void
    {
        $form = $this->form($this->layout([
            ['field' => 'online'],
            ['field' => 'room', 'visible_when' => ['!' => [['var' => 'online']]]],
            ['field' => 'price', 'editable_when' => ['var' => 'is_staff']],
            ['field' => 'title'],
        ], ['is_staff']), ['online' => CheckboxType::class, 'room' => TextType::class, 'price' => TextType::class, 'title' => TextType::class], ['online' => false, 'room' => 'B-12', 'price' => '80', 'title' => 'Old', 'kept' => 1]);

        $form->submit(['online' => '1', 'room' => 'Changed', 'price' => '0', 'title' => '']);

        self::assertTrue($form->isSynchronized());
        self::assertSame(['online' => true, 'room' => 'B-12', 'price' => '80', 'title' => null, 'kept' => 1], $form->getData());
        self::assertTrue($form->get('room')->isDisabled());
        self::assertTrue($form->get('price')->isDisabled());
        self::assertFalse($form->get('title')->isDisabled());
        self::assertFalse($form->get('online')->isDisabled());
    }

    public function testAnAbsentHandleKeepsItsValueExceptACheckboxAndAMultipleChoice(): void
    {
        $form = $this->form($this->layout([['field' => 'title'], ['field' => 'consent'], ['field' => 'topics'], ['field' => 'level']]), [
            'title' => TextType::class,
            'consent' => ConsentType::class,
            'topics' => [ChoiceType::class, ['choices' => ['a' => 'a', 'b' => 'b'], 'multiple' => true]],
            'level' => [ChoiceType::class, ['choices' => ['x' => 'x', 'y' => 'y']]],
        ], ['title' => 'Kept', 'consent' => true, 'topics' => ['a'], 'level' => 'y']);

        $form->submit([]);

        self::assertSame(['title' => 'Kept', 'consent' => false, 'topics' => [], 'level' => 'y'], $form->getData());
    }

    public function testThePartialSubmissionOfAPatchKeepsWhatItLeavesOut(): void
    {
        $form = $this->form($this->layout([['field' => 'title'], ['field' => 'price']]), ['title' => TextType::class, 'price' => TextType::class], ['title' => 'Kept', 'price' => '80']);

        $form->submit(['price' => '90'], false);

        self::assertSame(['title' => 'Kept', 'price' => '90'], $form->getData());
    }

    /**
     * @return iterable<string, array{array<string, mixed>, bool}>
     */
    public static function browserValues(): iterable
    {
        yield 'a checked checkbox' => [['consent' => '1'], true];
        yield 'a checkbox sent as null' => [['consent' => null], false];
        yield 'a checkbox sent as false' => [['consent' => false], false];
        yield 'an unchecked checkbox' => [[], false];
    }

    /**
     * @param array<string, mixed> $submitted
     */
    #[DataProvider('browserValues')]
    public function testTheConditionsReadACheckboxAsTheBrowserDoes(array $submitted, bool $checked): void
    {
        $form = $this->form($this->layout([
            ['field' => 'consent'],
            ['field' => 'note', 'visible_when' => ['==' => [['var' => 'consent'], true]]],
        ]), ['consent' => ConsentType::class, 'note' => TextType::class], ['consent' => !$checked, 'note' => 'Stored']);

        $form->submit($submitted + ['note' => 'Sent']);

        self::assertSame($checked ? 'Sent' : 'Stored', $form->getData()['note']);
    }

    public function testTheConditionsReadAnEmptyTextAsNoValueAndTheChoicesAsAList(): void
    {
        $form = $this->form($this->layout([
            ['field' => 'title'],
            ['field' => 'topics'],
            ['field' => 'untitled', 'visible_when' => ['==' => [['var' => 'title'], null]]],
            ['field' => 'safety', 'visible_when' => ['in' => ['safety', ['var' => 'topics']]]],
            ['field' => 'first', 'visible_when' => ['==' => [['var' => 'topics.0'], 'health']]],
        ]), [
            'title' => TextType::class,
            'topics' => [ChoiceType::class, ['choices' => ['health' => 'health', 'safety' => 'safety'], 'multiple' => true, 'expanded' => true]],
            'untitled' => TextType::class,
            'safety' => TextType::class,
            'first' => TextType::class,
        ], ['untitled' => 'u0', 'safety' => 's0', 'first' => 'f0']);

        $form->submit(['title' => '', 'topics' => [1 => 'safety'], 'untitled' => 'u1', 'safety' => 's1', 'first' => 'f1']);

        self::assertSame(['u1', 's1', 'f0'], [$form->getData()['untitled'], $form->getData()['safety'], $form->getData()['first']]);
    }

    public function testTheConditionsReadTheStoredValueOfAReadOnlyPlacementAsRendered(): void
    {
        $form = $this->form($this->layout([
            ['field' => 'starts', 'editable_when' => false],
            ['field' => 'note', 'visible_when' => ['==' => [['var' => 'starts'], '2027-03-01']]],
            ['field' => 'flag', 'editable_when' => false],
            ['field' => 'flagged', 'visible_when' => ['var' => 'flag']],
        ]), [
            'starts' => [DateType::class, ['widget' => 'single_text', 'input' => 'string']],
            'note' => TextType::class,
            'flag' => CheckboxType::class,
            'flagged' => TextType::class,
        ], ['starts' => '2027-03-01', 'note' => 'n0', 'flag' => false, 'flagged' => 'g0']);

        $form->submit(['starts' => '2030-01-01', 'note' => 'n1', 'flag' => '1', 'flagged' => 'g1']);

        self::assertSame(['starts' => '2027-03-01', 'note' => 'n1', 'flag' => false, 'flagged' => 'g0'], $form->getData());
    }

    public function testAnAlwaysSavedHiddenPlacementIsWritten(): void
    {
        $form = $this->form($this->layout([
            ['field' => 'online'],
            ['field' => 'room', 'visible_when' => ['!' => [['var' => 'online']]], 'always_save' => true],
        ]), ['online' => CheckboxType::class, 'room' => TextType::class], ['room' => 'B-12']);

        $form->submit(['online' => '1', 'room' => 'B-14']);

        self::assertSame('B-14', $form->getData()['room']);
        self::assertFalse($form->get('room')->isDisabled());
    }

    public function testTheContextOptionAndTheProviders(): void
    {
        $provider = new class implements ContextProviderInterface {
            public function values(array $names): array
            {
                return ['is_staff' => true];
            }
        };
        $layout = $this->layout([['field' => 'price', 'editable_when' => ['var' => 'is_staff']]], ['is_staff']);

        $byProvider = $this->form($layout, ['price' => TextType::class], ['price' => '80'], [], new LayoutContext([$provider]));
        $byProvider->submit(['price' => '90']);
        self::assertSame('90', $byProvider->getData()['price']);

        $byOption = $this->form($layout, ['price' => TextType::class], ['price' => '80'], ['context' => ['is_staff' => false]], new LayoutContext([$provider]));
        $byOption->submit(['price' => '90']);
        self::assertSame('80', $byOption->getData()['price']);
    }

    public function testTheViewOfTheTabsRowsAndPlacements(): void
    {
        $form = $this->form($this->layout([
            ['field' => 'title', 'width' => 3, 'tip' => 'A tip.', 'warning' => 'A warning.'],
            ['field' => 'code', 'width' => 2],
            ['field' => 'price', 'editable_when' => false],
            ['field' => 'room', 'visible_when' => false],
        ]), ['title' => TextType::class, 'code' => TextType::class, 'price' => [TextType::class, ['attr' => ['class' => 'money', 'readonly' => 'kept']]], 'room' => TextType::class]);
        $view = $form->createView();

        self::assertSame([['name' => 'general', 'label' => 'General', 'rows' => [['title'], ['code'], ['price'], ['room']]]], $view->vars['tabs']);
        self::assertSame(['handle' => 'title', 'width' => 3, 'tip' => 'A tip.', 'warning' => 'A warning.', 'state' => 'editable'], $view['title']->vars['field_layout']);
        self::assertSame(['handle' => 'price', 'width' => 4, 'tip' => null, 'warning' => null, 'state' => 'read_only'], $view['price']->vars['field_layout']);
        self::assertSame('hidden', $this->vars($view['room'], 'field_layout')['state']);
        self::assertSame(['readonly' => 'readonly', 'aria-readonly' => 'true', 'data-field-layout-locked' => '', 'class' => 'money'], $view['price']->vars['attr']);
        self::assertSame([], $view['title']->vars['attr']);
        self::assertSame(['form', 'text', 'phil_field_layout_entry', '_phil_field_layout_title'], $view['title']->vars['block_prefixes']);
    }

    public function testTheRowsOfAWideLayout(): void
    {
        $view = $this->form($this->layout([['field' => 'a', 'width' => 3], ['field' => 'b', 'width' => 1], ['field' => 'c', 'width' => 2]]), ['a' => TextType::class, 'b' => TextType::class, 'c' => TextType::class])->createView();

        self::assertSame([['name' => 'general', 'label' => 'General', 'rows' => [['a', 'b'], ['c']]]], $view->vars['tabs']);
    }

    public function testTheRootFormCarriesTheControllers(): void
    {
        $form = $this->form($this->layout([
            ['field' => 'online'],
            ['field' => 'room', 'visible_when' => ['!' => [['var' => 'online']]]],
            ['field' => 'price', 'editable_when' => ['var' => 'is_staff']],
        ], ['is_staff']), ['online' => CheckboxType::class, 'room' => TextType::class, 'price' => TextType::class], [], ['context' => ['is_staff' => 'é/1.0'], 'attr' => ['data-controller' => 'autosave', 'class' => 'course']]);
        $view = $form->createView();

        $attr = $this->vars($view, 'attr');
        self::assertSame('autosave phil--field-layout-bundle--lock phil--form-logic--logic', $attr['data-controller']);
        self::assertSame('course', $attr['class']);
        self::assertSame('[{"field":"room","when":{"!":[{"var":"online"}]}},{"compute":"@editable:price","type":"boolean","value":{"!!":["é/1.0"]}}]', $attr['data-phil--form-logic--logic-steps-value']);
        self::assertSame('phil--field-layout-bundle--lock phil--form-logic--logic', $this->vars($view, 'field_layout_attr')['data-controller']);
    }

    public function testWithoutEditabilityOnlyTheLogicController(): void
    {
        $view = $this->form($this->layout([['field' => 'online'], ['field' => 'room', 'visible_when' => ['var' => 'online']], ['field' => 'zero', 'visible_when' => ['==' => [['var' => 'ratio'], 1]]]], ['ratio']), ['online' => CheckboxType::class, 'room' => TextType::class, 'zero' => TextType::class], [], ['context' => ['ratio' => 1.0]])->createView();

        $attr = $this->vars($view, 'attr');
        self::assertSame('phil--form-logic--logic', $attr['data-controller']);
        self::assertSame('[{"field":"room","when":{"var":"online"}},{"field":"zero","when":{"==":[1.0,1]}}]', $attr['data-phil--form-logic--logic-steps-value']);
    }

    public function testWithoutConditionsNoController(): void
    {
        $view = $this->form($this->layout([['field' => 'title']]), ['title' => TextType::class], [], ['attr' => ['class' => 'course']])->createView();

        self::assertSame(['class' => 'course'], $view->vars['attr']);
        self::assertSame([], $view->vars['field_layout_attr']);
    }

    public function testANestedFormLeavesTheControllersToTheApplication(): void
    {
        $factory = $this->factory();
        $parent = $factory->createBuilder(FormType::class)
            ->add('layout', FieldLayoutType::class, ['layout' => $this->layout([['field' => 'online'], ['field' => 'room', 'visible_when' => ['var' => 'online']]]), 'fields' => ['online' => CheckboxType::class, 'room' => TextType::class]])
            ->getForm();
        $view = $parent->createView()['layout'];

        self::assertArrayNotHasKey('data-controller', $this->vars($view, 'attr'));
        self::assertSame('phil--form-logic--logic', $this->vars($view, 'field_layout_attr')['data-controller']);
    }

    public function testAKeptChildIsShownAgainAsTheApplicationBuiltIt(): void
    {
        $form = $this->form($this->layout([
            ['field' => 'online'],
            ['field' => 'room', 'visible_when' => ['!' => [['var' => 'online']]]],
            ['field' => 'when', 'visible_when' => ['!' => [['var' => 'online']]]],
            ['field' => 'locked', 'visible_when' => ['!' => [['var' => 'online']]]],
        ]), [
            'online' => CheckboxType::class,
            'room' => TextType::class,
            'when' => [DateType::class, ['widget' => 'choice']],
            'locked' => [TextType::class, ['disabled' => true]],
        ], ['room' => 'B-12']);
        $form->submit(['online' => '1']);

        $view = $form->createView();

        self::assertFalse($view['room']->vars['disabled']);
        self::assertFalse($view['when']->vars['disabled']);
        self::assertFalse($view['when']['year']->vars['disabled']);
        self::assertTrue($view['locked']->vars['disabled']);
        self::assertSame('hidden', $this->vars($view['room'], 'field_layout')['state']);
        self::assertSame('B-12', $view['room']->vars['value']);
    }

    public function testAWrittenChildKeepsTheDisabledStateOfItsView(): void
    {
        $form = $this->form($this->layout([['field' => 'title']]), ['title' => [TextType::class, ['disabled' => true]]]);
        $form->submit([]);

        self::assertTrue($form->createView()['title']->vars['disabled']);
    }

    public function testAFormNotBuiltByTheTypeHasNoState(): void
    {
        $other = $this->factory()->createBuilder(FieldLayoutType::class, [], ['layout' => $this->layout([['field' => 'title']]), 'fields' => ['title' => TextType::class]])
            ->setAttribute(FieldLayoutType::STATE, null)
            ->getForm();

        $this->expectException(LogicException::class);
        $this->expectExceptionMessageIsOrContains('The form was not built by FieldLayoutType.');
        $other->createView();
    }

    /**
     * @return array<array-key, mixed>
     */
    private function vars(FormView $view, string $name): array
    {
        $vars = $view->vars[$name] ?? null;
        self::assertIsArray($vars);

        return $vars;
    }

    /**
     * @param list<array<string, mixed>> $fields
     * @param list<string>               $context
     */
    private function layout(array $fields, array $context = []): FieldLayout
    {
        return new ArrayLayoutReader()->read(['context' => $context, 'tabs' => [['name' => 'general', 'label' => 'General', 'fields' => $fields]]]);
    }

    /**
     * @param array<array-key, mixed> $fields
     * @param array<string, mixed>    $stored
     * @param array<string, mixed>    $options
     *
     * @return FormInterface<array<string, mixed>>
     */
    private function form(FieldLayout $layout, array $fields, array $stored = [], array $options = [], ?LayoutContext $context = null): FormInterface
    {
        /** @var FormInterface<array<string, mixed>> */
        return $this->factory(null, $context)->create(FieldLayoutType::class, $stored, $options + ['layout' => $layout, 'fields' => $fields]);
    }

    private function factory(?Layouts $layouts = null, ?LayoutContext $context = null): FormFactoryInterface
    {
        return Forms::createFormFactoryBuilder()
            ->addType(new FieldLayoutType($layouts ?? new Layouts([]), $context ?? new LayoutContext()))
            ->getFormFactory();
    }
}
