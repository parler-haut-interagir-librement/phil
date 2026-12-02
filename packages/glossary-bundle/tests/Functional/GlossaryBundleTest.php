<?php

declare(strict_types=1);

namespace Phil\GlossaryBundle\Tests\Functional;

use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Override;
use Phil\GlossaryBundle\Application\Glossary;
use Phil\GlossaryBundle\Application\Terms;
use Phil\GlossaryBundle\Domain\Model\Term;
use Phil\GlossaryBundle\Domain\ValueObject\GlossaryEntry;
use Phil\GlossaryBundle\Domain\ValueObject\GlossaryScope;
use Phil\GlossaryBundle\Infrastructure\Console\AuditCommand;
use Phil\GlossaryBundle\Infrastructure\Doctrine\ForgetChangedTerms;
use Phil\GlossaryBundle\PhilGlossaryBundle;
use Phil\GlossaryBundle\Tests\Functional\App\TestKernel;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Clock;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\HttpFoundation\Request;

#[CoversClass(PhilGlossaryBundle::class)]
#[CoversClass(ForgetChangedTerms::class)]
final class GlossaryBundleTest extends KernelTestCase
{
    #[Override]
    protected static function getKernelClass(): string
    {
        return TestKernel::class;
    }

    protected function tearDown(): void
    {
        Clock::set(new NativeClock());
        parent::tearDown();
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    private function service(string $class): object
    {
        $service = self::getContainer()->get($class);
        self::assertInstanceOf($class, $service);

        return $service;
    }

    private function schema(): EntityManagerInterface
    {
        $entityManager = self::getContainer()->get('doctrine.orm.entity_manager');
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);
        new SchemaTool($entityManager)->createSchema($entityManager->getMetadataFactory()->getAllMetadata());

        return $entityManager;
    }

    private function define(): void
    {
        $terms = $this->service(Terms::class);
        $terms->define(GlossaryScope::of('default', 'en'), GlossaryEntry::create(null, 'ISBN', 'The identifier of a book.', expansion: 'International Standard Book Number'));
        $terms->define(GlossaryScope::of('default', 'en'), GlossaryEntry::create(null, 'ISBN-13', 'The thirteen-digit format of the ISBN.'));
        $terms->define(GlossaryScope::of('default', 'fr'), GlossaryEntry::create(null, 'ISBN', 'L’identifiant d’un livre.'));
    }

    public function testTheTermsLinkToTheGlossaryPageInTheirLanguage(): void
    {
        $kernel = self::bootKernel();
        Clock::set(new MockClock('2026-12-01 10:00:00 UTC'));
        $entityManager = $this->schema();
        $this->define();

        self::assertSame('app_glossary_term', $entityManager->getClassMetadata(Term::class)->getTableName());
        self::assertEquals(new DateTimeImmutable('2026-12-01 10:00:00 UTC'), $this->service(Terms::class)->define(GlossaryScope::of('default', 'fr'), GlossaryEntry::create(null, 'Livre', 'Des pages.'))->updatedAt());

        $response = $kernel->handle(Request::create('/en/article'));
        self::assertSame(200, $response->getStatusCode());
        self::assertSame(
            '<article>Check the <a class="glossary-term" href="/en/glossary#isbn-13" data-glossary-term="isbn-13">ISBN-13</a> before the <a class="glossary-term" href="/en/glossary#isbn" data-glossary-term="isbn"><abbr title="International Standard Book Number">ISBN</abbr></a>.</article>',
            $response->getContent(),
        );

        self::assertSame(
            '<article>Check the <a class="glossary-term" href="/fr/glossary#isbn" data-glossary-term="isbn">ISBN</a>-13 before the ISBN.</article>',
            $kernel->handle(Request::create('/fr/article'))->getContent(),
        );

        $page = (string) $kernel->handle(Request::create('/en/glossary'))->getContent();
        self::assertStringContainsString('<dt id="isbn-13">', $page);
        self::assertStringContainsString('format of the <a class="glossary-term" href="/en/glossary#isbn"', $page);
        self::assertStringContainsString('"@id":"/en/glossary#isbn"', $page);
        self::assertStringContainsString('"inLanguage":"en"', $page);
    }

    public function testAChangeThroughDoctrineIsSeenAtOnce(): void
    {
        self::bootKernel();
        $entityManager = $this->schema();
        $this->define();
        $glossary = $this->service(Glossary::class);
        $scope = GlossaryScope::of('default', 'en');
        self::assertCount(2, $glossary->entries($scope));

        $term = $entityManager->getRepository(Term::class)->findOneBy(['slug' => 'isbn-13']);
        self::assertInstanceOf(Term::class, $term);
        $term->revise(GlossaryEntry::create(null, 'ISBN-13', 'Thirteen digits.'), new DateTimeImmutable());
        $entityManager->flush();
        self::assertSame('Thirteen digits.', $glossary->entry($scope, 'isbn-13')?->definition);

        $entityManager->persist(new Term($scope, GlossaryEntry::create(null, 'ISSN', 'A serial.'), new DateTimeImmutable()));
        $entityManager->flush();
        self::assertCount(3, $glossary->entries($scope));

        $entityManager->remove($term);
        $entityManager->flush();
        self::assertNull($glossary->entry($scope, 'isbn-13'));
    }

    public function testTheAuditCommand(): void
    {
        $kernel = self::bootKernel();
        $this->schema();
        $this->define();

        $tester = new CommandTester(new Application($kernel)->find(AuditCommand::NAME));
        self::assertSame(0, $tester->execute(['locale' => 'en']));
        self::assertStringContainsString('The 2 terms of "default.en"', $tester->getDisplay());
    }
}
