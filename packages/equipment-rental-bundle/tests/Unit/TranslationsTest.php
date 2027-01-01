<?php

declare(strict_types=1);

namespace Phil\EquipmentRentalBundle\Tests\Unit;

use MessageFormatter;
use Phil\EquipmentRental\PieceCondition;
use Phil\EquipmentRental\RentalStatus;
use Phil\Reservation\ViolationCode;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversNothing]
final class TranslationsTest extends TestCase
{
    #[DataProvider('domains')]
    public function testEveryMessageIsInBothLanguages(string $domain): void
    {
        self::assertSame(array_keys($this->messages($domain, 'en')), array_keys($this->messages($domain, 'fr')));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function domains(): iterable
    {
        yield 'pages' => ['phil_equipment_rental+intl-icu'];
        yield 'forms' => ['validators'];
    }

    #[DataProvider('locales')]
    public function testEveryMessageIsOneOfIcu(string $locale): void
    {
        foreach ($this->messages('phil_equipment_rental+intl-icu', $locale) as $key => $message) {
            self::assertNotNull(MessageFormatter::create($locale, $message), $key);
        }
    }

    #[DataProvider('locales')]
    public function testEveryStateConditionAndRefusalHasItsWords(string $locale): void
    {
        $messages = $this->messages('phil_equipment_rental+intl-icu', $locale);

        foreach ([['status', RentalStatus::cases()], ['condition', PieceCondition::cases()], ['refusal', ViolationCode::cases()]] as [$prefix, $cases]) {
            foreach ($cases as $case) {
                self::assertArrayHasKey($prefix.'.'.$case->value, $messages);
            }
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function locales(): iterable
    {
        yield 'English' => ['en'];
        yield 'French' => ['fr'];
    }

    /**
     * @return array<string, string>
     */
    private function messages(string $domain, string $locale): array
    {
        /** @var array<string, string> $messages */
        $messages = require \dirname(__DIR__, 2).'/translations/'.$domain.'.'.$locale.'.php';

        return $messages;
    }
}
