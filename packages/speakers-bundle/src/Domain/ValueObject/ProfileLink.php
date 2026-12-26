<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Domain\ValueObject;

use Phil\SpeakersBundle\Domain\Enum\Refusal;
use Phil\SpeakersBundle\Domain\Exception\InputRefused;
use Phil\SpeakersBundle\Domain\Text;
use Phil\Url\Exception\UrlException;
use Phil\Url\Url;

/**
 * A web address with its label, in the canonical form of `phil/url`: `http` or `https`, on a public host name.
 */
final readonly class ProfileLink
{
    public const int MAX_LABEL = 80;

    public string $label;

    public string $url;

    /**
     * @throws InputRefused
     */
    public function __construct(string $label, string $url)
    {
        $this->label = Text::line($label, self::MAX_LABEL);
        $this->url = self::address($url);
    }

    /**
     * @throws InputRefused when it is not a web address
     */
    public static function address(string $url): string
    {
        try {
            return Url::fromString(trim($url))->toString();
        } catch (UrlException) {
            throw InputRefused::because(Refusal::Link);
        }
    }
}
