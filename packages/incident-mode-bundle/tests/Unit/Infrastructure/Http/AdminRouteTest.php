<?php

declare(strict_types=1);

namespace Phil\IncidentModeBundle\Tests\Unit\Infrastructure\Http;

use Phil\IncidentModeBundle\Infrastructure\Http\IncidentAdminController;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Routing\Route;

#[CoversClass(IncidentAdminController::class)]
final class AdminRouteTest extends TestCase
{
    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function paths(): iterable
    {
        yield 'a UUID v7' => ['/01890a5d-ac96-774b-bcce-b302099a8057/lift', true];
        yield '32 hexadecimal characters of before 0.2.1' => ['/0123456789abcdef0123456789abcdef/lift', true];
        yield 'a capital UUID' => ['/01890A5D-AC96-774B-BCCE-B302099A8057/lift', false];
        yield '31 hexadecimal characters' => ['/0123456789abcdef0123456789abcde/lift', false];
        yield 'a UUID and a suffix' => ['/01890a5d-ac96-774b-bcce-b302099a8057x/lift', false];
    }

    #[DataProvider('paths')]
    public function testThePathOfAnIncidentTakesAUuidOrAnIdentifierOfBefore(string $path, bool $matches): void
    {
        $regex = new Route('/{id}/lift', requirements: ['id' => IncidentAdminController::ID])->compile()->getRegex();

        self::assertSame($matches, 1 === preg_match($regex, $path));
    }
}
