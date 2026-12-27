<?php

declare(strict_types=1);

namespace Phil\LivePreviewBundle\Application;

/**
 * What is previewed: the mode, the content and the input of its form, as a submitted form gives it.
 */
final readonly class PreviewRequest
{
    /**
     * @param ?string                 $id     the identifier of the content, or null for a new one
     * @param array<array-key, mixed> $data   the input: strings, or arrays of them, never checked nor validated
     * @param string                  $locale the locale of the person who edits
     */
    public function __construct(
        public PreviewMode $mode,
        public ?string $id,
        public array $data,
        public string $locale,
    ) {
    }

    /**
     * The input of one form, by its name; empty when it sent none.
     *
     * @return array<array-key, mixed>
     */
    public function form(string $name): array
    {
        $data = $this->data[$name] ?? null;

        return \is_array($data) ? $data : [];
    }
}
