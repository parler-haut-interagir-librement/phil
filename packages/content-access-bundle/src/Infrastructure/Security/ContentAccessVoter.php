<?php

declare(strict_types=1);

namespace Phil\ContentAccessBundle\Infrastructure\Security;

use Override;
use Phil\ContentAccess\AccessPolicy;
use Phil\ContentAccess\Decision;
use Phil\ContentAccessBundle\Application\ContentAccess;
use Phil\ContentAccessBundle\Application\Contract\ProtectedContent;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * The decision of content access as attributes of Symfony Security, on a `ProtectedContent` or an `AccessPolicy`:
 *
 * - `phil_content_access.read`: the viewer reads the whole content;
 * - `phil_content_access.view`: the content appears to the viewer at all — in full, as a preview or as a locked entry —,
 *   which a hidden content does not.
 *
 * The viewer is the token's user, with the client address of the current request. A refusal carries the reason code of
 * the decision, never its explanation.
 *
 * @extends Voter<string, AccessPolicy|ProtectedContent>
 */
final class ContentAccessVoter extends Voter
{
    public const string READ = 'phil_content_access.read';

    public const string VIEW = 'phil_content_access.view';

    public function __construct(
        private readonly ContentAccess $access,
        private readonly TokenViewers $viewers,
    ) {
    }

    #[Override]
    public function supportsAttribute(string $attribute): bool
    {
        return self::READ === $attribute || self::VIEW === $attribute;
    }

    #[Override]
    public function supportsType(string $subjectType): bool
    {
        return AccessPolicy::class === $subjectType || is_a($subjectType, ProtectedContent::class, true);
    }

    #[Override]
    protected function supports(string $attribute, mixed $subject): bool
    {
        return $this->supportsAttribute($attribute) && ($subject instanceof AccessPolicy || $subject instanceof ProtectedContent);
    }

    #[Override]
    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $decision = $this->access->decide($subject, [], $this->viewers->of($token));
        $granted = self::READ === $attribute ? $decision->isGranted() : $decision->isVisible();

        if (!$granted) {
            $this->explain($vote, $decision);
        }

        return $granted;
    }

    private function explain(?Vote $vote, Decision $decision): void
    {
        $vote?->addReason(\sprintf('Content access: %s (%s).', $decision->access->value, $decision->reason->value));
    }
}
