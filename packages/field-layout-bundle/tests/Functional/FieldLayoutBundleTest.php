<?php

declare(strict_types=1);

namespace Phil\FieldLayoutBundle\Tests\Functional;

use Override;
use Phil\FieldLayoutBundle\Application\Layouts;
use Phil\FieldLayoutBundle\Infrastructure\Form\FieldLayoutType;
use Phil\FieldLayoutBundle\PhilFieldLayoutBundle;
use Phil\FieldLayoutBundle\Tests\Fixtures\CourseFields;
use Phil\FieldLayoutBundle\Tests\Functional\App\TestKernel;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Contracts\Service\ResetInterface;
use Twig\Environment;

#[CoversClass(PhilFieldLayoutBundle::class)]
#[CoversClass(FieldLayoutType::class)]
final class FieldLayoutBundleTest extends KernelTestCase
{
    #[Override]
    protected static function getKernelClass(): string
    {
        return TestKernel::class;
    }

    #[Override]
    protected function setUp(): void
    {
        if (!ContainerBuilder::willBeAvailable('symfony/event-dispatcher', EventDispatcher::class, ['symfony/dependency-injection'])) {
            self::markTestSkipped('The event dispatcher is installed for development only: no kernel can boot.');
        }

        self::bootKernel();
    }

    public function testTheFormIsLaidOutInTabsAndRowsWithItsTextsTranslated(): void
    {
        $crawler = new Crawler($this->page($this->form(CourseFields::stored())));

        self::assertSame(['Général', 'Remarques'], $crawler->filter('fieldset legend')->each(static fn (Crawler $legend): string => $legend->text()));
        self::assertSame([1, 2, 1, 1], $crawler->filter('fieldset[data-field-layout-tab="general"] [data-field-layout-row]')->each(static fn (Crawler $row): int => $row->children('[data-field-layout-handle]')->count()));
        self::assertSame(['notes'], $crawler->filter('fieldset[data-field-layout-tab="notes"] [data-field-layout-handle]')->each(static fn (Crawler $cell): string => (string) $cell->attr('data-field-layout-handle')));
        self::assertSame(['4', '2', '2', '2', '4', '4'], $crawler->filter('[data-field-layout-handle]')->each(static fn (Crawler $cell): string => (string) $cell->attr('data-field-layout-width')));
        self::assertSame('Titre du cours', $crawler->filter('label[for="course_title"]')->text());
        self::assertSame('Affiché dans le catalogue.', $crawler->filter('#course_title-tip')->text());
        self::assertSame('course_title-tip', $crawler->filter('#course_title')->attr('aria-describedby'));
        self::assertSame('Réservée par le bureau.', $crawler->filter('#course_room-warning')->text());
        self::assertSame('Avant taxes.', $crawler->filter('#course_price_help')->text());
        self::assertSame('course_price_help', $crawler->filter('#course_price')->attr('aria-describedby'));
    }

    public function testNoIdIsGivenTwiceWhateverTheNames(): void
    {
        $crawler = new Crawler($this->page($this->form([], ['layout' => 'ids', 'fields' => array_fill_keys(['price', 'price_tip', 'price_warning'], TextType::class)])));
        $ids = $crawler->filter('[id]')->each(static fn (Crawler $element): string => (string) $element->attr('id'));

        self::assertSame(array_unique($ids), $ids);
        self::assertSame('input', $crawler->filter('#'.$crawler->filter('[data-field-layout-handle="price"] label')->attr('for'))->nodeName());
        self::assertSame(['course-tab-price'], $crawler->filter('fieldset')->each(static fn (Crawler $tab): string => (string) $tab->attr('id')));

        $described = $crawler->filter('#course_price')->attr('aria-describedby');
        self::assertSame('course_price-tip course_price-warning', $described);
        self::assertSame(['course_price-tip', 'course_price-warning'], array_values(array_intersect($ids, explode(' ', $described))));
    }

    public function testTheBrowserGetsTheStepsWithTheContextWrittenIn(): void
    {
        $form = new Crawler($this->page($this->form(CourseFields::stored())))->filter('form');

        self::assertSame('phil--field-layout-bundle--lock phil--form-logic--logic', $form->attr('data-controller'));
        self::assertSame([
            ['field' => 'room', 'when' => ['!' => [['var' => 'online']]]],
            ['compute' => '@editable:price', 'type' => 'boolean', 'value' => ['!!' => [false]]],
        ], json_decode((string) $form->attr('data-phil--form-logic--logic-steps-value'), true, 512, \JSON_THROW_ON_ERROR));
    }

    public function testAReadOnlyPlacementIsRenderedLockedAndAHiddenOneHidden(): void
    {
        $crawler = new Crawler($this->page($this->form(['online' => true] + CourseFields::stored())));

        self::assertSame('readonly', $crawler->filter('#course_price')->attr('readonly'));
        self::assertSame('true', $crawler->filter('#course_price')->attr('aria-readonly'));
        self::assertSame('read_only', $crawler->filter('[data-field-layout-handle="price"]')->attr('data-field-layout-state'));
        self::assertNotNull($crawler->filter('[data-field-layout-handle="room"]')->attr('hidden'));
        self::assertNull($crawler->filter('[data-field-layout-handle="title"]')->attr('hidden'));
        self::assertNull($crawler->filter('#course_title')->attr('readonly'));
    }

    public function testTheServerJudgesTheSubmissionWhateverTheBrowserSent(): void
    {
        $form = $this->form(CourseFields::stored());
        // The room is hidden once online, and left empty by a browser that ignored the condition; the price is not
        // editable without the permission; the topics are all unchecked.
        $form->submit(['title' => 'CPR', 'online' => '1', 'room' => '', 'price' => '0', 'notes' => 'Bring water']);

        self::assertTrue($form->isValid(), (string) $form->getErrors(true));
        self::assertSame(['title' => 'CPR', 'online' => true, 'room' => 'B-12', 'price' => '80', 'topics' => [], 'notes' => 'Bring water', 'kept' => 'outside the layout'], $form->getData());
    }

    public function testAHiddenPlacementIsNotValidatedEvenEmpty(): void
    {
        $form = $this->form(['room' => null] + CourseFields::stored());
        $form->submit(['title' => 'CPR', 'online' => '1']);

        self::assertTrue($form->isValid(), (string) $form->getErrors(true));
        self::assertNull($form->getData()['room']);
    }

    public function testAShownPlacementIsValidated(): void
    {
        $form = $this->form(CourseFields::stored());
        $form->submit(['title' => 'CPR', 'room' => '', 'notes' => '']);

        self::assertFalse($form->isValid());
        self::assertCount(1, $form->get('room')->getErrors());
        self::assertFalse($form->get('online')->getData());
    }

    public function testAKeptPlacementIsRenderedAgainAsTheApplicationBuiltIt(): void
    {
        $form = $this->form(CourseFields::stored());
        $form->submit(['title' => '', 'online' => '1', 'price' => '0']);

        $crawler = new Crawler($this->page($form));

        self::assertFalse($form->isValid());
        self::assertNull($crawler->filter('#course_room')->attr('disabled'));
        self::assertSame('B-12', $crawler->filter('#course_room')->attr('value'));
        self::assertNotNull($crawler->filter('[data-field-layout-handle="room"]')->attr('hidden'));
        self::assertSame('80', $crawler->filter('#course_price')->attr('value'));
        self::assertSame('readonly', $crawler->filter('#course_price')->attr('readonly'));
    }

    public function testTheContextOptionComesBeforeThePermissions(): void
    {
        $form = $this->form(CourseFields::stored(), ['context' => ['is_staff' => true]]);
        $form->submit(['title' => 'CPR', 'room' => 'B-14', 'price' => '95']);

        self::assertTrue($form->isValid());
        self::assertSame('95', $form->getData()['price']);
    }

    public function testTheLayoutsOfAJsonFileAndOfAClass(): void
    {
        $session = self::getContainer()->get('test.form.factory');
        self::assertInstanceOf(FormFactoryInterface::class, $session);
        $form = $session->createNamed('session', FieldLayoutType::class, ['starts' => 'Monday'], ['layout' => 'session', 'fields' => ['starts' => TextType::class, 'ends' => TextType::class]]);
        self::assertSame(['starts', 'ends'], array_keys($form->all()));

        $learner = $session->createNamed('learner', FieldLayoutType::class, ['employer' => 'Stored'], ['layout' => 'learner', 'fields' => ['name' => TextType::class, 'employer' => TextType::class]]);
        $learner->submit(['name' => 'Ada', 'employer' => 'Changed']);
        self::assertSame(['employer' => 'Stored', 'name' => 'Ada'], $learner->getData());
    }

    public function testTheLayoutsAreForgottenBetweenRequests(): void
    {
        $layouts = self::getContainer()->get(Layouts::class);
        self::assertInstanceOf(Layouts::class, $layouts);
        $first = $layouts->get('course');

        self::assertSame($first, $layouts->get('course'));
        $resetter = self::getContainer()->get('services_resetter');
        self::assertInstanceOf(ResetInterface::class, $resetter);
        $resetter->reset();
        self::assertNotSame($first, $layouts->get('course'));
    }

    public function testTheLintCommandChecksEveryLayout(): void
    {
        $kernel = self::$kernel;
        self::assertNotNull($kernel);
        $tester = new CommandTester(new Application($kernel)->find('phil:field-layout:lint'));

        self::assertSame(0, $tester->execute([]));
        self::assertStringContainsString('4 layouts checked.', $tester->getDisplay());

        self::assertSame(1, $tester->execute(['names' => ['course', 'missing']]));
        self::assertStringContainsString('No source gives the layout "missing".', $tester->getDisplay());
        self::assertStringContainsString('1 of 2 layouts are refused.', $tester->getDisplay());
    }

    /**
     * @param array<string, mixed> $stored
     * @param array<string, mixed> $options
     *
     * @return FormInterface<array<string, mixed>>
     */
    private function form(array $stored, array $options = []): FormInterface
    {
        $factory = self::getContainer()->get('test.form.factory');
        self::assertInstanceOf(FormFactoryInterface::class, $factory);

        /** @var FormInterface<array<string, mixed>> */
        return $factory->createNamed('course', FieldLayoutType::class, $stored, $options + ['layout' => 'course', 'fields' => CourseFields::fields()]);
    }

    /**
     * @param FormInterface<array<string, mixed>> $form
     */
    private function page(FormInterface $form): string
    {
        $twig = self::getContainer()->get('twig');
        self::assertInstanceOf(Environment::class, $twig);

        return $twig->createTemplate('{{ form(form) }}')->render(['form' => $form->createView()]);
    }
}
