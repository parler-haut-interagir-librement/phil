<?php

declare(strict_types=1);

namespace Phil\DirectoryBundle\Tests\Functional;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Override;
use Phil\DirectoryBundle\Application\Actor;
use Phil\DirectoryBundle\Application\Directory;
use Phil\DirectoryBundle\Tests\Functional\GenreDataApp\TestKernel;
use Phil\TaxonomyBundle\Application\Taxonomy;
use Phil\TaxonomyBundle\Domain\Model\Category;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\User\InMemoryUser;

/**
 * The application whose genre has data of its own, its tables created and its time stopped on 2026-12-30.
 */
abstract class GenreDataTestCase extends WebTestCase
{
    use ClockSensitiveTrait;

    protected KernelBrowser $client;

    protected Directory $directory;

    protected EntityManagerInterface $manager;

    protected Taxonomy $taxonomy;

    /** @var array<string, Category> */
    protected array $categories = [];

    #[Override]
    protected static function getKernelClass(): string
    {
        return TestKernel::class;
    }

    #[Override]
    protected function setUp(): void
    {
        self::mockTime('2026-12-30 12:00:00 UTC');
        $this->client = self::createClient();
        $this->client->disableReboot();

        $this->manager = $this->service('doctrine.orm.entity_manager', EntityManagerInterface::class);
        $tool = new SchemaTool($this->manager);
        $metadata = $this->manager->getMetadataFactory()->getAllMetadata();
        $tool->dropSchema($metadata);
        $tool->createSchema($metadata);

        $this->directory = $this->service(Directory::class, Directory::class);
        $this->taxonomy = $this->service(Taxonomy::class, Taxonomy::class);
        $root = $this->categories['musees'] = $this->taxonomy->createCategory('musees', null, ['fr' => 'Musées']);
        $art = $this->categories['art'] = $this->taxonomy->createCategory('art', $root, ['fr' => 'Art']);
        $this->categories['peinture'] = $this->taxonomy->createCategory('peinture', $art, ['fr' => 'Peinture']);
        $this->categories['science'] = $this->taxonomy->createCategory('science', $root, ['fr' => 'Science'], 1);
        $this->categories['autre'] = $this->taxonomy->createCategory('autre', null, ['fr' => 'Autre'], 1);
    }

    protected static function admin(): Actor
    {
        return new Actor('admin', admin: true);
    }

    protected function signIn(string $user, string $role = 'ROLE_USER'): void
    {
        $this->service('security.token_storage', TokenStorage::class)->setToken(new UsernamePasswordToken(new InMemoryUser($user, null, [$role]), 'main', [$role]));
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    protected function service(string $id, string $class): object
    {
        $service = self::getContainer()->get($id);
        self::assertInstanceOf($class, $service);

        return $service;
    }
}
