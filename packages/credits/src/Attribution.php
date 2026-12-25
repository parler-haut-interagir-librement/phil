<?php

declare(strict_types=1);

namespace Phil\Credits;

use Phil\Credits\Exception\InvalidCredits;
use Phil\Credits\Internal\Text;

/**
 * A work of someone else used in this one — a photo, a font, a map, a text: the credit line as its author asks for it,
 * and, apart from it, the terms of its reuse. The credit line is enough to publish; terms to confirm stay marked.
 */
final readonly class Attribution
{
    public const int MENTION = 500;

    public const int TITLE = 300;

    private function __construct(
        public string $id,
        public string $mention,
        public Rights $rights,
        public ?string $title,
        public ?string $url,
        public ?LocalizedText $changes,
    ) {
    }

    /**
     * @param string             $mention such as "Photo: Ann Writer / Agence Nord"
     * @param Rights|null        $rights  to confirm when null
     * @param string|null        $url     where the work was found
     * @param LocalizedText|null $changes what was changed, which most free licences ask to say
     *
     * @throws InvalidCredits
     */
    public static function of(string $id, string $mention, ?Rights $rights = null, ?string $title = null, ?string $url = null, ?LocalizedText $changes = null): self
    {
        return new self(
            Text::id($id, 'attribution id'),
            Text::line($mention, 'credit line', self::MENTION),
            $rights ?? Rights::toConfirm(),
            null === $title ? null : Text::line($title, 'title of the work used', self::TITLE),
            null === $url ? null : Text::url($url, 'address of the work used'),
            $changes,
        );
    }

    public function withRights(Rights $rights): self
    {
        return new self($this->id, $this->mention, $rights, $this->title, $this->url, $this->changes);
    }
}
