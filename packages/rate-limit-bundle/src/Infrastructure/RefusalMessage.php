<?php

declare(strict_types=1);

namespace Phil\RateLimitBundle\Infrastructure;

use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The words of a refusal with the seconds to wait, in the singular or the plural.
 *
 * @internal
 */
final readonly class RefusalMessage
{
    public const string DOMAIN = 'phil_rate_limit';

    /**
     * @param string $message a key of the `phil_rate_limit` domain, which is the English text in the plural
     */
    public static function of(?TranslatorInterface $translator, string $message, int $seconds): string
    {
        if ($translator instanceof TranslatorInterface) {
            return $translator->trans($message, ['%seconds%' => $seconds, '%count%' => $seconds], self::DOMAIN);
        }

        return 1 === $seconds ? str_replace('%seconds% seconds', '1 second', $message) : str_replace('%seconds%', (string) $seconds, $message);
    }
}
