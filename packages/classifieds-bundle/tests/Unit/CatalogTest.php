<?php

declare(strict_types=1);

namespace Phil\ClassifiedsBundle\Tests\Unit;

use BackedEnum;
use Phil\ClassifiedsBundle\Domain\DeclineReason;
use Phil\ClassifiedsBundle\Domain\Exception\AdProblem;
use Phil\ClassifiedsBundle\Domain\Outcome;
use Phil\ClassifiedsBundle\Domain\PriceKind;
use Phil\Listings\ListingStatus;
use Phil\Listings\Refusal;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Every value a page shows has its sentence, those of phil/listings included.
 */
#[CoversNothing]
final class CatalogTest extends TestCase
{
    #[DataProvider('languages')]
    public function testEveryValueHasItsSentence(string $language): void
    {
        $catalog = require __DIR__.'/../../translations/phil_classifieds+intl-icu.'.$language.'.php';
        self::assertIsArray($catalog);
        $values = [
            'problem' => AdProblem::cases(),
            'price' => array_filter(PriceKind::cases(), static fn (PriceKind $kind): bool => PriceKind::Amount !== $kind),
            'outcome' => Outcome::cases(),
            'decline' => DeclineReason::cases(),
            'status' => ListingStatus::cases(),
            'refusal' => Refusal::cases(),
        ];

        foreach ($values as $prefix => $cases) {
            self::assertEqualsCanonicalizing(
                array_map(static fn (BackedEnum $case): string => $prefix.'.'.$case->value, array_values($cases)),
                array_values(array_filter(array_keys($catalog), static fn (int|string $key): bool => str_starts_with((string) $key, $prefix.'.'))),
            );
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function languages(): iterable
    {
        yield 'English' => ['en'];

        yield 'French' => ['fr'];
    }
}
