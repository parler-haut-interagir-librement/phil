<?php

declare(strict_types=1);

namespace Phil\ContactFormBundle\Application;

use DateTimeImmutable;

/**
 * What proves that a visitor consented: the text beside the box they ticked, its version, the page it was on, and when.
 */
final readonly class ConsentProof
{
    /**
     * @param ?string $page the address of the page, without its query; `null` outside a request
     */
    public function __construct(
        public string $text,
        public string $version,
        public ?string $page,
        public DateTimeImmutable $at,
    ) {
    }
}
