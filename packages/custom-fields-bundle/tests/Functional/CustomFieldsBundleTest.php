<?php

declare(strict_types=1);

namespace Phil\CustomFieldsBundle\Tests\Functional;

use Override;
use Phil\CustomFields\Field;
use Phil\CustomFields\FieldType;
use Phil\CustomFields\Record;
use Phil\CustomFieldsBundle\Application\Schemas;
use Phil\CustomFieldsBundle\Application\ShownValue;
use Phil\CustomFieldsBundle\Infrastructure\Form\CustomFieldsType;
use Phil\CustomFieldsBundle\PhilCustomFieldsBundle;
use Phil\CustomFieldsBundle\Tests\Functional\App\TestKernel;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Contracts\Service\ResetInterface;
use Twig\Environment;

#[CoversClass(PhilCustomFieldsBundle::class)]
final class CustomFieldsBundleTest extends KernelTestCase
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

    public function testTheFormIsGroupedBySectionAndTheValuesShown(): void
    {
        $stored = ['hours' => '7.5', 'online' => true, 'topics' => ['Santé'], 'rate' => '80.00', 'certificate' => '2027-03-01'];
        $html = $this->page($this->form($stored, 'staff'), $stored, 'staff');
        $crawler = new Crawler($html);

        self::assertSame(['Budget', 'Sécurité'], $crawler->filter('fieldset legend')->each(static fn (Crawler $legend): string => $legend->text()));
        self::assertSame('80.00', $crawler->filter('fieldset input[name="course[rate]"]')->attr('value'));
        self::assertSame('2027-03-01', $crawler->filter('input[type="date"][name="course[certificate]"]')->attr('value'));
        self::assertSame('decimal', $crawler->filter('input[name="course[hours]"]')->attr('inputmode'));
        self::assertCount(0, $crawler->filter('input[name="course[cost]"]'));
        self::assertSame(['Heures de formation', 'En ligne', 'Sujets', 'Coût horaire', 'Coût', 'Certificat valide jusqu’au'], $crawler->filter('dl dt')->each(static fn (Crawler $term): string => $term->text()));
        self::assertSame(['7.5', 'Oui', 'Santé', '80.00', '600', '2027-03-01'], $crawler->filter('dl dd')->each(static fn (Crawler $value): string => $value->text()));
        self::assertSame(['Budget', 'Sécurité'], $crawler->filter('.custom-fields h3')->each(static fn (Crawler $heading): string => $heading->text()));
    }

    public function testASectionNamedByANumberKeepsItsNameAndItsValuesTogether(): void
    {
        $crawler = new Crawler($this->values('2026', null, '2026', '0', '01', '1', 'Budget'));

        self::assertSame(['2026', '0', '01', '1', 'Budget'], $crawler->filter('.custom-fields h3')->each(static fn (Crawler $heading): string => $heading->text()));
        self::assertSame([['v0', 'v2'], ['v1'], ['v3'], ['v4'], ['v5'], ['v6']], $crawler->filter('.custom-fields')->each(static fn (Crawler $group): array => $group->filter('dd')->each(static fn (Crawler $value): string => $value->text())));
        self::assertCount(0, $crawler->filter('.custom-fields')->eq(1)->filter('h3'));
    }

    public function testThePublicSeesNeitherTheInternalFieldsNorTheirValues(): void
    {
        $stored = ['hours' => '7.5', 'online' => false, 'rate' => '80.00'];
        $crawler = new Crawler($this->page($this->form($stored, 'public'), $stored, 'public'));

        self::assertCount(0, $crawler->filter('input[name="course[rate]"]'));
        self::assertSame(['Sécurité'], $crawler->filter('fieldset legend')->each(static fn (Crawler $legend): string => $legend->text()));
        self::assertSame(['7.5', 'Non'], $crawler->filter('dl dd')->each(static fn (Crawler $value): string => $value->text()));
    }

    public function testViolationsAreWordedInTheLocale(): void
    {
        $form = $this->form([], 'public');
        $form->submit(['hours' => '-2.25']);

        self::assertFalse($form->isValid());
        $crawler = new Crawler($this->page($form, [], 'public'));
        self::assertStringContainsString('Cette valeur a trop de décimales : 1 au plus.', $crawler->filter('form')->text());
    }

    public function testTheSchemasAreForgottenBetweenRequests(): void
    {
        $schemas = self::getContainer()->get(Schemas::class);
        self::assertInstanceOf(Schemas::class, $schemas);
        $course = $schemas->get('course');

        self::assertSame($course, $schemas->get('course'));
        $resetter = self::getContainer()->get('services_resetter');
        self::assertInstanceOf(ResetInterface::class, $resetter);
        $resetter->reset();
        self::assertNotSame($course, $schemas->get('course'));
    }

    public function testTheLintCommand(): void
    {
        self::assertNotNull(self::$kernel);
        $tester = new CommandTester(new Application(self::$kernel)->find('phil:custom-fields:lint'));

        self::assertSame(0, $tester->execute([]));
        self::assertStringContainsString('OK course', $tester->getDisplay());
    }

    /**
     * @param array<string, mixed> $stored
     *
     * @return FormInterface<array<string, mixed>|Record>
     */
    private function form(array $stored, string $audience): FormInterface
    {
        $forms = self::getContainer()->get('test.form.factory');
        self::assertInstanceOf(FormFactoryInterface::class, $forms);

        return $forms->createNamed('course', CustomFieldsType::class, $stored, ['schema' => 'course', 'categories' => ['safety'], 'audience' => $audience]);
    }

    /**
     * The values of one text field per section given, in order: `v0`, `v1`, and so on.
     */
    private function values(?string ...$sections): string
    {
        $twig = self::getContainer()->get('twig');
        self::assertInstanceOf(Environment::class, $twig);
        $values = [];

        foreach (array_values($sections) as $index => $section) {
            $values[] = new ShownValue(new Field('f'.$index, FieldType::Text, 'F'.$index, section: $section), 'v'.$index);
        }

        return $twig->render('@PhilCustomFields/values.html.twig', ['values' => $values]);
    }

    /**
     * @param FormInterface<array<string, mixed>|Record> $form
     * @param array<string, mixed>                       $stored
     */
    private function page(FormInterface $form, array $stored, string $audience): string
    {
        $twig = self::getContainer()->get('twig');
        self::assertInstanceOf(Environment::class, $twig);

        return $twig->render('course.html.twig', ['form' => $form->createView(), 'stored' => $stored, 'audience' => $audience, 'categories' => ['safety']]);
    }
}
