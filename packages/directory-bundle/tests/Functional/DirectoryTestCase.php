<?php

declare(strict_types=1);

namespace Phil\DirectoryBundle\Tests\Functional;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Override;
use Phil\ContentBundle\Domain\ValueObject\ContentReference;
use Phil\DirectoryBundle\Application\Actor;
use Phil\DirectoryBundle\Application\Directory;
use Phil\DirectoryBundle\Tests\Functional\App\TestKernel;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpKernel\KernelInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\User\InMemoryUser;

/**
 * The application of `App`, with an empty database before each test.
 */
abstract class DirectoryTestCase extends WebTestCase
{
    protected KernelBrowser $client;

    protected Directory $directory;

    protected EntityManagerInterface $manager;

    #[Override]
    protected static function getKernelClass(): string
    {
        return TestKernel::class;
    }

    #[Override]
    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->client->disableReboot();

        $this->manager = $this->get('doctrine.orm.entity_manager', EntityManagerInterface::class);
        $this->directory = $this->get(Directory::class, Directory::class);
        $tool = new SchemaTool($this->manager);
        $metadata = $this->manager->getMetadataFactory()->getAllMetadata();
        $tool->dropSchema($metadata);
        $tool->createSchema($metadata);
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    protected function get(string $id, string $class): object
    {
        $kernel = self::$kernel;
        self::assertInstanceOf(KernelInterface::class, $kernel);
        $service = $kernel->getContainer()->get($id);
        self::assertInstanceOf($class, $service);

        return $service;
    }

    protected function signIn(?string $user, string $role = 'ROLE_USER'): void
    {
        $this->get('security.token_storage', TokenStorageInterface::class)
            ->setToken(null === $user ? null : new UsernamePasswordToken(new InMemoryUser($user, null, [$role]), 'main', [$role]));
    }

    /**
     * @param array<string, mixed> $data
     */
    protected function published(string $author, string $slug, array $data = [], string $genre = 'podcast'): ContentReference
    {
        $reference = $this->directory->create($genre, 'fr', $data + ['excerptTitle' => ucfirst($slug), 'slug' => $slug], new Actor($author));
        $this->directory->publish($reference, 'fr', new Actor('admin', admin: true));

        return $reference;
    }

    /**
     * @return list<string>
     */
    protected function texts(string $selector): array
    {
        return $this->client->getCrawler()->filter($selector)->each(static fn (Crawler $node): string => $node->text());
    }
}
