<?php

declare(strict_types=1);

namespace Phil\ReputationBundle\Tests\Unit;

use Phil\Reputation\ReputationRules;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * The English and the French say the same things, with the same variables, and each is used.
 */
#[CoversNothing]
final class TranslationsTest extends TestCase
{
    public function testTheTwoCatalogues(): void
    {
        [$english, $french] = array_map($this->catalogue(...), ['en', 'fr']);
        self::assertSame(array_keys($english), array_keys($french));

        foreach ($english as $key => $message) {
            self::assertSame($this->variables($message), $this->variables($french[$key]), $key);
        }

        foreach (array_keys(ReputationRules::default()->kinds) as $kind) {
            self::assertArrayHasKey('kind.'.$kind, $english);
        }
    }

    public function testEachMessageIsUsed(): void
    {
        $root = \dirname(__DIR__, 2);
        $code = (string) file_get_contents($root.'/src/Infrastructure/Moderation/ReportSerialVoting.php');

        foreach ((array) glob($root.'/templates/*.twig') as $template) {
            $code .= file_get_contents((string) $template);
        }

        foreach (array_keys($this->catalogue('en')) as $key) {
            // Two families are named by a variable.
            if (!str_starts_with($key, 'kind.') && 1 !== preg_match('/^correct\.(points|reason)_error$/D', $key)) {
                self::assertStringContainsString("'".$key."'", $code);
            }
        }
    }

    /**
     * @return array<string, string>
     */
    private function catalogue(string $locale): array
    {
        $catalogue = [];

        foreach ((array) require \dirname(__DIR__, 2).'/translations/phil_reputation.'.$locale.'.php' as $key => $message) {
            self::assertIsString($message);
            $catalogue[(string) $key] = $message;
        }

        return $catalogue;
    }

    /**
     * @return list<string>
     */
    private function variables(string $message): array
    {
        preg_match_all('/%[a-z]+%/', $message, $found);
        sort($found[0]);

        return $found[0];
    }
}
