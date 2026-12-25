<?php

declare(strict_types=1);

namespace Phil\Credits\Export;

use Phil\Credits\Attribution;
use Phil\Credits\Contributor;
use Phil\Credits\ContributorKind;
use Phil\Credits\Credits;
use Phil\Credits\LocalizedText;
use Phil\Credits\Relator;
use Phil\Credits\Rights;
use Phil\Credits\Terms;

/**
 * The credits as properties of a schema.org `CreativeWork`, or of one of its kinds, for the JSON-LD of its page. The
 * arrays are those `Node::withProperties()` of phil/structured-data takes, and `json_encode()` too.
 */
final class SchemaOrgCredits
{
    /**
     * Authors, editors, translators and the other roles schema.org has a property for are written under it; every other
     * role is a `contributor` through a `Role` that names it. A named role keeps its words the same way, under the
     * property of its nearest code. Rights to confirm write no licence.
     *
     * @param list<Relator> $creators the roles written as `creator` when schema.org has no property for them
     *
     * @return array<string, mixed>
     */
    public static function properties(Credits $credits, Terms $terms, array $creators = Credits::CREATORS): array
    {
        $properties = [];

        foreach ($credits->contributors() as $credited) {
            $node = self::contributor($credited->contributor);
            $plain = [];

            foreach ($credited->roles as $role) {
                $property = self::property($role->relator, $credited->contributor->kind, $creators);

                if (null === $property || $role->label instanceof LocalizedText) {
                    $property ??= 'contributor';
                    $properties[$property][] = ['@type' => 'Role', 'roleName' => $role->text($terms), $property => $node];
                } elseif (!\in_array($property, $plain, true)) {
                    // Two roles may share a property, such as two of the creators.
                    $plain[] = $property;
                    $properties[$property][] = $node;
                }
            }
        }

        $parts = array_map(static fn (Attribution $attribution): array => [
            '@type' => 'CreativeWork',
            ...self::filled(['name' => $attribution->title, 'url' => $attribution->url]),
            'creditText' => $attribution->mention,
            ...self::rights($attribution->rights),
        ], $credits->attributions);

        return [...$properties, ...self::rights($credits->rights), ...([] === $parts ? [] : ['hasPart' => $parts])];
    }

    /**
     * @param list<Relator> $creators
     */
    private static function property(?Relator $relator, ContributorKind $kind, array $creators): ?string
    {
        return match (true) {
            Relator::Author === $relator => 'author',
            Relator::Creator === $relator => 'creator',
            // schema.org takes a person only.
            Relator::Editor === $relator && ContributorKind::Person === $kind => 'editor',
            Relator::Translator === $relator => 'translator',
            Relator::Publisher === $relator => 'publisher',
            Relator::Producer === $relator => 'producer',
            Relator::Sponsor === $relator => 'sponsor',
            Relator::Funder === $relator => 'funder',
            default => \in_array($relator, $creators, true) ? 'creator' : null,
        };
    }

    /**
     * @return array<string, string>
     */
    private static function contributor(Contributor $contributor): array
    {
        return [
            '@type' => ContributorKind::Person === $contributor->kind ? 'Person' : 'Organization',
            'name' => $contributor->name,
            ...self::filled(['url' => $contributor->url]),
        ];
    }

    /**
     * @return array<string, int|string>
     */
    private static function rights(Rights $rights): array
    {
        return self::filled([
            'copyrightNotice' => $rights->notice(),
            'copyrightYear' => $rights->year,
            'license' => $rights->license?->url,
        ]);
    }

    /**
     * @template T of int|string
     *
     * @param array<string, T|null> $properties
     *
     * @return array<string, T>
     */
    private static function filled(array $properties): array
    {
        return array_filter($properties, static fn (int|string|null $value): bool => null !== $value);
    }
}
