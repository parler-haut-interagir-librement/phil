<?php

declare(strict_types=1);

namespace Phil\ContentTemplates\Syntax;

/**
 * A block of a UJO body: its data with each text parsed and each nested block read, its tunes as written, and, from
 * its `template` tune, whether it is kept on a condition — `if`, `unless` — or repeated for each row — `each`.
 *
 * @internal
 */
final readonly class UjoBlock
{
    /**
     * @param array<array-key, mixed> $data  `UjoText` for a text, `UjoBlock` for a nested block, arrays and scalars
     * @param array<string, mixed>    $tunes
     * @param ?string                 $kind  `if`, `unless`, `each`, or null for a block always written once
     */
    public function __construct(
        public string $id,
        public string $type,
        public array $data,
        public array $tunes,
        public ?string $kind,
        public string $path,
    ) {
    }
}
