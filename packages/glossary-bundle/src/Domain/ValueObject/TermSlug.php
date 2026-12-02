<?php

declare(strict_types=1);

namespace Phil\GlossaryBundle\Domain\ValueObject;

use Override;
use Phil\GlossaryBundle\Domain\Exception\InvalidTerm;
use Stringable;
use Symfony\Component\String\Slugger\AsciiSlugger;

/**
 * The anchor of a term on the glossary page and its key in its glossary: a lowercase ASCII letter or digit, then up to
 * 99 lowercase letters, digits or hyphens, as `isbn-13`. `fromLabel()` derives one from the words of a label.
 */
final readonly class TermSlug implements Stringable
{
    public const int MAX_LENGTH = 100;

    private const string PATTERN = '/^[a-z0-9][a-z0-9-]{0,99}$/D';

    private function __construct(
        public string $value,
    ) {
    }

    public static function of(string $value): self
    {
        if (1 !== preg_match(self::PATTERN, $value)) {
            throw InvalidTerm::because(\sprintf('A term slug is 1 to %d lowercase ASCII letters, digits or "-", starting with a letter or a digit; "%s" is not.', self::MAX_LENGTH, mb_substr($value, 0, 40)));
        }

        return new self($value);
    }

    /**
     * The slug of a label in the given locale, its letters folded to ASCII: `ISBN-13` gives `isbn-13`, `Société` gives
     * `societe`. A label with no letter nor digit left is refused.
     */
    public static function fromLabel(string $label, string $locale = 'en'): self
    {
        $slug = new AsciiSlugger($locale)->slug($label)->lower()->truncate(self::MAX_LENGTH)->trimEnd('-')->toString();

        return self::of($slug);
    }

    public function equals(self $other): bool
    {
        return $this->value === $other->value;
    }

    #[Override]
    public function __toString(): string
    {
        return $this->value;
    }
}
