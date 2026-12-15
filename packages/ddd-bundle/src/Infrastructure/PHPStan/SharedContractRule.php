<?php

declare(strict_types=1);

namespace Phil\DddBundle\Infrastructure\PHPStan;

use Phil\DddBundle\Domain\Attribute\SharedContract;
use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Node\InClassNode;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * `philDdd.sharedContractNotInterface`: `#[SharedContract]` on a class, an enum or a trait. A context shares a promise,
 * its interface, and keeps the implementation, which it may change without asking another context.
 *
 * @implements Rule<InClassNode>
 */
final class SharedContractRule implements Rule
{
    public function getNodeType(): string
    {
        return InClassNode::class;
    }

    /**
     * @return list<IdentifierRuleError>
     */
    public function processNode(Node $node, Scope $scope): array
    {
        $class = $node->getClassReflection();

        if ($class->isInterface() || [] === $class->getNativeReflection()->getAttributes(SharedContract::class)) {
            return [];
        }

        return [
            RuleErrorBuilder::message(\sprintf('%s carries #[SharedContract] but is not an interface: a context shares its interfaces only.', $class->getName()))
                ->identifier('philDdd.sharedContractNotInterface')
                ->build(),
        ];
    }
}
