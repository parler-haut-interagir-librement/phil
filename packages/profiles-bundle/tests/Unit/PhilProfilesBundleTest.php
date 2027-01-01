<?php

declare(strict_types=1);

namespace Phil\ProfilesBundle\Tests\Unit;

use Phil\ProfilesBundle\Application\Contract\LinkCheckerInterface;
use Phil\ProfilesBundle\Application\Contract\ProfileAccessInterface;
use Phil\ProfilesBundle\Application\LinkVerifier;
use Phil\ProfilesBundle\Application\ProfilePages;
use Phil\ProfilesBundle\Application\Profiles;
use Phil\ProfilesBundle\Domain\Contract\ProfileRepositoryInterface;
use Phil\ProfilesBundle\Domain\Enum\Audience;
use Phil\ProfilesBundle\Domain\Enum\FieldType;
use Phil\ProfilesBundle\Domain\ValueObject\FieldDefinition;
use Phil\ProfilesBundle\Domain\ValueObject\FieldDefinitions;
use Phil\ProfilesBundle\Domain\ValueObject\Viewer;
use Phil\ProfilesBundle\Infrastructure\Access\OpenProfileAccess;
use Phil\ProfilesBundle\Infrastructure\Access\UserBlocksProfileAccess;
use Phil\ProfilesBundle\Infrastructure\Doctrine\BinaryKeysListener;
use Phil\ProfilesBundle\Infrastructure\Doctrine\DoctrineProfileRepository;
use Phil\ProfilesBundle\Infrastructure\Http\HttpLinkChecker;
use Phil\ProfilesBundle\Infrastructure\Memory\InMemoryProfileRepository;
use Phil\ProfilesBundle\Infrastructure\Privacy\ProfilesPrivacy;
use Phil\ProfilesBundle\PhilProfilesBundle;
use Phil\ProfilesBundle\Tests\Unit\Fixture\FakeChecker;
use Phil\ProfilesBundle\Tests\Unit\Fixture\RecordingDispatcher;
use Phil\Url\Url;
use Phil\UserBlocks\InMemoryUserBlocksStore;
use Phil\UserBlocks\UserBlocks;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Extension\ExtensionInterface;
use Symfony\Component\DependencyInjection\Extension\PrependExtensionInterface;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\NoPrivateNetworkHttpClient;

#[CoversClass(PhilProfilesBundle::class)]
final class PhilProfilesBundleTest extends TestCase
{
    public function testTheConfigurationIsEnabledByDefault(): void
    {
        self::assertTrue($this->load([])->getParameter('phil_profiles.enabled'));
    }

    public function testTheConfigurationCanBeDisabled(): void
    {
        $container = $this->load([['enabled' => false]]);

        self::assertFalse($container->getParameter('phil_profiles.enabled'));
        self::assertFalse($container->hasDefinition(Profiles::class));
        self::assertFalse($container->hasAlias(ProfileRepositoryInterface::class));
    }

    public function testTheAlias(): void
    {
        self::assertSame('phil_profiles', $this->extension()->getAlias());
    }

    public function testDoctrineByDefault(): void
    {
        $container = $this->load([]);

        self::assertSame(DoctrineProfileRepository::class, (string) $container->getAlias(ProfileRepositoryInterface::class));
        self::assertEquals([new Reference('doctrine.orm.default_entity_manager')], $container->getDefinition(DoctrineProfileRepository::class)->getArguments());
        self::assertTrue($container->getAlias(ProfileRepositoryInterface::class)->isPublic());
        self::assertFalse($container->hasDefinition(InMemoryProfileRepository::class));
        self::assertSame(['doctrine.event_listener' => [['event' => 'loadClassMetadata']]], $container->getDefinition(BinaryKeysListener::class)->getTags());
    }

    public function testAnotherEntityManager(): void
    {
        $container = $this->load([['entity_manager' => 'community']]);

        self::assertEquals([new Reference('doctrine.orm.community_entity_manager')], $container->getDefinition(DoctrineProfileRepository::class)->getArguments());
    }

    public function testMemory(): void
    {
        $container = $this->load([['store' => 'memory']]);

        self::assertSame(InMemoryProfileRepository::class, (string) $container->getAlias(ProfileRepositoryInterface::class));
        self::assertTrue($container->getAlias(ProfileRepositoryInterface::class)->isPublic());
        self::assertFalse($container->hasDefinition(DoctrineProfileRepository::class));
        self::assertFalse($container->hasDefinition(BinaryKeysListener::class));
    }

    public function testTheAccess(): void
    {
        $open = $this->load([]);
        self::assertSame(OpenProfileAccess::class, (string) $open->getAlias(ProfileAccessInterface::class));
        self::assertTrue($open->getAlias(ProfileAccessInterface::class)->isPublic());
        self::assertFalse($open->hasDefinition(UserBlocksProfileAccess::class));

        $blocks = $this->load([['user_blocks' => 'app.user_blocks']]);
        self::assertSame(UserBlocksProfileAccess::class, (string) $blocks->getAlias(ProfileAccessInterface::class));
        self::assertTrue($blocks->getAlias(ProfileAccessInterface::class)->isPublic());
        self::assertEquals([new Reference('app.user_blocks')], $blocks->getDefinition(UserBlocksProfileAccess::class)->getArguments());
        self::assertFalse($blocks->hasDefinition(OpenProfileAccess::class));

        $own = $this->load([['access' => 'app.access', 'user_blocks' => 'app.user_blocks']]);
        self::assertSame('app.access', (string) $own->getAlias(ProfileAccessInterface::class));
        self::assertTrue($own->getAlias(ProfileAccessInterface::class)->isPublic());
        self::assertFalse($own->hasDefinition(UserBlocksProfileAccess::class));
        self::assertFalse($own->hasDefinition(OpenProfileAccess::class));
    }

    public function testTheServices(): void
    {
        $container = $this->load([['name_history' => 7]]);
        $profiles = $container->getDefinition(Profiles::class);
        $pages = $container->getDefinition(ProfilePages::class);

        self::assertTrue($profiles->isPublic());
        self::assertTrue($pages->isPublic());
        self::assertTrue($container->getDefinition(FieldDefinitions::class)->isPublic());
        self::assertEquals([
            new Reference(ProfileRepositoryInterface::class),
            new Reference(FieldDefinitions::class),
            new Reference('phil_profiles.clock'),
            new Reference('event_dispatcher', ContainerInterface::NULL_ON_INVALID_REFERENCE),
            7,
        ], $profiles->getArguments());
        self::assertEquals([new Reference(ProfileRepositoryInterface::class), new Reference(FieldDefinitions::class), new Reference(ProfileAccessInterface::class)], $pages->getArguments());
        self::assertInstanceOf(Definition::class, $container->getDefinition('phil_profiles.clock'));
        self::assertSame(20, $this->load([])->getDefinition(Profiles::class)->getArgument(4));
        self::assertFalse($container->hasDefinition(LinkVerifier::class));
        self::assertFalse($container->hasAlias(LinkCheckerInterface::class));
    }

    public function testThePrivacyPartIsRegisteredWithItsTags(): void
    {
        $privacy = $this->load([])->getDefinition(ProfilesPrivacy::class);

        self::assertEquals([new Reference(Profiles::class)], $privacy->getArguments());
        self::assertSame(['phil_privacy.exporter' => [[]], 'phil_privacy.eraser' => [[]]], $privacy->getTags());
    }

    public function testTheFields(): void
    {
        $container = $this->load([['store' => 'memory', 'fields' => [
            'city' => ['max_length' => 80, 'filterable' => true],
            'website' => ['type' => 'url', 'default_audience' => 'public'],
            'level' => ['type' => 'choice', 'choices' => ['beginner', 'expert']],
        ]]]);
        $container->compile(true);

        self::assertEquals(new FieldDefinitions([
            new FieldDefinition('city', FieldType::Line, 80, [], true),
            new FieldDefinition('website', FieldType::Url, 120, [], false, Audience::Public),
            new FieldDefinition('level', FieldType::Choice, 120, ['beginner', 'expert']),
        ]), $container->get(FieldDefinitions::class));
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function badConfigurations(): iterable
    {
        yield 'an unknown store' => [['store' => 'redis']];
        yield 'no entity manager' => [['entity_manager' => '']];
        yield 'no history' => [['name_history' => 0]];
        yield 'too long a history' => [['name_history' => 101]];
        yield 'a bad field name' => [['fields' => ['City' => []]]];
        yield 'a field name of digits' => [['fields' => ['12' => []]]];
        yield 'an unknown type' => [['fields' => ['city' => ['type' => 'date']]]];
        yield 'an unknown audience' => [['fields' => ['city' => ['default_audience' => 'friends']]]];
        yield 'a field too long' => [['fields' => ['city' => ['max_length' => 5001]]]];
        yield 'a field of no length' => [['fields' => ['city' => ['max_length' => 0]]]];
        yield 'too many fields' => [['fields' => array_fill_keys(array_map(static fn (int $i): string => 'f'.$i, range(1, 51)), [])]];
        yield 'no HTTP client' => [['link_verification' => ['http_client' => '']]];
        yield 'no user agent' => [['link_verification' => ['user_agent' => '']]];
    }

    /**
     * @param array<string, mixed> $config
     */
    #[DataProvider('badConfigurations')]
    public function testABadConfigurationIsRefused(array $config): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->load([$config]);
    }

    public function testTheSmallestAndTheLargestValues(): void
    {
        $container = $this->load([['store' => 'doctrine', 'name_history' => 1, 'fields' => ['city' => ['max_length' => 1]]]]);
        self::assertSame(DoctrineProfileRepository::class, (string) $container->getAlias(ProfileRepositoryInterface::class));

        self::assertSame(100, $this->load([['name_history' => 100, 'fields' => ['city' => ['max_length' => 255]]]])->getDefinition(Profiles::class)->getArgument(4));
        self::assertTrue($this->load([['fields' => ['about' => ['type' => 'text', 'max_length' => 5000]]]])->hasDefinition(FieldDefinitions::class));
    }

    public function testFiftyFields(): void
    {
        $container = $this->load([['fields' => array_fill_keys(array_map(static fn (int $i): string => 'f'.$i, range(1, 50)), [])]]);

        $fields = $container->getDefinition(FieldDefinitions::class)->getArgument(0);
        self::assertIsArray($fields);
        self::assertCount(50, $fields);
    }

    public function testTheLinkVerification(): void
    {
        $container = $this->load([['link_verification' => ['enabled' => true, 'user_agent' => 'my-site']]]);

        self::assertSame(HttpLinkChecker::class, (string) $container->getAlias(LinkCheckerInterface::class));
        self::assertTrue($container->getAlias(LinkCheckerInterface::class)->isPublic());
        self::assertEquals([new Reference('phil_profiles.http_client'), 'my-site'], $container->getDefinition(HttpLinkChecker::class)->getArguments());
        $client = $container->getDefinition('phil_profiles.http_client');
        self::assertSame(NoPrivateNetworkHttpClient::class, $client->getClass());
        self::assertEquals([new Reference('http_client')], $client->getArguments());
        $verifier = $container->getDefinition(LinkVerifier::class);
        self::assertTrue($verifier->isPublic());
        self::assertEquals([
            new Reference(ProfileRepositoryInterface::class),
            new Reference(LinkCheckerInterface::class),
            new Reference('phil_profiles.clock'),
            new Reference('event_dispatcher', ContainerInterface::NULL_ON_INVALID_REFERENCE),
        ], $verifier->getArguments());

        self::assertSame('profiles-bundle link verification', $this->load([['link_verification' => true]])->getDefinition(HttpLinkChecker::class)->getArgument(1));
        self::assertEquals([new Reference('app.client')], $this->load([['link_verification' => ['http_client' => 'app.client']]])->getDefinition('phil_profiles.http_client')->getArguments());
    }

    public function testACheckerOfTheApplication(): void
    {
        $container = $this->load([['link_verification' => ['checker' => 'app.checker']]]);

        self::assertSame('app.checker', (string) $container->getAlias(LinkCheckerInterface::class));
        self::assertTrue($container->getAlias(LinkCheckerInterface::class)->isPublic());
        self::assertFalse($container->hasDefinition(HttpLinkChecker::class));
        self::assertFalse($container->hasDefinition('phil_profiles.http_client'));
        self::assertTrue($container->hasDefinition(LinkVerifier::class));
    }

    public function testTheServicesWorkOverMemory(): void
    {
        $container = $this->load([['store' => 'memory', 'user_blocks' => 'app.user_blocks', 'fields' => ['city' => ['default_audience' => 'members']], 'link_verification' => ['checker' => 'app.checker']]]);
        $userBlocks = new UserBlocks(new InMemoryUserBlocksStore(), new MockClock());
        $userBlocks->block('ana', 'bo');

        $container->set('app.user_blocks', $userBlocks);
        $container->register('app.checker', FakeChecker::class)->setArguments([[]]);
        $container->register('event_dispatcher')->setSynthetic(true)->setPublic(true);
        $container->compile(true);
        $container->set('event_dispatcher', $events = new RecordingDispatcher());

        $profiles = $container->get(Profiles::class);
        self::assertInstanceOf(Profiles::class, $profiles);
        $profiles->create('ana', 'Ana');
        $profiles->changeField('ana', 'city', 'Laval');
        self::assertCount(2, $events->all());

        $pages = $container->get(ProfilePages::class);
        self::assertInstanceOf(ProfilePages::class, $pages);
        self::assertSame('Laval', $pages->view('ana', Viewer::member('cy'))?->fields['city']->value);
        self::assertNull($pages->view('ana', Viewer::member('bo')));

        $verifier = $container->get(LinkVerifier::class);
        self::assertInstanceOf(LinkVerifier::class, $verifier);
        self::assertSame([], $verifier->verify('ana', Url::fromString('https://site.example/ana')));
    }

    public function testTheDefaultCheckerIsBuilt(): void
    {
        $container = $this->load([['store' => 'memory', 'link_verification' => true]]);
        $container->set('http_client', new MockHttpClient());
        $container->compile(true);

        self::assertInstanceOf(HttpLinkChecker::class, $container->get(LinkCheckerInterface::class));
    }

    public function testTheEventsAreOptional(): void
    {
        $container = $this->load([['store' => 'memory']]);
        $container->compile(true);

        $profiles = $container->get(Profiles::class);
        self::assertInstanceOf(Profiles::class, $profiles);
        self::assertSame('ana', $profiles->create('ana', 'Ana')->member());
    }

    public function testTheMappingIsPrependedForDoctrine(): void
    {
        $container = new ContainerBuilder();
        $container->registerExtension(new class implements ExtensionInterface {
            public function load(array $configs, ContainerBuilder $container): void
            {
            }

            public function getNamespace(): string
            {
                return '';
            }

            public function getXsdValidationBasePath(): false
            {
                return false;
            }

            public function getAlias(): string
            {
                return 'doctrine';
            }
        });
        $extension = new PhilProfilesBundle()->getContainerExtension();
        self::assertInstanceOf(PrependExtensionInterface::class, $extension);
        $extension->prepend($container);

        self::assertSame([['orm' => ['mappings' => ['PhilProfilesBundle' => [
            'type' => 'attribute',
            'is_bundle' => false,
            'dir' => \dirname(__DIR__, 2).'/src/Domain/Model',
            'prefix' => 'Phil\ProfilesBundle\Domain\Model',
        ]]]]], $container->getExtensionConfig('doctrine'));
    }

    public function testNothingIsPrependedWithoutDoctrine(): void
    {
        $container = new ContainerBuilder();
        $extension = new PhilProfilesBundle()->getContainerExtension();
        self::assertInstanceOf(PrependExtensionInterface::class, $extension);
        $extension->prepend($container);

        self::assertSame([], $container->getExtensionConfig('doctrine'));
    }

    /**
     * @param list<array<string, mixed>> $configs
     */
    private function load(array $configs): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $this->extension()->load($configs, $container);

        return $container;
    }

    private function extension(): ExtensionInterface
    {
        $extension = new PhilProfilesBundle()->getContainerExtension();
        self::assertInstanceOf(ExtensionInterface::class, $extension);

        return $extension;
    }
}
