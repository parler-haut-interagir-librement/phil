<?php

declare(strict_types=1);

namespace Phil\ModerationBundle\Infrastructure\Twig;

use Phil\ModerationBundle\Application\Reasons;
use Phil\ModerationBundle\Application\ReviewHold;
use Phil\ModerationBundle\Application\ReviewHolds;
use Phil\ModerationBundle\Application\TemporaryHides;
use Phil\ModerationBundle\Domain\Exception\InvalidModeration;
use Phil\ModerationBundle\Domain\ValueObject\TargetReference;
use Phil\ModerationBundle\Infrastructure\Http\ReportController;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Twig\Attribute\AsTwigFunction;

/**
 * What the templates of a site use of the moderation, declared by attributes and run as a Twig runtime:
 *
 * - `phil_moderation_reasons()`, the codes of the reasons a report form offers;
 * - `phil_moderation_report_token()`, the CSRF token of the report and hide forms;
 * - `phil_moderation_may_hide()`, whether the current member is trusted to hide a content;
 * - `phil_moderation_kit()`, the name under which a recipe of the kit is installed;
 * - `phil_moderation_review_hold()`, why a content is hidden for review, for its author only.
 */
final readonly class ModerationExtension
{
    private KitComponents $kit;

    public function __construct(
        private Reasons $reasons,
        private TemporaryHides $hides,
        private CsrfTokenManagerInterface $csrfTokens,
        ?KitComponents $kit = null,
        private ?ReviewHolds $holds = null,
    ) {
        $this->kit = $kit ?? new KitComponents();
    }

    /**
     * @return list<string>
     */
    #[AsTwigFunction(name: 'phil_moderation_reasons')]
    public function reasons(): array
    {
        return $this->reasons->all();
    }

    #[AsTwigFunction(name: 'phil_moderation_report_token')]
    public function reportToken(): string
    {
        return $this->csrfTokens->getToken(ReportController::CSRF_TOKEN_ID)->getValue();
    }

    #[AsTwigFunction(name: 'phil_moderation_may_hide')]
    public function mayHide(): bool
    {
        return $this->hides->mayHide();
    }

    /**
     * `ui:Button` for `Button` when the recipes are installed in the subdirectory `ui`; a template calls the recipe with
     * `{% component (phil_moderation_kit('Button')) %}`.
     */
    #[AsTwigFunction(name: 'phil_moderation_kit')]
    public function kit(string $recipe): string
    {
        return $this->kit->name($recipe);
    }

    /**
     * The reason and the moment a content was hidden for review, when the current member wrote it; `null` for anyone
     * else, and for a target that does not read.
     */
    #[AsTwigFunction(name: 'phil_moderation_review_hold')]
    public function reviewHold(string $type, string $id): ?ReviewHold
    {
        try {
            return $this->holds?->forAuthor(TargetReference::of($type, $id));
        } catch (InvalidModeration) {
            return null;
        }
    }
}
