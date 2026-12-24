<?php

declare(strict_types=1);

namespace Phil\NewsletterBundle\Domain\ValueObject;

use Phil\NewsletterBundle\Domain\Enum\ConsentSource;
use Phil\NewsletterBundle\Domain\Enum\ImpliedConsent;
use Phil\NewsletterBundle\Domain\Exception\InvalidNewsletterValue;

/**
 * What proves a consent: where it was given, the text the person read as they gave it, and the version of the form that
 * showed it; or, without a text, why the consent is implied. With neither, the record proves when and where only.
 */
final readonly class ConsentEvidence
{
    /** The longest text kept, in characters. */
    public const int MAX_WORDING = 2000;

    /** The longest version kept, in characters. */
    public const int MAX_VERSION = 64;

    public function __construct(
        public ConsentSource $source,
        public ?string $wording = null,
        public ?string $formVersion = null,
        public ?ImpliedConsent $implied = null,
    ) {
        foreach (['text' => [$wording, self::MAX_WORDING], 'form version' => [$formVersion, self::MAX_VERSION]] as $part => [$value, $limit]) {
            if (null !== $value && ('' === trim($value) || !mb_check_encoding($value, 'UTF-8') || mb_strlen($value, 'UTF-8') > $limit)) {
                throw InvalidNewsletterValue::because(\sprintf('The %s of a consent is UTF-8 text of 1 to %d characters.', $part, $limit));
            }
        }

        if (null !== $wording && $implied instanceof ImpliedConsent) {
            throw InvalidNewsletterValue::because('A consent is express, with the text the person agreed to, or implied, with its reason: not both.');
        }
    }

    public function provesConsent(): bool
    {
        return null !== $this->wording || $this->implied instanceof ImpliedConsent;
    }
}
