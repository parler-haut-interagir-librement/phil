<?php

declare(strict_types=1);

namespace Phil\LivePreviewBundle\Application;

/**
 * The attributes that lead from an element of a preview to its field or block. They are written only while the bundle
 * renders a preview: the published page never carries them.
 */
final class PreviewMarkers
{
    private int $depth = 0;

    public function isActive(): bool
    {
        return $this->depth > 0;
    }

    /**
     * What the callback returns, the markers written while it runs, even when it throws.
     *
     * @template T
     *
     * @param callable(): T $render
     *
     * @return T
     */
    public function during(callable $render): mixed
    {
        ++$this->depth;

        try {
            return $render();
        } finally {
            --$this->depth;
        }
    }

    /**
     * The attribute of an element that shows a field, by the full name of the field, such as `article[title]`; empty
     * outside a preview.
     */
    public function field(string $name): string
    {
        return $this->attribute('data-preview-field', $name);
    }

    /**
     * The attribute of an element that shows a block, by its identifier, null for a new one, and the full name of the
     * field that holds it, if any; empty outside a preview.
     */
    public function block(?string $id, ?string $field = null): string
    {
        return (null === $id ? '' : $this->attribute('data-preview-block', $id)).(null === $field ? '' : $this->field($field));
    }

    private function attribute(string $attribute, string $value): string
    {
        return $this->isActive() ? \sprintf(' %s="%s"', $attribute, htmlspecialchars($value, \ENT_QUOTES | \ENT_SUBSTITUTE, 'UTF-8')) : '';
    }
}
