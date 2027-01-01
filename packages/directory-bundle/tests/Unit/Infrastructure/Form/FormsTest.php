<?php

declare(strict_types=1);

namespace Phil\DirectoryBundle\Tests\Unit\Infrastructure\Form;

use DateTimeImmutable;
use Phil\DirectoryBundle\Infrastructure\Form\ClaimDecisionType;
use Phil\DirectoryBundle\Infrastructure\Form\EditorsType;
use Phil\DirectoryBundle\Infrastructure\Form\FormErrors;
use Phil\DirectoryBundle\Infrastructure\Form\ListingType;
use Phil\DirectoryBundle\Infrastructure\Form\NearbyType;
use Phil\DirectoryBundle\Infrastructure\Form\WordsType;
use Phil\IndexingConsent\Indexing;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Form\ChoiceList\View\ChoiceView;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\Forms;
use Symfony\Component\Form\FormView;
use Symfony\Component\OptionsResolver\Exception\InvalidOptionsException;
use Symfony\Component\Translation\Loader\ArrayLoader;
use Symfony\Component\Translation\Translator;

/**
 * The fields of both forms, and their refusal of a text its column cannot hold: on its own field, in the reader's
 * language.
 */
#[CoversClass(FormErrors::class)]
#[CoversClass(ListingType::class)]
#[CoversClass(EditorsType::class)]
#[CoversClass(ClaimDecisionType::class)]
#[CoversClass(NearbyType::class)]
#[CoversClass(WordsType::class)]
final class FormsTest extends TestCase
{
    public function testTheFieldsOfAListing(): void
    {
        $form = $this->forms()->create(ListingType::class);

        self::assertSame([
            'excerptTitle' => ['phil_directory.name', true, ['maxlength' => 255]],
            'slug' => ['phil_directory.slug', false, ['maxlength' => 255]],
            'excerptDescription' => ['phil_directory.summary', false, []],
            'bodySource' => ['phil_directory.description', false, []],
            'contact' => [false, false, []],
            'address' => [false, false, []],
            'location' => ['phil_directory.location', false, []],
        ], $this->fields($form));
        self::assertSame('phil_directory', $form->getConfig()->getOption('translation_domain'));
    }

    public function testTheRelationsOfAListing(): void
    {
        $relations = [
            ['key' => 'played_at', 'title' => 'Joué à', 'multiple' => true, 'choices' => ['a' => 'Terrain A', 'b' => 'Terrain B']],
            ['key' => 'heard_on', 'title' => 'Entendu sur', 'multiple' => false, 'choices' => ['c' => 'Balado C']],
        ];
        $form = $this->forms()->create(ListingType::class, ['related' => ['played_at' => ['a'], 'heard_on' => ['c']]], ['relations' => $relations]);
        $related = $form->get('related');

        self::assertSame([false, false], [$related->getConfig()->getOption('label'), $related->isRequired()]);
        self::assertSame(['played_at' => ['Joué à', false, []], 'heard_on' => ['Entendu sur', false, []]], $this->fields($related));
        self::assertSame([['a'], 'c'], [$related->get('played_at')->getNormData(), $related->get('heard_on')->getNormData()]);

        foreach (['played_at' => [true, ['Terrain A', 'Terrain B']], 'heard_on' => [false, ['Balado C']]] as $key => [$multiple, $labels]) {
            $view = $related->createView()->children[$key];
            self::assertSame([$multiple, $labels, false, false], [$view->vars['multiple'], $this->labels($view), $view->vars['translation_domain'], $view->vars['choice_translation_domain']]);
        }

        $form->submit(['related' => ['played_at' => ['b'], 'heard_on' => 'c']]);
        self::assertSame(['played_at' => ['b'], 'heard_on' => ['c']], $related->getData());

        $emptied = $this->forms()->create(ListingType::class, ['related' => ['heard_on' => []]], ['relations' => $relations]);
        self::assertNull($emptied->get('related')->get('heard_on')->getNormData());
        $emptied->submit(['related' => ['heard_on' => '']]);
        self::assertSame(['heard_on' => [], 'played_at' => []], $emptied->get('related')->getData());

        $this->expectException(InvalidOptionsException::class);
        $this->forms()->create(ListingType::class, null, ['relations' => 'none']);
    }

    public function testWhatAGenreAddsIsDescribedAndTyped(): void
    {
        $type = $this->forms()->create(ListingType::class)->getConfig()->getType();

        foreach ([
            'fields' => [3, "The schema of the genre's own fields."],
            'categories' => ['a', "The names of the genre's categories, by identifier."],
            'opening_hours' => [1, 'Whether the listing has opening hours.'],
            'contacts' => [1, 'Whether the listing has contact cards, each public or reserved.'],
            'prices' => [1, 'Whether the listing has prices.'],
        ] as $option => [$invalid, $info]) {
            self::assertSame($info, $type->getOptionsResolver()->getInfo($option));

            try {
                $this->forms()->create(ListingType::class, null, [$option => $invalid]);
                self::fail($option);
            } catch (InvalidOptionsException $refused) {
                self::assertStringContainsString('"'.$option.'"', $refused->getMessage());
            }
        }
    }

    public function testAListingClosesOnADayThatHasCome(): void
    {
        $latest = new DateTimeImmutable('2026-12-31 02:00:00 +14:00');
        $form = $this->forms()->create(EditorsType::class, null, ['latest_closing' => $latest]);
        self::assertSame(['max' => '2026-12-31'], $form->get('closedOn')->getConfig()->getOption('attr'));
        self::assertFalse($form->get('closed')->getData());

        foreach (['2026-12-31' => 0, '2027-01-01' => 1, '2020-03-13' => 0, '' => 0] as $day => $errors) {
            $form = $this->forms()->create(EditorsType::class, null, ['latest_closing' => $latest]);
            $form->submit(['indexing' => 'listed', 'closed' => '1', 'closedOn' => $day]);
            self::assertCount($errors, $form->get('closedOn')->getErrors(), $day);
        }

        $form = $this->forms()->create(EditorsType::class);
        self::assertSame([], $form->get('closedOn')->getConfig()->getOption('attr'));
        $form->submit(['indexing' => 'listed', 'closedOn' => '2027-01-01']);
        self::assertCount(0, $form->get('closedOn')->getErrors());
    }

    public function testTheFieldsOfTheEditors(): void
    {
        $form = $this->forms()->create(EditorsType::class, null, ['editors' => ['grace'], 'indexing' => Indexing::NotIndexed]);

        self::assertSame([
            'add' => ['phil_directory.editor_to_add', false, []],
            'remove' => ['phil_directory.editors_to_remove', false, []],
            'indexing' => ['phil_directory.indexing', true, []],
            'closed' => ['phil_directory.closed', false, []],
            'closedOn' => ['phil_directory.closed_on', false, []],
        ], $this->fields($form));
        self::assertSame(Indexing::NotIndexed, $form->get('indexing')->getData());

        $view = $form->createView();
        self::assertSame([true, true, ['grace']], [$view->children['remove']->vars['multiple'], $view->children['remove']->vars['expanded'], $this->labels($view->children['remove'])]);
        self::assertSame([true, ['phil_directory.indexing_listed', 'phil_directory.indexing_not_indexed', 'phil_directory.indexing_unlisted']], [$view->children['indexing']->vars['expanded'], $this->labels($view->children['indexing'])]);

        $form->submit(['remove' => ['grace'], 'indexing' => 'listed']);
        self::assertSame(['grace'], $form->get('remove')->getData());
    }

    /**
     * @return iterable<string, array{array<string, string>, array<string, string>}>
     */
    public static function listings(): iterable
    {
        $name = "Le nom d'une fiche compte au plus 255 caractères.";
        $slug = "L'adresse d'une fiche compte au plus 255 caractères.";

        yield 'at the limit' => [['excerptTitle' => str_repeat('é', 255), 'slug' => str_repeat('a', 255)], []];
        yield 'a name too long' => [['excerptTitle' => str_repeat('é', 256), 'slug' => 'a'], ['excerptTitle' => $name]];
        yield 'a slug too long' => [['excerptTitle' => 'a', 'slug' => str_repeat('a', 256)], ['slug' => $slug]];
        yield 'both, on several lines' => [['excerptTitle' => str_repeat("a\n", 200).'a', 'slug' => str_repeat('a', 400)], ['excerptTitle' => $name, 'slug' => $slug]];
        yield 'nothing' => [[], []];
    }

    /**
     * @param array<string, string> $submitted
     * @param array<string, string> $errors
     */
    #[DataProvider('listings')]
    public function testANameAndASlugFitTheirColumns(array $submitted, array $errors): void
    {
        $form = $this->forms()->create(ListingType::class);
        $form->submit($submitted);

        self::assertSame($errors, $this->errors($form));
    }

    public function testAnEditorIsCountedInBytesAsTheModelDoes(): void
    {
        foreach ([str_repeat('é', 127).'a' => [], str_repeat('é', 128) => ['add' => 'Cet identifiant est trop long.'], '' => []] as $user => $errors) {
            $form = $this->forms()->create(EditorsType::class);
            $form->submit(['add' => $user, 'indexing' => 'listed']);

            self::assertSame($errors, $this->errors($form));
        }
    }

    public function testWithoutATranslatorTheErrorIsItsKey(): void
    {
        $error = new FormErrors()->error('phil_directory.name_too_long', ['%max%' => 255]);

        self::assertSame(['phil_directory.name_too_long', 'phil_directory.name_too_long', ['%max%' => 255]], [$error->getMessage(), $error->getMessageTemplate(), $error->getMessageParameters()]);
    }

    public function testHowFarAndFromWhichCity(): void
    {
        $attributes = ['data-phil--directory-bundle--nearby-target' => 'radius', 'data-action' => 'phil--directory-bundle--nearby#measure'];
        $alone = $this->forms()->create(NearbyType::class);
        self::assertSame(['radius' => ['phil_directory.nearby_radius', true, $attributes]], $this->fields($alone), 'No city is asked unless the site finds them.');
        self::assertSame([50, 'phil_directory'], [$alone->get('radius')->getData(), $alone->getConfig()->getOption('translation_domain')]);
        $radius = $alone->createView()->children['radius'];
        self::assertSame([['10 km', '25 km', '50 km', '100 km', '250 km'], false], [$this->labels($radius), $radius->vars['choice_translation_domain']]);

        $form = $this->forms()->create(NearbyType::class, null, ['city' => true]);
        self::assertSame(['city' => ['phil_directory.nearby_city', false, ['maxlength' => 120, 'autocomplete' => 'address-level2']], 'radius' => ['phil_directory.nearby_radius', true, $attributes]], $this->fields($form));

        $this->expectException(InvalidOptionsException::class);
        $this->forms()->create(NearbyType::class, null, ['city' => 'Laval']);
    }

    public function testWhatIsWrittenToAnotherPerson(): void
    {
        $options = $this->forms()->create(WordsType::class)->getConfig();

        self::assertSame(['phil_directory', ['rows' => 5, 'maxlength' => 2000]], [$options->getOption('translation_domain'), $options->getOption('attr')]);
    }

    public function testTheAnswerToAClaim(): void
    {
        $form = $this->forms()->create(ClaimDecisionType::class);
        self::assertSame(['phil_directory.claim_role', 'phil_directory.claim_accept', 'phil_directory.claim_reason', 'phil_directory.claim_refuse'], array_values(array_map(static fn (FormInterface $field): mixed => $field->getConfig()->getOption('label'), $form->all())));
        $role = $form->createView()->children['role'];

        self::assertSame([true, ['phil_directory.claim_role_editor', 'phil_directory.claim_role_owner']], [$role->vars['expanded'], $this->labels($role)]);
        self::assertFalse($form->get('reason')->isRequired());
        self::assertSame('phil_directory', $form->getConfig()->getOption('translation_domain'));
    }

    public function testTheAnswerToAClaimOnAListingWithAnAuthorSaysWhatBecomesOfThem(): void
    {
        $former = $this->decision()->get('former_author');
        $view = $former->createView();

        self::assertSame(['phil_directory.claim_former_author_editor', 'phil_directory.claim_former_author_removed'], $this->labels($view), 'No choice says nothing.');
        self::assertCount(2, $view->children);
        self::assertSame([true, false, null], [$view->vars['expanded'], $former->isRequired(), $former->getData()]);
        self::assertSame(['phil_directory.claim_former_author', ['%author%' => 'ada']], [$former->getConfig()->getOption('label'), $former->getConfig()->getOption('label_translation_parameters')]);

        $this->expectException(InvalidOptionsException::class);
        $this->forms()->create(ClaimDecisionType::class, null, ['author' => 1]);
    }

    /**
     * @param array<string, string> $answer
     * @param array<string, string> $errors
     */
    #[TestWith([['role' => 'editor', 'accept' => ''], []])]
    #[TestWith([['role' => 'owner', 'accept' => ''], ['former_author' => 'Choisissez.']])]
    #[TestWith([['role' => 'owner', 'former_author' => 'removed', 'accept' => ''], []])]
    #[TestWith([['role' => 'owner', 'reason' => 'Non.', 'refuse' => ''], []])]
    #[TestWith([['role' => 'owner', 'refuse' => ''], ['reason' => 'Vide.']])]
    public function testWhatAnAnswerToAClaimLacks(array $answer, array $errors): void
    {
        self::assertSame($errors, $this->errors($this->decision()->submit($answer)));
    }

    public function testWithoutAnAuthorNothingIsAskedAboutThem(): void
    {
        $form = $this->forms()->create(ClaimDecisionType::class)->submit(['role' => 'owner', 'accept' => '']);

        self::assertTrue($form->isValid());
        self::assertFalse($form->has('former_author'));
        self::assertSame([false, true], [ClaimDecisionType::refuses($form->get('refuse')), ClaimDecisionType::refuses($this->decision()->submit(['refuse' => ''])->get('refuse'))]);
    }

    /**
     * @return FormInterface<array<string, mixed>|null>
     */
    private function decision(): FormInterface
    {
        return $this->forms()->create(ClaimDecisionType::class, null, ['author' => 'ada']);
    }

    private function forms(): FormFactoryInterface
    {
        $translator = new Translator('fr');
        $translator->addLoader('array', new ArrayLoader());
        $translator->addResource('array', [
            'phil_directory.name_too_long' => "Le nom d'une fiche compte au plus %max% caractères.",
            'phil_directory.slug_too_long' => "L'adresse d'une fiche compte au plus %max% caractères.",
            'phil_directory.editor_too_long' => 'Cet identifiant est trop long.',
            'phil_directory.claim_former_author_missing' => 'Choisissez.',
            'phil_directory.words_empty' => 'Vide.',
        ], 'fr', 'phil_directory');

        return Forms::createFormFactoryBuilder()->addTypes([new ListingType($translator), new EditorsType($translator), new WordsType($translator), new ClaimDecisionType($translator)])->getFormFactory();
    }

    /**
     * @return list<mixed>
     */
    private function labels(FormView $view): array
    {
        $choices = $view->vars['choices'];
        self::assertIsArray($choices);

        return array_values(array_map(static fn (mixed $choice): mixed => $choice instanceof ChoiceView ? $choice->label : null, $choices));
    }

    /**
     * @template T
     *
     * @param FormInterface<T> $form
     *
     * @return array<string, array{mixed, bool, mixed}> the label, whether it is required and the attributes, by field
     */
    private function fields(FormInterface $form): array
    {
        $fields = [];

        foreach ($form->all() as $name => $field) {
            $fields[(string) $name] = [$field->getConfig()->getOption('label'), $field->getConfig()->getRequired(), $field->getConfig()->getOption('attr')];
        }

        return $fields;
    }

    /**
     * @template T
     *
     * @param FormInterface<T> $form
     *
     * @return array<string, string>
     */
    private function errors(FormInterface $form): array
    {
        $errors = [];

        foreach ($form->all() as $name => $field) {
            foreach ($field->getErrors(true) as $error) {
                $errors[(string) $name] = $error->getMessage();
            }
        }

        return $errors;
    }
}
