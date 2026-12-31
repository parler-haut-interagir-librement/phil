<?php

declare(strict_types=1);

namespace Phil\WebmentionBundle\Tests\Unit;

use LogicException;
use Phil\CommentsBundle\Application\Comments;
use Phil\CommentsBundle\Application\DefaultCommentPolicy;
use Phil\CommentsBundle\Domain\Repository\CommentRepository;
use Phil\CommentsBundle\Domain\Repository\ThreadRepository;
use Phil\CommentsBundle\PhilCommentsBundle;
use Phil\ModerationBundle\Application\Reports;
use Phil\ModerationBundle\PhilModerationBundle;
use Phil\WebmentionBundle\Application\AddressSubjects;
use Phil\WebmentionBundle\Application\AuthorMentions;
use Phil\WebmentionBundle\Application\Contract\ApprovalPolicy;
use Phil\WebmentionBundle\Application\Contract\TargetPolicy;
use Phil\WebmentionBundle\Application\Event\MentionHeld;
use Phil\WebmentionBundle\Application\Event\MentionShown;
use Phil\WebmentionBundle\Application\Event\MentionWithdrawn;
use Phil\WebmentionBundle\Application\HostTargetPolicy;
use Phil\WebmentionBundle\Application\MentionEvents;
use Phil\WebmentionBundle\Application\Mentions;
use Phil\WebmentionBundle\Application\Receiver;
use Phil\WebmentionBundle\Application\Retention;
use Phil\WebmentionBundle\Application\Sending\EndpointDiscovery;
use Phil\WebmentionBundle\Application\Sending\Sender;
use Phil\WebmentionBundle\Application\TrustedSources;
use Phil\WebmentionBundle\Application\Verifier;
use Phil\WebmentionBundle\Domain\Contract\MentionStore;
use Phil\WebmentionBundle\Infrastructure\Comments\MentionAuthors;
use Phil\WebmentionBundle\Infrastructure\Comments\RepliesAsComments;
use Phil\WebmentionBundle\Infrastructure\Console\PurgeCommand;
use Phil\WebmentionBundle\Infrastructure\Console\VerifyCommand;
use Phil\WebmentionBundle\Infrastructure\Doctrine\DbalMentionStore;
use Phil\WebmentionBundle\Infrastructure\Doctrine\MentionSchemaListener;
use Phil\WebmentionBundle\Infrastructure\Http\AdvertiseListener;
use Phil\WebmentionBundle\Infrastructure\Http\ReceiveController;
use Phil\WebmentionBundle\Infrastructure\Memory\InMemoryMentionStore;
use Phil\WebmentionBundle\Infrastructure\Moderation\MentionTarget;
use Phil\WebmentionBundle\Infrastructure\Moderation\QueueHeldMention;
use Phil\WebmentionBundle\Infrastructure\Privacy\WebmentionPrivacy;
use Phil\WebmentionBundle\PhilWebmentionBundle;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Psr\Clock\ClockInterface;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Extension\ExtensionInterface;
use Symfony\Component\DependencyInjection\Reference;

#[CoversClass(PhilWebmentionBundle::class)]
final class PhilWebmentionBundleTest extends TestCase
{
    public function testTheDefaults(): void
    {
        $container = $this->load([]);

        self::assertTrue($container->getParameter('phil_webmention.enabled'));
        self::assertSame(DbalMentionStore::class, (string) $container->getAlias(MentionStore::class));
        self::assertTrue($container->getAlias(MentionStore::class)->isPublic());
        self::assertEquals([new Reference('doctrine.dbal.default_connection')], $container->getDefinition(DbalMentionStore::class)->getArguments());
        self::assertEquals([new Reference('doctrine.dbal.default_connection')], $container->getDefinition(MentionSchemaListener::class)->getArguments());
        self::assertSame([['event' => 'postGenerateSchema', 'connection' => 'default']], $container->getDefinition(MentionSchemaListener::class)->getTag('doctrine.event_listener'));
        self::assertFalse($container->hasDefinition(InMemoryMentionStore::class));

        self::assertSame([5.0, 10.0, 1_048_576, 3, 'PhilWebmention/0.1'], $container->getDefinition('phil_webmention.limits')->getArguments());
        self::assertEquals([null, new Reference('phil_webmention.limits')], $container->getDefinition('phil_webmention.http_client')->getArguments());
        self::assertSame([['method' => 'reset']], $container->getDefinition('phil_webmention.http_client')->getTag('kernel.reset'));

        self::assertSame([[]], $container->getDefinition(HostTargetPolicy::class)->getArguments());
        self::assertSame(HostTargetPolicy::class, (string) $container->getAlias(TargetPolicy::class));
        self::assertSame([[], false], $container->getDefinition(TrustedSources::class)->getArguments());
        self::assertSame(TrustedSources::class, (string) $container->getAlias(ApprovalPolicy::class));

        $client = new Reference('phil_webmention.http_client');
        self::assertEquals([new Reference(MentionStore::class), new Reference(TargetPolicy::class), new Reference(ClockInterface::class), 1000], $container->getDefinition(Receiver::class)->getArguments());
        self::assertEquals([new Reference('event_dispatcher', ContainerInterface::NULL_ON_INVALID_REFERENCE)], $container->getDefinition(MentionEvents::class)->getArguments());
        self::assertEquals([new Reference(MentionStore::class), $client, new Reference(ApprovalPolicy::class), new Reference(ClockInterface::class), new Reference(MentionEvents::class)], $container->getDefinition(Verifier::class)->getArguments());
        self::assertEquals([new Reference(MentionStore::class), new Reference(MentionEvents::class)], $container->getDefinition(Mentions::class)->getArguments());
        self::assertEquals([new Reference(MentionStore::class), new Reference(ClockInterface::class), 30], $container->getDefinition(Retention::class)->getArguments());
        self::assertEquals([$client], $container->getDefinition(EndpointDiscovery::class)->getArguments());
        self::assertEquals([$client, new Reference(EndpointDiscovery::class), 50], $container->getDefinition(Sender::class)->getArguments());

        foreach ([Receiver::class, Verifier::class, Mentions::class, Sender::class, Retention::class] as $public) {
            self::assertTrue($container->getDefinition($public)->isPublic(), $public);
        }

        self::assertEquals([new Reference(Receiver::class)], $container->getDefinition(ReceiveController::class)->getArguments());
        self::assertTrue($container->getDefinition(ReceiveController::class)->hasTag('controller.service_arguments'));
        self::assertEquals([new Reference(Verifier::class)], $container->getDefinition(VerifyCommand::class)->getArguments());
        self::assertSame([['command' => 'phil:webmention:verify', 'description' => 'Verifies the Webmentions received and not yet verified']], $container->getDefinition(VerifyCommand::class)->getTag('console.command'));
        self::assertEquals([new Reference(Retention::class)], $container->getDefinition(PurgeCommand::class)->getArguments());
        self::assertSame([['command' => 'phil:webmention:purge', 'description' => 'Erases the rejected and gone Webmentions past their retention']], $container->getDefinition(PurgeCommand::class)->getTag('console.command'));
        self::assertFalse($container->hasDefinition(MentionTarget::class));
        self::assertFalse($container->hasDefinition(QueueHeldMention::class));
        self::assertFalse($container->hasDefinition(RepliesAsComments::class));
        self::assertFalse($container->hasDefinition(MentionAuthors::class));
        self::assertEquals([new Reference(TargetPolicy::class), new Reference('router')], $container->getDefinition(AdvertiseListener::class)->getArguments());
        self::assertSame([['event' => 'kernel.response']], $container->getDefinition(AdvertiseListener::class)->getTag('kernel.event_listener'));
    }

    public function testEveryOption(): void
    {
        $container = $this->load([[
            'hosts' => ['example.com', 'example.com', 'www.example.com'],
            'trusted_sources' => ['friend.example', 'friend.example', 'other.example'],
            'approve_all' => true,
            'max_due' => 10,
            'max_targets' => 5,
            'advertise' => false,
            'user_agent' => 'Mine/1.0',
            'timeout' => 2.5,
            'max_bytes' => 4096,
            'store' => 'doctrine',
            'connection' => 'mentions',
            'retention_days' => 7,
        ]]);

        self::assertSame([['example.com', 'www.example.com']], $container->getDefinition(HostTargetPolicy::class)->getArguments());
        self::assertSame([['friend.example', 'other.example'], true], $container->getDefinition(TrustedSources::class)->getArguments());
        self::assertSame(10, $container->getDefinition(Receiver::class)->getArgument(3));
        self::assertSame(5, $container->getDefinition(Sender::class)->getArgument(2));
        self::assertSame(7, $container->getDefinition(Retention::class)->getArgument(2));
        self::assertSame([2.5, 5.0, 4096, 3, 'Mine/1.0'], $container->getDefinition('phil_webmention.limits')->getArguments());
        self::assertFalse($container->hasDefinition(AdvertiseListener::class));
        self::assertEquals([new Reference('doctrine.dbal.mentions_connection')], $container->getDefinition(DbalMentionStore::class)->getArguments());
        self::assertSame([['event' => 'postGenerateSchema', 'connection' => 'mentions']], $container->getDefinition(MentionSchemaListener::class)->getTag('doctrine.event_listener'));
    }

    public function testTheMentionsMayStayInMemory(): void
    {
        $container = $this->load([['store' => 'memory']]);

        self::assertSame(InMemoryMentionStore::class, (string) $container->getAlias(MentionStore::class));
        self::assertTrue($container->getAlias(MentionStore::class)->isPublic());
        self::assertSame([['method' => 'reset']], $container->getDefinition(InMemoryMentionStore::class)->getTag('kernel.reset'));
        self::assertFalse($container->hasDefinition(DbalMentionStore::class));
        self::assertFalse($container->hasDefinition(MentionSchemaListener::class));
    }

    public function testTheConfigurationCanBeDisabled(): void
    {
        $container = $this->load([['enabled' => false]]);

        self::assertFalse($container->getParameter('phil_webmention.enabled'));
        self::assertFalse($container->hasDefinition(Receiver::class));
        self::assertFalse($container->hasAlias(MentionStore::class));
    }

    /**
     * @param array<string, mixed> $config
     */
    #[TestWith([['store' => 'files']])]
    #[TestWith([['max_due' => 0]])]
    #[TestWith([['max_targets' => 0]])]
    #[TestWith([['retention_days' => 0]])]
    #[TestWith([['timeout' => 0.05]])]
    #[TestWith([['timeout' => 61.0]])]
    #[TestWith([['max_bytes' => 1023]])]
    #[TestWith([['max_bytes' => 67_108_865]])]
    #[TestWith([['user_agent' => '']])]
    #[TestWith([['connection' => '']])]
    #[TestWith([['hosts' => ['']]])]
    #[TestWith([['trusted_sources' => ['']]])]
    public function testAWrongOptionIsRefused(array $config): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->load([$config]);
    }

    public function testTheBoundsAreAccepted(): void
    {
        $container = $this->load([['max_due' => 1, 'max_targets' => 1, 'timeout' => 0.1, 'max_bytes' => 1024, 'retention_days' => 1]]);

        self::assertSame(1, $container->getDefinition(Retention::class)->getArgument(2));
        self::assertSame([0.1, 0.2, 1024, 3, 'PhilWebmention/0.1'], $container->getDefinition('phil_webmention.limits')->getArguments());
        self::assertSame([60.0, 120.0, 67_108_864, 3, 'PhilWebmention/0.1'], $this->load([['timeout' => 60.0, 'max_bytes' => 67_108_864]])->getDefinition('phil_webmention.limits')->getArguments());
    }

    public function testAHeldMentionWaitsInTheModerationQueueWhenItsBundleIsRegistered(): void
    {
        $container = $this->load([], ['PhilModerationBundle' => PhilModerationBundle::class]);

        self::assertEquals([new Reference(Mentions::class)], $container->getDefinition(MentionTarget::class)->getArguments());
        self::assertSame([[]], $container->getDefinition(MentionTarget::class)->getTag('phil_moderation.target'));
        self::assertEquals([new Reference(Reports::class)], $container->getDefinition(QueueHeldMention::class)->getArguments());
        self::assertSame([['event' => MentionHeld::class]], $container->getDefinition(QueueHeldMention::class)->getTag('kernel.event_listener'));
        self::assertFalse($this->load([], ['PhilCommentsBundle' => 'x'])->hasDefinition(MentionTarget::class));
    }

    public function testTheRepliesBecomeCommentsWhenTheSubjectsAreNamed(): void
    {
        $container = $this->load([['comments' => ['subjects' => 'app.subjects']]], ['PhilCommentsBundle' => PhilCommentsBundle::class]);

        self::assertEquals(
            [new Reference(MentionStore::class), new Reference(Comments::class), new Reference('app.subjects'), new Reference('logger', ContainerInterface::NULL_ON_INVALID_REFERENCE), new Reference('phil_webmention.comment_withdrawals')],
            $container->getDefinition(RepliesAsComments::class)->getArguments(),
        );
        self::assertSame(
            [['event' => MentionShown::class, 'method' => 'shown'], ['event' => MentionWithdrawn::class, 'method' => 'withdrawn']],
            $container->getDefinition(RepliesAsComments::class)->getTag('kernel.event_listener'),
        );
        self::assertEquals(
            [new Reference(ThreadRepository::class), new Reference(CommentRepository::class), new Reference(ClockInterface::class), new Definition(DefaultCommentPolicy::class), null, new Reference('event_dispatcher', ContainerInterface::NULL_ON_INVALID_REFERENCE)],
            $container->getDefinition('phil_webmention.comment_withdrawals')->getArguments(),
        );
        self::assertEquals([new Reference(MentionStore::class)], $container->getDefinition(MentionAuthors::class)->getArguments());
        self::assertTrue($container->getDefinition(MentionAuthors::class)->isPublic());
        self::assertFalse($this->load([], ['PhilCommentsBundle' => 'x'])->hasDefinition(RepliesAsComments::class));
    }

    public function testTheRequestsOfThePrivacyBundle(): void
    {
        $container = $this->load([]);
        $privacy = $container->getDefinition(WebmentionPrivacy::class);

        self::assertTrue($privacy->hasTag('phil_privacy.exporter'));
        self::assertTrue($privacy->hasTag('phil_privacy.eraser'));
        self::assertEquals([new Reference(AuthorMentions::class), new Reference(AddressSubjects::class)], $privacy->getArguments());
        self::assertTrue($container->hasDefinition(AddressSubjects::class));
        self::assertEquals([new Reference(MentionStore::class), new Reference(Mentions::class)], $container->getDefinition(AuthorMentions::class)->getArguments());

        $privacy = $this->load([['privacy' => ['subjects' => 'app.members']]])->getDefinition(WebmentionPrivacy::class);
        self::assertEquals(new Reference('app.members'), $privacy->getArgument(1));
    }

    public function testABundleListThatIsNoListRegistersNoIntegration(): void
    {
        $container = new ContainerBuilder();
        $container->setParameter('kernel.bundles', 'PhilModerationBundle');
        $this->extension()->load([], $container);

        self::assertFalse($container->hasDefinition(MentionTarget::class));
    }

    public function testTheSubjectsNeedTheCommentsBundle(): void
    {
        $this->expectExceptionObject(new LogicException('"phil_webmention.comments.subjects" turns replies into comments of phil/comments-bundle: register its bundle, or leave the option out.'));

        $this->load([['comments' => ['subjects' => 'app.subjects']]], ['PhilModerationBundle' => 'x']);
    }

    public function testTheAlias(): void
    {
        self::assertSame('phil_webmention', $this->extension()->getAlias());
    }

    /**
     * @param list<array<string, mixed>> $configs
     * @param ?array<string, string>     $bundles the registered bundles, none when null
     */
    private function load(array $configs, ?array $bundles = null): ContainerBuilder
    {
        $container = new ContainerBuilder();

        if (null !== $bundles) {
            $container->setParameter('kernel.bundles', $bundles);
        }

        $this->extension()->load($configs, $container);

        return $container;
    }

    private function extension(): ExtensionInterface
    {
        $extension = new PhilWebmentionBundle()->getContainerExtension();
        self::assertInstanceOf(ExtensionInterface::class, $extension);

        return $extension;
    }
}
