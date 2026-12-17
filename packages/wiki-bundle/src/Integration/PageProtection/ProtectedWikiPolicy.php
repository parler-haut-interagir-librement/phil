<?php

declare(strict_types=1);

namespace Phil\WikiBundle\Integration\PageProtection;

use Override;
use Phil\PageProtection\Gesture;
use Phil\PageProtection\ProtectionDecider;
use Phil\PageProtection\Subject;
use Phil\WikiBundle\Application\Contract\WikiPolicyInterface;
use Phil\WikiBundle\Domain\Enum\WikiAction;
use Phil\WikiBundle\Domain\Model\Page;

/**
 * The application's policy, after the protections of phil/page-protection: editing a page, moving it and deleting it
 * each pass the protection of their gesture, on the identifier of the page, and creating a page passes the protection
 * of its title, kept from creation. A protection that stops the member refuses before the application's policy is
 * asked; reading, protecting and listing are the application's alone.
 *
 * The wiki includes no page in another, so no protection cascades: the decider needs no inclusions.
 */
final readonly class ProtectedWikiPolicy implements WikiPolicyInterface
{
    /** The longest wiki and slug a title subject holds as they are; a longer pair is kept as its SHA-256. */
    private const int MAX_TITLE_KEY_BYTES = Subject::MAX_BYTES - 6;

    public function __construct(
        private WikiPolicyInterface $policy,
        private ProtectionDecider $decider,
        private WikiViewersInterface $viewers = new MemberViewers(),
    ) {
    }

    /**
     * The subject that keeps a title of a wiki from creation, to protect with `Gesture::Create`: `title:`, the wiki,
     * "/" and the slug — a slug never holds "/" —, or `title:sha256:` and the SHA-256 of that pair when it is longer
     * than a subject allows.
     */
    public static function titleSubject(string $wiki, string $slug): string
    {
        $key = $wiki.'/'.$slug;

        return Subject::title(\strlen($key) > self::MAX_TITLE_KEY_BYTES ? 'sha256:'.hash('sha256', $key) : $key);
    }

    #[Override]
    public function allows(WikiAction $action, ?string $member, string $wiki, ?Page $page = null): bool
    {
        $gesture = match ($action) {
            WikiAction::Edit, WikiAction::EditProtected => Gesture::Edit,
            WikiAction::Move => Gesture::Move,
            WikiAction::Delete => Gesture::Delete,
            WikiAction::Create => Gesture::Create,
            WikiAction::Read, WikiAction::Protect, WikiAction::EraseRevision => null,
        };

        if ($gesture instanceof Gesture && $page instanceof Page) {
            $subject = Gesture::Create === $gesture ? self::titleSubject($page->wiki(), $page->slug()) : $page->id();

            if (!$this->decider->decide($subject, $gesture, $this->viewers->viewerOf($member))->allowed) {
                return false;
            }
        }

        return $this->policy->allows($action, $member, $wiki, $page);
    }
}
