<?php

declare(strict_types=1);

namespace Phil\RulesBundle\Tests\Functional;

use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Override;
use Phil\RulesBundle\Application\RuleBook;
use Phil\RulesBundle\Application\RuleScopes;
use Phil\RulesBundle\Domain\Contract\NamedRuleRepositoryInterface;
use Phil\RulesBundle\Domain\Event\RuleDefined;
use Phil\RulesBundle\Domain\Event\RuleRemoved;
use Phil\RulesBundle\Domain\Exception\StaleRule;
use Phil\RulesBundle\Domain\Model\NamedRule;
use Phil\RulesBundle\Infrastructure\Doctrine\DoctrineNamedRuleRepository;
use Phil\RulesBundle\Infrastructure\Security\RuleVoter;
use Phil\RulesBundle\PhilRulesBundle;
use Phil\RulesBundle\Tests\Fixtures\Rules;
use Phil\RulesBundle\Tests\Functional\App\RecordedEvents;
use Phil\RulesBundle\Tests\Functional\App\TestKernel;
use PHPUnit\Framework\Attributes\CoversClass;
use stdClass;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\User\InMemoryUser;

/**
 * The bundle in an application: the scopes and their types, the rules stored with Doctrine against their revision, the
 * events, the facts of an autoconfigured provider, the attribute `rule:<name>` and the commands.
 */
#[CoversClass(PhilRulesBundle::class)]
#[CoversClass(DoctrineNamedRuleRepository::class)]
#[CoversClass(RuleVoter::class)]
#[CoversClass(RuleBook::class)]
final class NamedRulesTest extends KernelTestCase
{
    private EntityManagerInterface $entityManager;

    #[Override]
    protected static function getKernelClass(): string
    {
        return TestKernel::class;
    }

    #[Override]
    protected function setUp(): void
    {
        self::bootKernel();
        $entityManager = self::getContainer()->get('doctrine.orm.entity_manager');
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);
        $this->entityManager = $entityManager;
        new SchemaTool($entityManager)->createSchema([$entityManager->getClassMetadata(NamedRule::class)]);
    }

    public function testEachScopeAcceptsItsTypes(): void
    {
        $scopes = self::getContainer()->get(RuleScopes::class);
        self::assertInstanceOf(RuleScopes::class, $scopes);

        self::assertSame(['commerce.price', 'course.access'], $scopes->names());
        self::assertTrue($scopes->types('course.access')->has('lesson.completed'));
        self::assertFalse($scopes->types('course.access')->has('cart.total'));
        self::assertTrue($scopes->types('commerce.price')->has('cart.total'));
        self::assertTrue($scopes->types('commerce.price')->has('fact.equals'));
    }

    public function testARuleIsStoredRevisedAndRemoved(): void
    {
        $book = $this->book();
        $revision = $book->define('intro', 'course.access', Rules::PREREQUISITES, 'Intro first')->revision();

        $this->entityManager->clear();

        $stored = $this->store()->get('intro');
        self::assertInstanceOf(NamedRule::class, $stored);
        self::assertSame($revision, $stored->revision());
        self::assertSame('Intro first', $stored->label());
        self::assertSame('2026-11-28 10:00:00', $stored->updatedAt()->format('Y-m-d H:i:s'));
        $first = $stored->fingerprint();

        $revised = $book->define('intro', 'course.access', Rules::STUDENTS, 'Students', $revision);
        self::assertSame($revision + 1, $revised->revision());
        $this->entityManager->clear();
        $book->reset();
        self::assertSame(['fact.equals'], $book->rule('intro')->typeNames());

        $book->remove('intro', $revision + 1);
        self::assertNull($this->store()->get('intro'));

        $events = self::getContainer()->get(RecordedEvents::class);
        self::assertInstanceOf(RecordedEvents::class, $events);
        self::assertEquals([
            new RuleDefined('intro', 'course.access', $revision, $first),
            new RuleDefined('intro', 'course.access', $revision + 1, $revised->fingerprint()),
            new RuleRemoved('intro', 'course.access', $revision + 1),
        ], $events->events);
    }

    public function testARuleDefinedAgainIsNotTheOneAnOlderFormRead(): void
    {
        $book = $this->book();
        $read = $book->define('intro', 'course.access', Rules::PREREQUISITES)->revision();
        $this->entityManager->clear();
        $book->remove('intro', $read);
        $this->entityManager->clear();
        $book->define('intro', 'course.access', Rules::STUDENTS);
        $this->entityManager->clear();

        foreach ([
            static fn (): mixed => $book->define('intro', 'course.access', Rules::PREREQUISITES, expectedRevision: $read),
            static function () use ($book, $read): void {
                $book->remove('intro', $read);
            },
        ] as $change) {
            try {
                $change();
                self::fail('The change made on the removed rule was accepted.');
            } catch (StaleRule) {
                $this->entityManager->clear();
                self::assertSame(Rules::STUDENTS, $this->store()->get('intro')?->definition());
            }
        }
    }

    public function testARuleJustDefinedIsRevisedInTheSameRequest(): void
    {
        $book = $this->book();
        $first = $book->define('intro', 'course.access', Rules::PREREQUISITES)->revision();

        self::assertSame($first + 1, $book->define('intro', 'course.access', Rules::STUDENTS, expectedRevision: $first)->revision());

        $this->entityManager->clear();
        self::assertSame($first + 1, $this->store()->get('intro')?->revision());
    }

    public function testASaveOnAnOlderRevisionIsRefused(): void
    {
        $this->book()->define('intro', 'course.access', Rules::PREREQUISITES);
        $rule = $this->store()->get('intro');
        self::assertInstanceOf(NamedRule::class, $rule);
        $this->entityManager->getConnection()->executeStatement('UPDATE phil_rules_named_rule SET revision = revision + 1 WHERE name = ?', ['intro']);
        $rule->revise('Changed', $rule->definition(), $rule->fingerprint(), new DateTimeImmutable());

        $this->expectException(StaleRule::class);
        $this->expectExceptionMessageIsOrContains('The rule "intro" was changed by another request');

        $this->store()->save($rule);
    }

    public function testARemovalOnAnOlderRevisionIsRefused(): void
    {
        $this->book()->define('intro', 'course.access', Rules::PREREQUISITES);
        $rule = $this->store()->get('intro');
        self::assertInstanceOf(NamedRule::class, $rule);
        $this->entityManager->getConnection()->executeStatement('UPDATE phil_rules_named_rule SET revision = revision + 1 WHERE name = ?', ['intro']);

        try {
            $this->store()->remove($rule);
            self::fail('The rule was removed.');
        } catch (StaleRule) {
            $this->entityManager->clear();
            self::assertNotNull($this->store()->get('intro'));
        }
    }

    public function testAnAddUnderATakenNameIsRefused(): void
    {
        $this->book()->define('intro', 'course.access', Rules::PREREQUISITES);
        $this->entityManager->clear();

        $this->expectException(StaleRule::class);

        $this->store()->add(NamedRule::define('intro', 'course.access', null, Rules::STUDENTS, 'x', new DateTimeImmutable()));
    }

    public function testThePagesOfTheStore(): void
    {
        $book = $this->book();

        foreach (['c', 'a', 'd', 'b'] as $name) {
            $book->define($name, 'course.access', Rules::STUDENTS);
        }

        $book->define('e', 'commerce.price', Rules::STUDENTS);
        $names = static fn (array $rules): array => array_map(static fn (NamedRule $rule): string => $rule->name, $rules);

        self::assertSame(['a', 'b', 'c', 'd', 'e'], $names($this->store()->page()));
        self::assertSame(['a', 'b'], $names($this->store()->page(limit: 2)));
        self::assertSame(['c', 'd', 'e'], $names($this->store()->page(after: 'b')));
        self::assertSame(['c', 'd'], $names($this->store()->page('course.access', 'b')));
        self::assertSame(['e'], $names($this->store()->page('commerce.price')));
        self::assertSame(['a'], $names($this->store()->page(limit: 0)));
        self::assertCount(5, $this->store()->page(limit: 5000));
    }

    public function testTheAttributeOfARule(): void
    {
        $this->book()->define('course/intro-prerequisites', 'course.access', Rules::PREREQUISITES);

        self::assertFalse($this->granted(null, 'rule:course/intro-prerequisites'));
        self::assertFalse($this->granted('bob', 'rule:course/intro-prerequisites'));
        self::assertTrue($this->granted('ada', 'rule:course/intro-prerequisites'));
        self::assertFalse($this->granted('ada', 'rule:missing'));
    }

    public function testTheCommandsAreRegistered(): void
    {
        $kernel = self::$kernel;
        self::assertNotNull($kernel);
        $application = new \Symfony\Bundle\FrameworkBundle\Console\Application($kernel);
        $this->book()->define('intro', 'course.access', Rules::PREREQUISITES);

        $list = new CommandTester($application->find('phil:rules:list'));
        self::assertSame(Command::SUCCESS, $list->execute([]));
        self::assertStringContainsString('intro', $list->getDisplay());

        $types = new CommandTester($application->find('phil:rules:types'));
        self::assertSame(Command::SUCCESS, $types->execute(['--scope' => 'commerce.price']));
        self::assertStringContainsString('cart.total', $types->getDisplay());

        self::assertTrue($application->has('phil:rules:lint'));
        self::assertInstanceOf(Application::class, $application);
    }

    private function granted(?string $user, string $attribute): bool
    {
        $tokens = self::getContainer()->get('security.token_storage');
        self::assertInstanceOf(TokenStorageInterface::class, $tokens);
        $tokens->setToken(null === $user ? null : new UsernamePasswordToken(new InMemoryUser($user, null, ['ROLE_USER']), 'main', ['ROLE_USER']));
        $checker = self::getContainer()->get('security.authorization_checker');
        self::assertInstanceOf(AuthorizationCheckerInterface::class, $checker);

        return $checker->isGranted($attribute, new stdClass());
    }

    private function book(): RuleBook
    {
        $book = self::getContainer()->get(RuleBook::class);
        self::assertInstanceOf(RuleBook::class, $book);

        return $book;
    }

    private function store(): NamedRuleRepositoryInterface
    {
        $store = self::getContainer()->get(NamedRuleRepositoryInterface::class);
        self::assertInstanceOf(NamedRuleRepositoryInterface::class, $store);

        return $store;
    }
}
