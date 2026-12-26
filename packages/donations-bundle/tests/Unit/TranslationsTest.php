<?php

declare(strict_types=1);

namespace Phil\DonationsBundle\Tests\Unit;

use Phil\DonationsBundle\Tests\Unit\Infrastructure\Catalogues;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

#[CoversNothing]
final class TranslationsTest extends TestCase
{
    public function testBothLanguagesSayTheSameThings(): void
    {
        self::assertSame($this->parameters('en'), $this->parameters('fr'));
    }

    /**
     * @return array<string, list<string>> the parameters of each message
     */
    private function parameters(string $language): array
    {
        $catalogue = require Catalogues::path($language);
        self::assertIsArray($catalogue);
        $parameters = [];

        foreach ($catalogue as $key => $message) {
            self::assertIsString($message);
            preg_match_all('/%[a-z]+%/', $message, $found);
            sort($found[0]);
            $parameters[(string) $key] = $found[0];
        }

        return $parameters;
    }
}
