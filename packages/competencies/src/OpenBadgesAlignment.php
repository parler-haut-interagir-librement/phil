<?php

declare(strict_types=1);

namespace Phil\Competencies;

use Phil\Competencies\Exception\InvalidFramework;
use Phil\Url\Url;

/**
 * The `alignment` entries of an Open Badges 3.0 achievement that recognizes competencies of a framework: for each, its
 * name, its URL, its description, the framework's title, its code, and its type — `CFItem` for a competency read from a
 * CASE package, `ceasn:Competency` for any other. Only a competency with a URL has an alignment: the standard requires
 * one.
 */
final class OpenBadgesAlignment
{
    private function __construct()
    {
    }

    /**
     * @return array<string, mixed>
     *
     * @throws InvalidFramework when the competency has no URL
     */
    public static function of(Framework $framework, string $competencyId): array
    {
        $competency = $framework->get($competencyId);

        if (!$competency->uri instanceof Url) {
            throw InvalidFramework::because(\sprintf('the competency "%s" has no URL, which an Open Badges alignment requires', $competencyId));
        }

        $alignment = [
            'type' => ['Alignment'],
            'targetName' => $competency->name,
            'targetUrl' => $competency->uri->toString(),
        ];

        if ('' !== $competency->description) {
            $alignment['targetDescription'] = $competency->description;
        }

        $alignment['targetFramework'] = $framework->title;

        if ('' !== $competency->code) {
            $alignment['targetCode'] = $competency->code;
        }

        $alignment['targetType'] = Origin::Case === $framework->origin ? 'CFItem' : 'ceasn:Competency';

        return $alignment;
    }

    /**
     * The alignments of several competencies, in the order given, each once.
     *
     * @param list<string> $competencyIds
     *
     * @return list<array<string, mixed>>
     *
     * @throws InvalidFramework when one of them has no URL
     */
    public static function ofAll(Framework $framework, array $competencyIds): array
    {
        return array_map(static fn (string $id): array => self::of($framework, $id), array_values(array_unique($competencyIds)));
    }
}
