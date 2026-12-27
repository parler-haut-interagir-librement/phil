<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Domain\ValueObject;

use Phil\SpeakersBundle\Domain\Enum\Refusal;
use Phil\SpeakersBundle\Domain\Exception\InputRefused;
use Phil\SpeakersBundle\Domain\Text;

/**
 * What a speaker says of themselves, the same from one event to the next: plain text, never HTML.
 */
final readonly class SpeakerProfile
{
    public const int MAX_PRONOUNS = 40;

    public const int MAX_HEADLINE = 160;

    public const int MAX_BIOGRAPHY = 5000;

    public const int MAX_LINKS = 10;

    public string $name;

    public ?string $pronouns;

    public ?string $headline;

    public ?string $biography;

    /**
     * @param list<ProfileLink> $links
     *
     * @throws InputRefused when a value is empty where one is needed, or past its bound
     */
    public function __construct(
        string $name,
        ?string $pronouns = null,
        ?string $headline = null,
        ?string $biography = null,
        public array $links = [],
    ) {
        $this->name = Text::line($name, Text::MAX_NAME);
        $this->pronouns = Text::optionalLine($pronouns, self::MAX_PRONOUNS);
        $this->headline = Text::optionalLine($headline, self::MAX_HEADLINE);
        $this->biography = Text::optionalText($biography, self::MAX_BIOGRAPHY);

        if (\count($links) > self::MAX_LINKS) {
            throw InputRefused::because(Refusal::TooManyLinks, ['%max%' => self::MAX_LINKS]);
        }
    }
}
