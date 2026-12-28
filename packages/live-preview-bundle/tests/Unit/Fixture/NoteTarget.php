<?php

declare(strict_types=1);

namespace Phil\LivePreviewBundle\Tests\Unit\Fixture;

use Override;
use Phil\LivePreviewBundle\Application\Contract\PreviewTarget;
use Phil\LivePreviewBundle\Application\PreviewMode;
use Phil\LivePreviewBundle\Application\PreviewPage;
use Phil\LivePreviewBundle\Application\PreviewRequest;
use stdClass;

/**
 * A target without a form, which shows the `text` it is given, else its own HTML: its only note is `1`, and a new one is allowed.
 */
final class NoteTarget implements PreviewTarget
{
    /** @var list<PreviewRequest> */
    public array $rendered = [];

    public function __construct(private readonly string $name = 'note', private readonly string $html = '')
    {
    }

    #[Override]
    public function name(): string
    {
        return $this->name;
    }

    #[Override]
    public function modes(): array
    {
        return [new PreviewMode('page', 'Page'), new PreviewMode('email', 'Email', checked: false)];
    }

    #[Override]
    public function subject(?string $id): ?object
    {
        return \in_array($id, [null, '1'], true) ? new stdClass() : null;
    }

    #[Override]
    public function render(object $subject, PreviewRequest $request): PreviewPage
    {
        $this->rendered[] = $request;
        $text = $request->data['text'] ?? $this->html;

        return new PreviewPage(\is_string($text) ? $text : '');
    }
}
