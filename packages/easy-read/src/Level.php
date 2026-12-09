<?php

declare(strict_types=1);

namespace Phil\EasyRead;

/**
 * The two levels of a simpler version, kept apart because they answer different needs.
 *
 * - **Plain language** follows ISO 24495-1:2023 and CAN-ASC-3.1:2025 (Accessibility Standards Canada): a text the
 *   intended readers find, understand and use the first time, for the public at large. An editor validates it.
 * - **Easy read** follows the European easy-to-read rules of Inclusion Europe (FALC in French): shorter sentences, one
 *   idea per line, digits, no capitals or special characters, for readers with an intellectual disability or learning
 *   difficulties. It is validated only once people it is written for checked it, as those rules require.
 */
enum Level: string
{
    case PlainLanguage = 'plain-language';
    case EasyRead = 'easy-read';

    /**
     * Whether readers the version is written for must check it before it is validated.
     */
    public function requiresPanel(): bool
    {
        return self::EasyRead === $this;
    }
}
