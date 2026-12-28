<?php

declare(strict_types=1);

namespace Phil\ContentArchive\Contract;

/**
 * What the person who imports may match with an item of an archive, implemented by the application, which knows their
 * rights: a match lets them update a record, or point to it. Asked at the preview, then again at the import.
 */
interface MatchPolicyInterface
{
    /**
     * Also asked for a record that does not exist: a refusal does not say so.
     */
    public function canMatch(string $kind, string $targetId): bool;
}
