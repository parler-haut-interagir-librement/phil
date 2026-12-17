<?php

declare(strict_types=1);

namespace Phil\GuardianConsentBundle\Infrastructure\Http;

use Symfony\Component\HttpFoundation\Request;

/**
 * The names of the features ticked in a posted form. A field shaped by hand, `features[x][]`, is left out rather
 * than handed to the library as a name.
 */
final class TickedFeatures
{
    /**
     * @return list<string>
     */
    public static function of(Request $request): array
    {
        $names = [];

        foreach ($request->request->all('features') as $name) {
            if (\is_string($name)) {
                $names[] = $name;
            }
        }

        return $names;
    }
}
