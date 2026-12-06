<?php

declare(strict_types=1);

namespace Phil\PrivacyBundle\Tests\Unit\Domain;

use Phil\PrivacyBundle\Domain\Identifier;
use Phil\PrivacyBundle\Infrastructure\Routing\PrivacyRoutes;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Routing\Route;

#[CoversClass(Identifier::class)]
#[CoversClass(PrivacyRoutes::class)]
final class IdentifierTest extends TestCase
{
    public function testANewIdentifierIsAUuidVersion7(): void
    {
        $id = Identifier::generate();

        self::assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $id);
        self::assertSame(Identifier::MAX_LENGTH, \strlen($id));
        self::assertNotSame($id, Identifier::generate());
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function identifiers(): iterable
    {
        yield 'a UUID v7' => ['01890a5d-ac96-774b-bcce-b302099a8057', true];
        yield '32 hexadecimal characters of before 0.4.4' => ['0123456789abcdef0123456789abcdef', true];
        yield 'a capital UUID' => ['01890A5D-AC96-774B-BCCE-B302099A8057', false];
        yield '31 hexadecimal characters' => ['0123456789abcdef0123456789abcde', false];
        yield '33 hexadecimal characters' => ['0123456789abcdef0123456789abcdef0', false];
        yield 'a UUID and a suffix' => ['01890a5d-ac96-774b-bcce-b302099a8057x', false];
        yield 'a prefix and a UUID' => ['x01890a5d-ac96-774b-bcce-b302099a8057', false];
    }

    #[DataProvider('identifiers')]
    public function testThePatternTakesAUuidOrAnIdentifierOfBefore(string $id, bool $taken): void
    {
        self::assertSame($taken, 1 === preg_match(Identifier::PATTERN, $id));
    }

    public function testThePatternRefusesAFinalLineFeed(): void
    {
        self::assertDoesNotMatchRegularExpression(Identifier::PATTERN, "01890a5d-ac96-774b-bcce-b302099a8057\n");
        self::assertDoesNotMatchRegularExpression(Identifier::PATTERN, "0123456789abcdef0123456789abcdef\n");
    }

    #[DataProvider('identifiers')]
    public function testThePathsTakeAUuidOrAnIdentifierOfBefore(string $id, bool $taken): void
    {
        $regex = new Route('/request/{id}', requirements: ['id' => PrivacyRoutes::ID])->compile()->getRegex();

        self::assertSame($taken, 1 === preg_match($regex, '/request/'.$id));
    }
}
