<?php

declare(strict_types=1);

namespace Phil\SecretSantaBundle\Application;

/**
 * What an exchange keeps on one person, opened for them. It names nobody else.
 */
final readonly class PersonalPart
{
    /**
     * @param list<QuestionView> $asked    the questions the person asked their receiver
     * @param list<QuestionView> $received the questions asked of the person
     */
    public function __construct(
        public string $exchange,
        public bool $organizes,
        public bool $takesPart,
        public ?string $address,
        public array $asked,
        public array $received,
    ) {
    }
}
