<?php

declare(strict_types=1);

namespace Phil\RulesBundle\Infrastructure\Security;

use Override;
use Phil\Rules\Evaluation\Step;
use Phil\Rules\Exception\RulesException;
use Phil\RulesBundle\Application\RuleBook;
use Phil\RulesBundle\Application\ScopeFacts;
use Phil\RulesBundle\Domain\Exception\RulesBundleExceptionInterface;
use ReflectionClass;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * A named rule as an attribute of Symfony Security: `rule:<name>` is granted when the rule holds for the facts the
 * application's providers give about the subject and the person signed in.
 *
 * ```twig
 * {% if is_granted('rule:course/intro-prerequisites', course) %}
 * ```
 *
 * The voter refuses — it never throws — when the rule is unknown, broken, passes a bound or two providers give the same
 * fact: a missing rule closes the door rather than opening it. A refusal carries the rule name and the reason codes of
 * the leaves that decided, never their details.
 *
 * @extends Voter<string, mixed>
 */
final class RuleVoter extends Voter
{
    public const string PREFIX = 'rule:';

    public function __construct(
        private readonly RuleBook $rules,
        private readonly ScopeFacts $facts,
    ) {
    }

    /**
     * The attribute of a named rule, `rule:<name>`.
     */
    public static function attribute(string $name): string
    {
        return self::PREFIX.$name;
    }

    #[Override]
    public function supportsAttribute(string $attribute): bool
    {
        return \strlen($attribute) > \strlen(self::PREFIX) && str_starts_with($attribute, self::PREFIX);
    }

    #[Override]
    public function supportsType(string $subjectType): bool
    {
        return true;
    }

    #[Override]
    protected function supports(string $attribute, mixed $subject): bool
    {
        return $this->supportsAttribute($attribute);
    }

    #[Override]
    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $name = substr($attribute, \strlen(self::PREFIX));
        $user = $token->getUserIdentifier();

        try {
            $facts = $this->facts->of($this->rules->scopeOf($name), $subject, '' === $user ? null : $user);
            $result = $this->rules->evaluate($name, $facts);
        } catch (RulesBundleExceptionInterface|RulesException $exception) {
            $vote?->addReason(\sprintf('Rule "%s": not evaluated (%s).', $name, new ReflectionClass($exception)->getShortName()));

            return false;
        }

        if (!$result->passed) {
            $codes = array_unique(array_map(static fn (Step $step): string => $step->reason ?? $step->path, $result->explanation()));
            $vote?->addReason(\sprintf('Rule "%s": failed (%s).', $name, implode(', ', $codes)));
        }

        return $result->passed;
    }
}
