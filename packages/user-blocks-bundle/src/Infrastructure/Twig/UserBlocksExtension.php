<?php

declare(strict_types=1);

namespace Phil\UserBlocksBundle\Infrastructure\Twig;

use Phil\UserBlocks\Content;
use Phil\UserBlocks\Context;
use Phil\UserBlocks\Interaction;
use Phil\UserBlocks\Restriction;
use Phil\UserBlocks\Target;
use Phil\UserBlocks\UserBlocks;
use Phil\UserBlocks\Verdict;
use Phil\UserBlocks\ViewerFilter;
use Symfony\Contracts\Service\ResetInterface;
use Twig\Attribute\AsTwigFunction;

/**
 * The checks a template makes before it shows a piece of content or a button, so that a page never offers what the
 * service would refuse:
 *
 * ```twig
 * {% if user_blocks_can_interact(app.user.userIdentifier, post.author, 'reply') %}…{% endif %}
 * {% set verdict = user_blocks_verdict(app.user.userIdentifier, post.blockContent, 'discussion') %}
 * {% if verdict.hidden %}…{% elseif verdict.visibility.value == 'warn' %}…{% endif %}
 * {% set measure = user_blocks_measure(app.user.userIdentifier, post.author) %}
 * ```
 *
 * The viewer's filter is compiled once per request and viewer, then reused for every piece of the page.
 */
final class UserBlocksExtension implements ResetInterface
{
    /** @var array<string, ViewerFilter> by viewer */
    private array $filters = [];

    public function __construct(
        private readonly UserBlocks $blocks,
    ) {
    }

    /**
     * Whether the actor may do that toward the recipient; a name of `Interaction`, such as "reply" or "message".
     */
    #[AsTwigFunction('user_blocks_can_interact')]
    public function canInteract(string $actor, string $recipient, string $interaction): bool
    {
        return $this->blocks->canInteract($actor, $recipient, Interaction::from($interaction));
    }

    /**
     * How the viewer sees the content in that context, a name of `Context`, such as "feed" or "discussion".
     */
    #[AsTwigFunction('user_blocks_verdict')]
    public function verdict(string $viewer, Content $content, string $context): Verdict
    {
        return ($this->filters[$viewer] ??= $this->blocks->viewerFilter($viewer))->decide($content, Context::from($context));
    }

    /**
     * The measure the owner holds on the member now, if any: to offer "unmute" rather than "mute". Never show it to the
     * member it aims at.
     */
    #[AsTwigFunction('user_blocks_measure')]
    public function measure(string $owner, string $member): ?Restriction
    {
        return $this->blocks->restrictionOn($owner, Target::member($member));
    }

    public function reset(): void
    {
        $this->filters = [];
    }
}
