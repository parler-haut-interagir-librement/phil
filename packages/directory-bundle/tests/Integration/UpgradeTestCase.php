<?php

declare(strict_types=1);

namespace Phil\DirectoryBundle\Tests\Integration;

use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\ParameterType;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Override;
use Phil\ContentBundle\Domain\ValueObject\ContentReference;
use Phil\DirectoryBundle\Application\Actor;
use Phil\DirectoryBundle\Application\Claim\Claims;
use Phil\DirectoryBundle\Application\Directory;
use Phil\DirectoryBundle\Domain\Model\Listing;
use Phil\DirectoryBundle\Tests\Fixture\ServerDatabase;
use Phil\DirectoryBundle\Tests\Functional\App\TestKernel;
use Phil\IndexingConsent\Indexing;
use PHPUnit\Framework\TestCase;

/**
 * The tables of 0.4.2, with the listings its own code wrote in them (`tests/Fixture/listings-0.4.*.sql`), brought to this
 * version by the statements `doc/installation.md` gives: the ORM then asks for nothing more, and the directory reads,
 * changes and publishes what was there.
 */
abstract class UpgradeTestCase extends TestCase
{
    private TestKernel $kernel;

    private EntityManagerInterface $manager;

    abstract protected function variable(): string;

    abstract protected function platform(): string;

    /**
     * The comment above the statements of the platform in the documentation.
     */
    abstract protected function heading(): string;

    #[Override]
    protected function setUp(): void
    {
        $this->kernel = new TestKernel('test', true, ServerDatabase::fresh($this->variable(), 'upgrade'));
        $this->kernel->boot();

        $manager = $this->kernel->getContainer()->get('doctrine.orm.entity_manager');
        self::assertInstanceOf(EntityManagerInterface::class, $manager);
        $this->manager = $manager;

        $metadata = $manager->getMetadataFactory()->getAllMetadata();
        new SchemaTool($manager)->createSchema($metadata);
        $connection = $manager->getConnection();
        $connection->executeStatement('DROP TABLE phil_directory_listing_dimension');
        $connection->executeStatement('DROP TABLE phil_directory_listing');
        $connection->executeStatement('DROP TABLE phil_directory_claim');

        foreach ($this->statements($this->read(\dirname(__DIR__).'/Fixture/listings-0.4.'.$this->platform().'.sql')) as $statement) {
            $connection->executeStatement($statement);
        }
    }

    #[Override]
    protected function tearDown(): void
    {
        if (isset($this->kernel)) {
            $this->manager->getConnection()->close();
            $this->kernel->shutdown();
            // The error handler the kernel registered at its boot.
            restore_exception_handler();
        }
    }

    public function testTheDocumentedStatementsBringTheTablesOf04ToThisVersion(): void
    {
        self::assertNotSame([], $this->missing());

        $this->upgrade();

        self::assertSame([], $this->missing());
    }

    public function testTheListingsOf04AreReadChangedAndPublished(): void
    {
        $this->upgrade();
        $directory = $this->kernel->getContainer()->get(Directory::class);
        self::assertInstanceOf(Directory::class, $directory);
        $admin = new Actor('admin', admin: true);

        $site = $directory->find('larp_site', 'le-bois', 'fr');
        self::assertNotNull($site);
        self::assertSame(['Le Bois', '45.5,-73.6'], [$site->data['excerptTitle'], $site->data['location']]);
        self::assertSame([false, null, null], [$site->listing->isClosed(), $site->listing->closedOn(), $site->listing->createdAt()]);
        self::assertSame([[], [], null], [$site->data['fields'], $site->data['categories'], $site->data['openingHours']]);
        self::assertSame([[], []], [$site->data['contacts'], $site->data['prices']]);
        self::assertSame(Indexing::Listed, $site->listing->indexing(), 'Who found a listing still does.');
        self::assertSame('Un brouillon', $directory->draft($site->reference, 'fr')['excerptDescription']);
        self::assertCount(1, $directory->published('larp_site', 'fr', withClosed: false), 'What was listed still is.');
        self::assertCount(0, $directory->published('podcast', 'fr'), 'What was not published is not.');

        [$larps] = $directory->related($site->reference, 'fr');
        $larp = $larps->listings[0]->reference;
        self::assertSame([['grace'], Indexing::NotIndexed], [$directory->listing($larp)->editors(), $directory->listing($larp)->indexing()]);

        $directory->close($site->reference, null, $admin);
        $directory->edit($site->reference, 'fr', ['contacts' => [['card' => ['name' => 'Ada'], 'public' => true], ['card' => ['name' => 'Grace'], 'account' => 'grace']]], $admin);

        $this->manager->clear();

        self::assertTrue($this->listing($directory, $site->reference)->isClosed());
        self::assertSame('Un brouillon', $directory->find('larp_site', 'le-bois', 'fr')?->data['excerptDescription']);
        self::assertCount(2, $directory->history($site->reference, 'fr'));
        self::assertCount(2, (array) $directory->draft($site->reference, 'fr')['contacts']);
        self::assertCount(1, (array) $directory->find('larp_site', 'le-bois', 'fr')->data['contacts']);
    }

    /**
     * The unique index holds one claim that waits per person, and lets those answered be as many as they are.
     */
    public function testAPersonClaimsAgainAndTheProofsOfTheAnsweredClaimsGo(): void
    {
        $this->upgrade();
        $container = $this->kernel->getContainer();
        $directory = $container->get(Directory::class);
        $claims = $container->get(Claims::class);
        self::assertInstanceOf(Directory::class, $directory);
        self::assertInstanceOf(Claims::class, $claims);
        $admin = new Actor('admin', admin: true);
        $listing = $directory->create('podcast', 'fr', ['excerptTitle' => 'Zebre', 'slug' => 'zebre'], new Actor('ada'));
        $directory->publish($listing, 'fr', $admin);

        foreach (['Une', 'Deux'] as $proof) {
            $claims->ask($listing, 'fr', $proof, new Actor('grace'));
            $claims->refuse($claims->waiting('podcast')[0]->id(), 'Non.', $admin);
        }

        $claims->ask($listing, 'fr', 'Trois', new Actor('grace'));
        self::assertSame('Trois', $claims->of($listing, new Actor('grace'))?->proof());
        self::assertCount(2, $claims->answered('podcast'));
        self::assertSame(0, $claims->forgetAnswered());

        $connection = $this->manager->getConnection();
        $connection->executeStatement("UPDATE phil_directory_claim SET decided_at = '2020-01-01 00:00:00' WHERE proof = 'Une'");
        self::assertSame(1, $claims->forgetAnswered());
        self::assertSame(['Deux', 'Trois'], $connection->fetchFirstColumn('SELECT proof FROM phil_directory_claim WHERE proof IS NOT NULL ORDER BY proof'));

        $this->expectException(UniqueConstraintViolationException::class);
        $connection->executeStatement('UPDATE phil_directory_claim SET waiting = ?', [true], [ParameterType::BOOLEAN]);
    }

    private function listing(Directory $directory, ContentReference $reference): Listing
    {
        return $directory->listing($reference);
    }

    /**
     * What the ORM would still change in the tables of the directory: what `doctrine:migrations:diff` writes.
     *
     * @return list<string>
     */
    private function missing(): array
    {
        $statements = new SchemaTool($this->manager)->getUpdateSchemaSql($this->manager->getMetadataFactory()->getAllMetadata());

        return array_values(array_filter($statements, static fn (string $statement): bool => str_contains($statement, 'phil_directory_')));
    }

    private function upgrade(): void
    {
        $guide = $this->read(\dirname(__DIR__, 2).'/doc/installation.md');
        self::assertSame(1, preg_match('/#### Upgrading from 0\.4\n.*?-- '.$this->heading().'\n(.*?)(?:\n-- |```)/s', $guide, $match));

        foreach ($this->statements($match[1]) as $statement) {
            $this->manager->getConnection()->executeStatement($statement);
        }
    }

    /**
     * @return list<string>
     */
    private function statements(string $sql): array
    {
        return array_values(array_filter(array_map(trim(...), explode(";\n", $sql."\n")), static fn (string $statement): bool => '' !== $statement));
    }

    private function read(string $file): string
    {
        $content = file_get_contents($file);
        self::assertIsString($content);

        return $content;
    }
}
