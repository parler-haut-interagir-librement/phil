<?php

declare(strict_types=1);

namespace Phil\JsonCanvas\Node;

use Phil\JsonCanvas\Color;
use Phil\JsonCanvas\Exception\InvalidCanvas;
use Phil\JsonCanvas\Rectangle;

/**
 * A node that shows a file — an image, a note, a PDF — by its path, with an optional heading or block of it.
 */
final readonly class FileNode extends Node
{
    public const string TYPE = 'file';

    /**
     * The fields of the format proper to the type, besides those of every node.
     *
     * @var list<string>
     */
    public const array FIELDS = ['file', 'subpath'];

    /**
     * @param string|null              $subpath a heading or a block of the file, starting with "#"
     * @param array<int|string, mixed> $extra
     *
     * @throws InvalidCanvas when the path is empty or the subpath does not start with "#"
     */
    public function __construct(
        string $id,
        Rectangle $box,
        public string $file,
        public ?string $subpath = null,
        ?Color $color = null,
        array $extra = [],
    ) {
        if ('' === $file) {
            throw InvalidCanvas::at('file', 'the path is never empty');
        }

        if (null !== $subpath && !str_starts_with($subpath, '#')) {
            throw InvalidCanvas::at('subpath', 'a subpath starts with "#"');
        }

        parent::__construct($id, $box, $color, $extra);
    }

    /**
     * Whether the path stays inside the folder the canvas is read from: relative, with no ".." segment, no scheme
     * and no NUL byte. A canvas comes from anywhere: resolve only such a path, and still within that folder.
     */
    public function hasConfinedPath(): bool
    {
        return 1 !== preg_match('~^[/\\\\]|^[A-Za-z][A-Za-z0-9+.-]*:|(?:^|[/\\\\])\.\.(?:[/\\\\]|$)|\x00~', $this->file);
    }

    public function type(): string
    {
        return self::TYPE;
    }

    protected function ownFields(): array
    {
        return null === $this->subpath ? ['file' => $this->file] : ['file' => $this->file, 'subpath' => $this->subpath];
    }
}
