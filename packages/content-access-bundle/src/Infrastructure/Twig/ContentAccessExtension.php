<?php

declare(strict_types=1);

namespace Phil\ContentAccessBundle\Infrastructure\Twig;

use Phil\ContentAccess\AccessPolicy;
use Phil\ContentAccess\Decision;
use Phil\ContentAccessBundle\Application\ContentAccess;
use Phil\ContentAccessBundle\Application\Contract\ProtectedContent;
use Twig\Attribute\AsTwigFunction;

/**
 * Content access in templates:
 *
 * - `content_access(content, facts = {})`: the decision for the viewer of the request, a `Decision`;
 * - `content_visible_blocks(decision, blocks)`: the blocks of a UJO (Universal JSON Output) document the decision lets
 *   through;
 * - `content_access_structured_data(content)`: the schema.org properties of the policy, to merge into the JSON-LD.
 *
 * A template renders only the blocks `content_visible_blocks()` gives: the reserved part is never in the page of a
 * viewer without the right, not even hidden.
 */
final readonly class ContentAccessExtension
{
    public function __construct(
        private ContentAccess $access,
    ) {
    }

    /**
     * @param array<string, mixed> $facts
     */
    #[AsTwigFunction(name: 'content_access')]
    public function decide(AccessPolicy|ProtectedContent $content, array $facts = []): Decision
    {
        return $this->access->decide($content, $facts);
    }

    /**
     * @param list<array<array-key, mixed>> $blocks
     *
     * @return list<array<array-key, mixed>>
     */
    #[AsTwigFunction(name: 'content_visible_blocks')]
    public function visibleBlocks(Decision $decision, array $blocks): array
    {
        return $this->access->visibleBlocks($decision, $blocks);
    }

    /**
     * @return array{isAccessibleForFree: bool, hasPart?: list<array{'@type': string, isAccessibleForFree: bool, cssSelector: string}>}
     */
    #[AsTwigFunction(name: 'content_access_structured_data')]
    public function structuredData(AccessPolicy|ProtectedContent $content): array
    {
        return $this->access->structuredData($content);
    }
}
