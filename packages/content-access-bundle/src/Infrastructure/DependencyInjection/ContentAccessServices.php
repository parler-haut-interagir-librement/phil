<?php

declare(strict_types=1);

namespace Phil\ContentAccessBundle\Infrastructure\DependencyInjection;

use Phil\ContentAccess\AccessDecider;
use Phil\ContentAccess\Condition\AccessConditions;
use Phil\ContentAccess\Entitlement\ChainEntitlements;
use Phil\ContentAccess\Entitlement\Entitlements;
use Phil\ContentAccess\Json\AccessPolicyReader;
use Phil\ContentAccess\Json\AccessPolicyWriter;
use Phil\ContentAccess\PreviewCut;
use Phil\ContentAccessBundle\Application\ContentAccess;
use Phil\ContentAccessBundle\Application\Contract\ContentFacts;
use Phil\ContentAccessBundle\Application\Contract\ViewerProvider;
use Phil\ContentAccessBundle\Application\RequestEntitlements;
use Phil\ContentAccessBundle\Infrastructure\Console\LintPolicyCommand;
use Phil\ContentAccessBundle\Infrastructure\Http\DecisionResponses;
use Phil\ContentAccessBundle\Infrastructure\Security\ContentAccessVoter;
use Phil\ContentAccessBundle\Infrastructure\Security\TokenViewers;
use Phil\Rules\Json\RuleReader;
use Phil\Rules\Type\ConditionType;
use Phil\Rules\Type\ConditionTypes;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\DependencyInjection\Argument\TaggedIteratorArgument;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Reference;

/**
 * The bundle's services: the registry of condition types, the reader and writer of policies, the sources of grants
 * joined and cached per request, the decider, the viewer from Symfony Security, `ContentAccess`, the voter, the HTTP
 * helper, and the command when the Console is there.
 *
 * @phpstan-type Config array{
 *     cut_type: string,
 *     reserved_selector: string,
 *     max_policy_bytes: int,
 *     grants_per_request: int,
 *     subscriptions: bool,
 * }
 */
final class ContentAccessServices
{
    /** The tag of the application's sources of grants, `Entitlements`, added by autoconfiguration. */
    public const string ENTITLEMENTS_TAG = 'phil_content_access.entitlements';

    /** The tag of the application's facts, `ContentFacts`, added by autoconfiguration. */
    public const string FACTS_TAG = 'phil_content_access.facts';

    /** The tag of the application's condition types, `ConditionType`, added by hand. */
    public const string CONDITION_TYPE_TAG = 'phil_content_access.condition_type';

    private function __construct()
    {
    }

    /**
     * @param Config $config
     */
    public static function register(ContainerBuilder $container, array $config): void
    {
        $container->registerForAutoconfiguration(Entitlements::class)->addTag(self::ENTITLEMENTS_TAG);
        $container->registerForAutoconfiguration(ContentFacts::class)->addTag(self::FACTS_TAG);
        $clock = new Reference('clock');

        $container->register('phil_content_access.condition_types', ConditionTypes::class)
            ->setFactory([self::class, 'conditionTypes'])
            ->setArguments([new TaggedIteratorArgument(self::CONDITION_TYPE_TAG)]);
        $types = new Reference('phil_content_access.condition_types');
        $container->register('phil_content_access.rule_reader', RuleReader::class)->setArguments([$types]);
        $container->register(AccessPolicyReader::class, AccessPolicyReader::class)
            ->setArguments([new Reference('phil_content_access.rule_reader'), $config['max_policy_bytes']])
            ->setPublic(true);
        $container->register(AccessPolicyWriter::class, AccessPolicyWriter::class)->setPublic(true);

        $container->register('phil_content_access.entitlements.chain', ChainEntitlements::class)
            ->setFactory([self::class, 'entitlements'])
            ->setArguments([new TaggedIteratorArgument(self::ENTITLEMENTS_TAG)]);
        $container->register(RequestEntitlements::class, RequestEntitlements::class)
            ->setArguments([new Reference('phil_content_access.entitlements.chain'), $config['grants_per_request']])
            ->addTag('kernel.reset', ['method' => 'reset'])
            ->setPublic(true);

        $container->register(AccessDecider::class, AccessDecider::class)
            ->setArguments([new Reference(RequestEntitlements::class), $clock])
            ->setPublic(true);
        $container->register(PreviewCut::class, PreviewCut::class)->setArguments([$config['cut_type']]);

        $optional = ContainerInterface::IGNORE_ON_INVALID_REFERENCE;
        $container->register(TokenViewers::class, TokenViewers::class)->setArguments([
            new Reference('security.token_storage', $optional),
            new Reference('request_stack', $optional),
            new Reference('security.role_hierarchy', $optional),
        ]);
        $container->setAlias(ViewerProvider::class, TokenViewers::class)->setPublic(true);

        $container->register(ContentAccess::class, ContentAccess::class)
            ->setArguments([
                new Reference(AccessDecider::class),
                new Reference(ViewerProvider::class),
                new Reference(PreviewCut::class),
                $clock,
                new TaggedIteratorArgument(self::FACTS_TAG),
                $config['reserved_selector'],
            ])
            ->setPublic(true);

        $container->register(ContentAccessVoter::class, ContentAccessVoter::class)
            ->setArguments([new Reference(ContentAccess::class), new Reference(TokenViewers::class)])
            ->addTag('security.voter');
        $container->register(DecisionResponses::class, DecisionResponses::class)->setPublic(true);

        if (class_exists(Command::class)) {
            $container->register(LintPolicyCommand::class, LintPolicyCommand::class)
                ->setArguments([new Reference(AccessPolicyReader::class), new Reference(AccessPolicyWriter::class), $config['max_policy_bytes']])
                ->addTag('console.command', ['command' => 'phil:content-access:lint-policy']);
        }
    }

    /**
     * The generic comparisons, the condition types of access and the application's tagged types, in one registry.
     *
     * @param iterable<ConditionType> $types
     */
    public static function conditionTypes(iterable $types): ConditionTypes
    {
        return AccessConditions::types(ConditionTypes::builtIn()->with(...iterator_to_array($types, false)));
    }

    /**
     * The application's sources of grants, joined in the order of their tags.
     *
     * @param iterable<Entitlements> $sources
     */
    public static function entitlements(iterable $sources): ChainEntitlements
    {
        return new ChainEntitlements(...iterator_to_array($sources, false));
    }
}
