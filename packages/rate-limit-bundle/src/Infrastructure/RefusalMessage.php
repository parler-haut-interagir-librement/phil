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
            return $translator->trans($message, ['%seconds%' => (string) $seconds, '%count%' => $seconds], self::DOMAIN);
        }

        return strtr($message, 1 === $seconds ? ['%seconds% seconds' => '1 second'] : ['%seconds%' => (string) $seconds]);
    }
}
