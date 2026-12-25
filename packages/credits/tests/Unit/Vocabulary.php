<?php

declare(strict_types=1);

namespace Phil\Credits\Tests\Unit;

use Phil\CreationDisclosure\GenerativeAi;
use Phil\CreationDisclosure\Part;
use Phil\Credits\Relator;
use Phil\Credits\StandardGroup;
use Phil\Credits\Terms;

/**
 * The terms an application builds for another language: the English words, but for those given.
 */
final class Vocabulary
{
    /**
     * @param array<string, string>|null $parts
     * @param array<string, string>|null $generativeAi
     * @param array<string, string>|null $roles
     * @param array<string, string>|null $groups
     */
    public static function terms(string $language, ?array $parts = null, ?array $generativeAi = null, ?array $roles = null, ?array $groups = null): Terms
    {
        $english = Terms::english();

        return new Terms(
            $language,
            $english->and,
            $english->serialComma,
            $english->colon,
            $english->allRightsReserved,
            $english->licensedUnder,
            $english->usedWithPermission,
            $english->publicDomain,
            $english->termsNotStated,
            $english->changes,
            $english->rightsHeading,
            $english->attributionsHeading,
            $english->disclosureHeading,
            $parts ?? self::parts(),
            $generativeAi ?? array_combine(array_column(GenerativeAi::cases(), 'value'), array_map($english->generativeAi(...), GenerativeAi::cases())),
            $roles ?? array_combine(array_column(Relator::cases(), 'value'), array_map($english->role(...), Relator::cases())),
            $groups ?? array_combine(array_column(StandardGroup::cases(), 'value'), array_map($english->group(...), StandardGroup::cases())),
        );
    }

    /**
     * @return array<string, string>
     */
    public static function parts(): array
    {
        return array_combine(array_column(Part::cases(), 'value'), array_map(Terms::english()->part(...), Part::cases()));
    }
}
