<?php

declare(strict_types=1);

namespace Phil\MentionsBundle\Infrastructure\DependencyInjection;

use LogicException;
use Phil\BlockEditorBundle\Application\Reference\ReferenceSearch;
use Phil\CommentsBundle\Application\AuthorDirectory;
use Phil\CommentsBundle\Application\Event\CommentDeleted;
use Phil\CommentsBundle\Application\Event\CommentWritten;
use Phil\MentionsBundle\Application\AllMentions;
use Phil\MentionsBundle\Application\Contract\MemberDirectory;
use Phil\MentionsBundle\Application\Event\MemberMentioned;
use Phil\MentionsBundle\Application\Extraction\TextMentions;
use Phil\MentionsBundle\Application\MentionLimits;
use Phil\MentionsBundle\Application\MentionRecorder;
use Phil\MentionsBundle\Application\Mentions;
use Phil\MentionsBundle\Application\Rendering\MentionLinker;
use Phil\MentionsBundle\Domain\Contract\MemberMentions;
use Phil\MentionsBundle\Domain\Contract\MentionRepository;
use Phil\MentionsBundle\Domain\ValueObject\MentionPattern;
use Phil\MentionsBundle\Infrastructure\BlockEditor\MemberReferenceSearch;
use Phil\MentionsBundle\Infrastructure\Comments\CommentMentions;
use Phil\MentionsBundle\Infrastructure\Comments\MemberAuthorDirectory;
use Phil\MentionsBundle\Infrastructure\Comments\RecordCommentMentions;
use Phil\MentionsBundle\Infrastructure\Doctrine\BinaryKeysListener;
use Phil\MentionsBundle\Infrastructure\Doctrine\DoctrineMentionRepository;
use Phil\MentionsBundle\Infrastructure\Memory\InMemoryMentionRepository;
use Phil\MentionsBundle\Infrastructure\Notifications\NotifyMentionedMember;
use Phil\MentionsBundle\Infrastructure\Privacy\MentionsPrivacy;
use Phil\MentionsBundle\Infrastructure\Twig\MentionsExtension;
use Phil\MentionsBundle\Infrastructure\UserBlocks\UserBlocksMentions;
use Phil\PrivacyBundle\Application\Contract\PersonalDataEraser;
use Phil\UserBlocks\UserBlocks;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Reference;
use Twig\Attribute\AsTwigFilter;

/**
 * The bundle's services: the store, the pattern and the limits, the extraction, the recorder — with the blocks the
 * configuration names — and its facade, the
 * notification of each new mention, the Twig filter with Twig, the editor's `@` search with the block editor, and the
 * comments' mentions, recorded as each comment is written, edited or deleted unless the configuration says otherwise,
 * and authors' names with the comments bundle, and the part taken in the access and erasure requests of
 * phil/privacy-bundle.
 */
final class MentionsServices
{
    /** The tags phil/privacy-bundle gathers its exporters and erasers by. */
    public const string PRIVACY_EXPORTER_TAG = 'phil_privacy.exporter';

    public const string PRIVACY_ERASER_TAG = 'phil_privacy.eraser';

    /**
     * @param array{store: string, entity_manager: string, member_directory: string, pattern: string, limits: array{per_text: int, text_length: int}, notification_type: string, preferences: ?string, user_blocks: ?string, comments: array{markdown: bool, record: bool}, privacy: array{account_kind: string}} $config
     */
    public static function register(ContainerBuilder $container, array $config): void
    {
        if ('memory' === $config['store']) {
            $container->register(InMemoryMentionRepository::class, InMemoryMentionRepository::class)->addTag('kernel.reset', ['method' => 'reset']);
            $container->setAlias(MentionRepository::class, InMemoryMentionRepository::class)->setPublic(true);
            $container->setAlias(MemberMentions::class, InMemoryMentionRepository::class);
        } else {
            $container->register(DoctrineMentionRepository::class, DoctrineMentionRepository::class)
                ->setArguments([new Reference('doctrine.orm.'.$config['entity_manager'].'_entity_manager')]);
            $container->setAlias(MentionRepository::class, DoctrineMentionRepository::class)->setPublic(true);
            $container->setAlias(MemberMentions::class, DoctrineMentionRepository::class);
            $container->register(BinaryKeysListener::class, BinaryKeysListener::class)
                ->addTag('doctrine.event_listener', ['event' => 'loadClassMetadata']);
        }

        $container->setAlias(MemberDirectory::class, $config['member_directory']);
        $container->register(MentionPattern::class, MentionPattern::class)
            ->setFactory([MentionPattern::class, 'of'])
            ->setArguments([$config['pattern']]);
        $container->register(MentionLimits::class, MentionLimits::class)
            ->setArguments([$config['limits']['per_text'], $config['limits']['text_length']]);
        $container->register(TextMentions::class, TextMentions::class)
            ->setArguments([new Reference(MentionPattern::class)]);
        $container->register(MentionRecorder::class, MentionRecorder::class)
            ->setArguments([
                new Reference(MentionRepository::class),
                new Reference(MemberDirectory::class),
                new Reference('clock'),
                new Reference(MentionLimits::class),
                new Reference('event_dispatcher', ContainerInterface::NULL_ON_INVALID_REFERENCE),
                null,
                self::interactions($container, $config['user_blocks']),
            ])
            ->setPublic(true);
        $container->register(Mentions::class, Mentions::class)
            ->setArguments([new Reference(MentionRecorder::class), new Reference(TextMentions::class), new Reference(MentionLimits::class)])
            ->setPublic(true);
        $container->register(MentionLinker::class, MentionLinker::class)
            ->setArguments([new Reference(MemberDirectory::class), new Reference(MentionPattern::class), $config['limits']['per_text']])
            ->setPublic(true);
        $container->register(NotifyMentionedMember::class, NotifyMentionedMember::class)
            ->setArguments([new Reference(MentionsPass::NOTIFICATIONS), new Reference(MentionsPass::PREFERENCES), $config['notification_type']])
            ->addTag('kernel.event_listener', ['event' => MemberMentioned::class]);
        $container->setParameter(MentionsPass::PREFERENCES_PARAMETER, $config['preferences']);

        self::integrations($container, $config['comments']['markdown'], $config['comments']['record']);

        if (interface_exists(PersonalDataEraser::class)) {
            $container->register(MentionsPrivacy::class, MentionsPrivacy::class)
                ->setArguments([new Reference(MemberMentions::class), $config['privacy']['account_kind']])
                ->addTag(self::PRIVACY_EXPORTER_TAG)
                ->addTag(self::PRIVACY_ERASER_TAG);
        }
    }

    /**
     * The blocks the configuration names, or every member mentioned.
     *
     * @throws LogicException when blocks are named without phil/user-blocks
     */
    private static function interactions(ContainerBuilder $container, ?string $userBlocks): Reference
    {
        if (null === $userBlocks) {
            $container->register(AllMentions::class, AllMentions::class);

            return new Reference(AllMentions::class);
        }

        if (!class_exists(UserBlocks::class)) {
            throw new LogicException('phil_mentions.user_blocks needs phil/user-blocks: composer require phil/user-blocks.');
        }

        $container->register(UserBlocksMentions::class, UserBlocksMentions::class)->setArguments([new Reference($userBlocks)]);

        return new Reference(UserBlocksMentions::class);
    }

    private static function integrations(ContainerBuilder $container, bool $markdown, bool $record): void
    {
        if (class_exists(AsTwigFilter::class)) {
            // Autoconfigured: TwigBundle reads the attribute of its filter and loads the service as a runtime.
            $container->register(MentionsExtension::class, MentionsExtension::class)
                ->setArguments([new Reference(MentionLinker::class)])
                ->setAutoconfigured(true);
        }

        if (interface_exists(ReferenceSearch::class)) {
            $container->register(MemberReferenceSearch::class, MemberReferenceSearch::class)
                ->setArguments([new Reference(MemberDirectory::class)]);
        }

        if (interface_exists(AuthorDirectory::class)) {
            $container->register(MemberAuthorDirectory::class, MemberAuthorDirectory::class)
                ->setArguments([new Reference(MemberDirectory::class)]);
            $container->register(CommentMentions::class, CommentMentions::class)
                ->setArguments([new Reference(Mentions::class), $markdown])
                ->setPublic(true);
        }

        if ($record && class_exists(CommentWritten::class)) {
            $container->register(RecordCommentMentions::class, RecordCommentMentions::class)
                ->setArguments([new Reference(CommentMentions::class)])
                ->addTag('kernel.event_listener', ['event' => CommentWritten::class, 'method' => 'written'])
                ->addTag('kernel.event_listener', ['event' => CommentDeleted::class, 'method' => 'deleted']);
        }
    }
}
