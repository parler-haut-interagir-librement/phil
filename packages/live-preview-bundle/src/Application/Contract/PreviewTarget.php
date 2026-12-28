<?php

declare(strict_types=1);

namespace Phil\LivePreviewBundle\Application\Contract;

use Phil\LivePreviewBundle\Application\PreviewMode;
use Phil\LivePreviewBundle\Application\PreviewPage;
use Phil\LivePreviewBundle\Application\PreviewRequest;

/**
 * A kind of content shown while it is edited: an article, an event, a newsletter. The application writes one for each
 * kind; a service that implements this interface is registered on its own.
 */
interface PreviewTarget
{
    /**
     * The name of the target in the panel and in the address of its previews: letters, digits, `_` and `-`.
     */
    public function name(): string;

    /**
     * What the content can be shown as, the first by default: its page, its sharing card, its email.
     *
     * @return non-empty-list<PreviewMode>
     */
    public function modes(): array;

    /**
     * The content to show, a new one when `$id` is null, or null when there is none. The access to it is checked
     * before `render()` is called.
     */
    public function subject(?string $id): ?object;

    /**
     * The whole HTML document of the content with the input of its form. Nothing is saved: put the input in a copy, or
     * in an object Doctrine does not manage, and never call `flush()`.
     */
    public function render(object $subject, PreviewRequest $request): PreviewPage;
}
