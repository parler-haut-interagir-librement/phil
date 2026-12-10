<?php

declare(strict_types=1);

namespace Phil\EasyReadBundle\Tests\Unit\Infrastructure;

use Override;
use Phil\EasyRead\Checker;
use Phil\EasyRead\Level;
use Phil\EasyRead\Rule\Capitals;
use Phil\EasyRead\Rule\SentenceLength;
use Phil\EasyReadBundle\Infrastructure\Form\DraftType;
use Phil\EasyReadBundle\Infrastructure\Form\FormErrors;
use Phil\EasyReadBundle\Infrastructure\Form\JustificationsType;
use Phil\EasyReadBundle\Infrastructure\Form\LinesTransformer;
use Phil\EasyReadBundle\Infrastructure\Form\ReviewType;
use Phil\EasyReadBundle\Infrastructure\Form\ReviseType;
use Phil\EasyReadBundle\Tests\Unit\Fixture\BracketTranslator;
use Phil\EasyReadBundle\Tests\Unit\Fixture\EveryWordRule;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Form\ChoiceList\View\ChoiceView;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\Forms;
use Symfony\Component\Form\FormView;
use Symfony\Component\OptionsResolver\Exception\InvalidOptionsException;
use Symfony\Component\OptionsResolver\Exception\MissingOptionsException;

#[CoversClass(DraftType::class)]
#[CoversClass(ReviseType::class)]
#[CoversClass(JustificationsType::class)]
#[CoversClass(ReviewType::class)]
#[CoversClass(LinesTransformer::class)]
#[CoversClass(FormErrors::class)]
final class FormsTest extends TestCase
{
    private FormFactoryInterface $forms;

    #[Override]
    protected function setUp(): void
    {
        $translator = new BracketTranslator();
        $this->forms = Forms::createFormFactoryBuilder()
            ->addTypes([new DraftType(['fr', 'fr-CA'], $translator), new ReviseType($translator), new JustificationsType($translator), new ReviewType($translator)])
            ->getFormFactory();
    }

    public function testADraftGivesWhatTheLibraryTakes(): void
    {
        $form = $this->forms->create(DraftType::class);
        $form->submit([
            'level' => 'easy-read',
            'locale' => 'fr-CA',
            'audience' => '  Parents of a new pupil ',
            'barriers' => "Long sentences\r\n\n  Legal terms  \n",
            'text' => "Vous recevez une lettre.\nLisez-la.",
        ]);

        self::assertTrue($form->isSynchronized());
        self::assertTrue($form->isValid(), (string) $form->getErrors(true));
        self::assertSame([
            'level' => Level::EasyRead,
            'locale' => 'fr-CA',
            'audience' => 'Parents of a new pupil',
            'barriers' => ['Long sentences', 'Legal terms'],
            'text' => "Vous recevez une lettre.\nLisez-la.",
        ], $form->getData());
    }

    public function testTheDraftOffersTheConfiguredLocalesAndBothLevels(): void
    {
        $view = $this->forms->create(DraftType::class)->createView();

        self::assertSame(['fr', 'fr-CA'], $this->choices($view['locale'], 'value'));
        self::assertSame(['fr', 'fr-CA'], $this->choices($view['locale'], 'label'));
        self::assertSame(['plain-language', 'easy-read'], $this->choices($view['level'], 'value'));
        self::assertSame(['level.plain-language', 'level.easy-read'], $this->choices($view['level'], 'label'));
        self::assertSame('phil_easy_read', $view->vars['translation_domain']);
        self::assertFalse($view['locale']->vars['choice_translation_domain']);
        self::assertTrue($view['level']->vars['expanded']);
        self::assertSame(['maxlength' => 500], $view['audience']->vars['attr']);
        self::assertSame(['maxlength' => 100000, 'rows' => 12], $view['text']->vars['attr']);
        self::assertSame('form.barriers.help', $view['barriers']->vars['help']);
        self::assertSame('form.audience.help', $view['audience']->vars['help']);
        self::assertSame(['form.level', 'form.locale', 'form.audience', 'form.barriers', 'form.text'], [$view['level']->vars['label'], $view['locale']->vars['label'], $view['audience']->vars['label'], $view['barriers']->vars['label'], $view['text']->vars['label']]);
    }

    public function testTheDraftTakesItsLevelsAndLocalesAsOptions(): void
    {
        $view = $this->forms->create(DraftType::class, null, ['levels' => [Level::PlainLanguage], 'locales' => ['en']])->createView();

        self::assertSame(['en'], $this->choices($view['locale'], 'value'));
        self::assertSame(['plain-language'], $this->choices($view['level'], 'value'));
        self::assertSame(['fr', 'en'], $this->choices(Forms::createFormFactoryBuilder()->addType(new DraftType())->getFormFactory()->create(DraftType::class)->createView()['locale'], 'value'));
    }

    public function testTheDraftRefusesOptionsOfAnotherType(): void
    {
        $this->expectException(InvalidOptionsException::class);

        $this->forms->create(DraftType::class, null, ['levels' => ['easy-read']]);
    }

    public function testTheDraftRefusesLocalesThatAreNotStrings(): void
    {
        $this->expectException(InvalidOptionsException::class);

        $this->forms->create(DraftType::class, null, ['locales' => [7]]);
    }

    /**
     * @return iterable<string, array{array<string, string>, list<string>}>
     */
    public static function wrongDrafts(): iterable
    {
        $draft = ['level' => 'plain-language', 'locale' => 'fr', 'audience' => 'Parents', 'barriers' => 'Long sentences', 'text' => 'Lisez la lettre.'];

        yield 'no audience' => [['audience' => ''] + $draft, ['audience']];
        yield 'an audience too long' => [['audience' => str_repeat('a', 501)] + $draft, ['audience']];
        yield 'no barrier' => [['barriers' => "\n \n"] + $draft, ['barriers']];
        yield 'a barrier twice' => [['barriers' => "Long sentences\nLong sentences"] + $draft, ['barriers']];
        yield 'a barrier too long' => [['barriers' => str_repeat('b', 501)] + $draft, ['barriers']];
        yield 'no text' => [['text' => '  '] + $draft, ['text']];
        yield 'everything' => [['audience' => '', 'barriers' => '', 'text' => ''] + $draft, ['audience', 'barriers', 'text']];
    }

    /**
     * @param array<string, string> $submitted
     * @param list<string>          $fields
     */
    #[DataProvider('wrongDrafts')]
    public function testEachBoundOfTheLibraryGoesToItsField(array $submitted, array $fields): void
    {
        $form = $this->forms->create(DraftType::class);
        $form->submit($submitted);

        self::assertFalse($form->isValid());
        self::assertSame($fields, $this->fieldsInError($form));

        foreach ($fields as $field) {
            $error = $form->get($field)->getErrors()[0];
            self::assertInstanceOf(FormError::class, $error);
            self::assertSame('[form.error.'.$field.']', $error->getMessage());
            self::assertSame('form.error.'.$field, $error->getMessageTemplate());
        }
    }

    public function testWithoutATranslatorAnErrorIsItsKey(): void
    {
        $form = Forms::createFormFactoryBuilder()->addType(new ReviseType())->getFormFactory()->create(ReviseType::class);
        $form->submit(['text' => '']);

        self::assertSame('form.error.text', $form->get('text')->getErrors()[0]->getMessage());
    }

    public function testARevisionChecksItsText(): void
    {
        $form = $this->forms->create(ReviseType::class, ['text' => 'Ancien.']);

        self::assertSame('Ancien.', $form->createView()['text']->vars['value']);
        self::assertSame(['maxlength' => 100000, 'rows' => 12], $form->createView()['text']->vars['attr']);
        self::assertSame('form.text', $form->createView()['text']->vars['label']);
        self::assertSame('phil_easy_read', $form->createView()->vars['translation_domain']);

        $form->submit(['text' => 'Nouveau.']);
        self::assertTrue($form->isValid());
        self::assertSame(['text' => 'Nouveau.'], $form->getData());

        $wrong = $this->forms->create(ReviseType::class);
        $wrong->submit(['text' => str_repeat('a', 100001)]);
        self::assertSame(['text'], $this->fieldsInError($wrong));
        self::assertSame('[form.error.text]', $wrong->get('text')->getErrors()[0]->getMessage());
    }

    public function testAJustificationIsAskedForEachRuleThatStillFindsSomething(): void
    {
        $report = new Checker([new SentenceLength(), new Capitals(), new EveryWordRule()])->check('La CNESST vous écrit.', Level::EasyRead, 'fr');
        $form = $this->forms->create(JustificationsType::class, null, ['report' => $report]);
        $view = $form->createView();

        self::assertSame(['capitals', 'every-word'], array_keys($view->children));
        self::assertSame('phil_easy_read', $view->vars['translation_domain']);
        self::assertSame('rule.capitals', $view['capitals']->vars['label']);
        self::assertSame('phil_easy_read', $view['capitals']->vars['translation_domain']);
        self::assertSame('every-word', $view['every-word']->vars['label']);
        self::assertFalse($view['every-word']->vars['translation_domain']);
        self::assertSame(['%count%' => 1], $view['capitals']->vars['label_translation_parameters']);
        self::assertSame(['%count%' => 4], $view['every-word']->vars['help_translation_parameters']);
        self::assertSame('form.justification.help', $view['every-word']->vars['help']);
        self::assertSame(['maxlength' => 500], $view['capitals']->vars['attr']);

        $form->submit(['capitals' => ' Le nom de l’organisme reste. ', 'every-word' => 'Exemple.']);
        self::assertTrue($form->isValid());
        self::assertSame(['capitals' => 'Le nom de l’organisme reste.', 'every-word' => 'Exemple.'], $form->getData());
    }

    public function testAJustificationIsOneLine(): void
    {
        $report = new Checker([new Capitals()])->check('La CNESST vous écrit.', Level::EasyRead, 'fr');
        $form = $this->forms->create(JustificationsType::class, null, ['report' => $report]);
        $form->submit(['capitals' => '']);

        self::assertSame(['capitals'], $this->fieldsInError($form));
        self::assertSame('[form.error.justification]', $form->get('capitals')->getErrors()[0]->getMessage());
    }

    public function testTheJustificationsNeedTheReport(): void
    {
        $this->expectException(MissingOptionsException::class);

        $this->forms->create(JustificationsType::class);
    }

    public function testTheReportIsAReport(): void
    {
        $this->expectException(InvalidOptionsException::class);

        $this->forms->create(JustificationsType::class, null, ['report' => ['capitals']]);
    }

    public function testAnApprovalNeedsNoComment(): void
    {
        $form = $this->forms->create(ReviewType::class);
        $view = $form->createView();

        self::assertSame(['form.approve', 'form.reject'], $this->choices($view['approved'], 'label'));
        self::assertTrue($view['approved']->vars['expanded']);
        self::assertFalse($view['comment']->vars['required']);
        self::assertSame(['maxlength' => 500], $view['comment']->vars['attr']);
        self::assertSame(['form.approved', 'form.comment'], [$view['approved']->vars['label'], $view['comment']->vars['label']]);
        self::assertSame('phil_easy_read', $view->vars['translation_domain']);

        $form->submit(['approved' => '1']);
        self::assertTrue($form->isValid());
        self::assertSame(['approved' => true, 'comment' => null], $form->getData());
    }

    public function testARejectionSaysWhatToChange(): void
    {
        $form = $this->forms->create(ReviewType::class);
        $form->submit(['approved' => '0']);

        self::assertSame(['comment'], $this->fieldsInError($form));
        self::assertSame('[form.error.comment_required]', $form->get('comment')->getErrors()[0]->getMessage());

        $commented = $this->forms->create(ReviewType::class);
        $commented->submit(['approved' => '0', 'comment' => 'Plus court.']);
        self::assertTrue($commented->isValid());
        self::assertSame(['approved' => false, 'comment' => 'Plus court.'], $commented->getData());
    }

    public function testACommentIsOneLine(): void
    {
        $form = $this->forms->create(ReviewType::class);
        $form->submit(['approved' => '1', 'comment' => "Bien.\nMerci."]);

        self::assertSame(['comment'], $this->fieldsInError($form));
        self::assertSame('[form.error.comment]', $form->get('comment')->getErrors()[0]->getMessage());
    }

    public function testNoDecisionAndNoCommentLeavesTheChoiceToItsField(): void
    {
        $form = $this->forms->create(ReviewType::class);
        $form->submit([]);

        self::assertSame([], $this->fieldsInError($form));
    }

    public function testTheLinesOfATextarea(): void
    {
        $lines = new LinesTransformer();

        self::assertSame("a\nb", $lines->transform(['a', 'b']));
        self::assertSame('', $lines->transform(null));
        self::assertSame(['a', 'b', 'c'], $lines->reverseTransform(" a \r\nb\rc\n\n"));
        self::assertSame([], $lines->reverseTransform(null));
        self::assertSame([], $lines->reverseTransform("\xFF"));
    }

    /**
     * The value or the label of each choice of a field.
     *
     * @return list<string>
     */
    private function choices(FormView $field, string $property): array
    {
        $choices = $field->vars['choices'];
        self::assertIsArray($choices);
        $read = [];

        foreach ($choices as $choice) {
            self::assertInstanceOf(ChoiceView::class, $choice);
            $text = 'value' === $property ? $choice->value : $choice->label;
            self::assertIsString($text);
            $read[] = $text;
        }

        return $read;
    }

    /**
     * @template T
     *
     * @param FormInterface<T> $form
     *
     * @return list<string>
     */
    private function fieldsInError(FormInterface $form): array
    {
        $fields = [];

        foreach ($form as $name => $field) {
            if (\count($field->getErrors()) > 0) {
                $fields[] = $name;
            }
        }

        return $fields;
    }
}
