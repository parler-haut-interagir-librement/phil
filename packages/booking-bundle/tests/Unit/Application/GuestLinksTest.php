<?php

declare(strict_types=1);

namespace Phil\BookingBundle\Tests\Unit\Application;

use Phil\BookingBundle\Application\GuestLinks;
use Phil\BookingBundle\Domain\Exception\InvalidDefinition;
use Phil\BookingBundle\Domain\Model\BookingLink;
use Phil\BookingBundle\Domain\Model\TimeProposal;
use Phil\BookingBundle\Tests\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\Loader\PhpFileLoader;
use Symfony\Component\Routing\RequestContext;

#[CoversClass(GuestLinks::class)]
final class GuestLinksTest extends TestCase
{
    private const string SECRET = 'sixteen bytes ok';

    public function testTheAddressesAreAbsoluteAndSigned(): void
    {
        $links = $this->links();
        $link = BookingLink::create('private', 1, World::at('2027-03-10 00:00'), World::at('2027-03-01 07:00'));
        $proposal = TimeProposal::create('private', 30, [World::at('2027-03-03 10:00')], World::at('2027-03-02 00:00'), World::at('2027-03-01 07:00'));
        $id = '0193a0c4-7f1e-7b55-9a8e-3c1d2e4f5a6b';
        $signature = $links->appointmentSignature($id);

        self::assertSame('http://localhost/consultation', $links->page('consultation'));
        self::assertSame('http://localhost/appointment/'.$id.'/'.$signature, $links->appointment($id));
        self::assertSame('http://localhost/appointment/'.$id.'/'.$signature.'/move', $links->appointment($id, GuestLinks::MOVE));
        self::assertTrue($links->opensAppointment($id, $signature));

        parse_str((string) parse_url($links->privatePage($link), \PHP_URL_QUERY), $query);
        self::assertSame('/private', parse_url($links->privatePage($link), \PHP_URL_PATH));
        self::assertSame($link->id, $query['link'] ?? null);
        self::assertIsString($query['signature'] ?? null);
        self::assertTrue($links->opensLink($link->id, $query['signature']));

        self::assertMatchesRegularExpression('~^http://localhost/proposal/'.$proposal->id.'/[0-9a-f]{64}$~', $links->proposal($proposal));
        self::assertTrue($links->opensProposal($proposal->id, substr($links->proposal($proposal), -64)));
    }

    public function testASignatureOpensOneThingOnly(): void
    {
        $links = $this->links();
        $signature = $links->appointmentSignature('a');

        self::assertSame([false, false, false, false, false, false], [
            $links->opensLink('a', $signature),
            $links->opensProposal('a', $signature),
            $links->opensAppointment('b', $signature),
            $links->opensAppointment('a', strtoupper($signature)),
            $links->opensAppointment('a', ''),
            $this->links('another secret of 16')->opensAppointment('a', $signature),
        ]);
    }

    public function testTheKeyIsDerivedFromTheSecret(): void
    {
        self::assertSame(hash_hmac('sha256', "appointment\na", hash_hkdf('sha256', self::SECRET, 32, 'phil_booking.guest_links')), $this->links()->appointmentSignature('a'));
    }

    public function testAShortSecretIsRefused(): void
    {
        $this->expectExceptionObject(InvalidDefinition::because('The secret of the addresses has at least 16 bytes.'));

        $this->links('fifteen bytes !');
    }

    private function links(string $secret = self::SECRET): GuestLinks
    {
        return new GuestLinks(new UrlGenerator(new PhpFileLoader(new FileLocator(\dirname(__DIR__, 3).'/config'))->load('routes.php'), new RequestContext()), $secret);
    }
}
