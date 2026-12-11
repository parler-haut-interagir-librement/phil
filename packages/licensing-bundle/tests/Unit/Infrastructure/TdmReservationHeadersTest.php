<?php

declare(strict_types=1);

namespace Phil\LicensingBundle\Tests\Unit\Infrastructure;

use Phil\LicensingBundle\Application\DataMiningReservations;
use Phil\LicensingBundle\Domain\Catalog\DataMining;
use Phil\LicensingBundle\Domain\Catalog\LicenseCatalog;
use Phil\LicensingBundle\Domain\Contract\Licensable;
use Phil\LicensingBundle\Domain\ValueObject\DataMiningReservation;
use Phil\LicensingBundle\Domain\ValueObject\SubjectReference;
use Phil\LicensingBundle\Infrastructure\Http\TdmReservationHeaders;
use Phil\LicensingBundle\Tests\Unit\Support\Declarations;
use Phil\LicensingBundle\Tests\Unit\Support\InMemoryDeclarations;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;

#[CoversClass(TdmReservationHeaders::class)]
final class TdmReservationHeadersTest extends TestCase
{
    public function testTheResponseOfAWorkCarriesItsReservation(): void
    {
        self::assertSame('_licensing_subject', TdmReservationHeaders::ATTRIBUTE);
        self::assertSame(['1', 'https://example.com/p.json'], $this->headers(SubjectReference::of('book', '1')));
        self::assertSame(['1', 'https://example.com/p.json'], $this->headers(Declarations::of(LicenseCatalog::ORC, '9')));
        self::assertSame(['0', null], $this->headers(new class implements Licensable {
            public function licenseSubject(): SubjectReference
            {
                return SubjectReference::of('book', '2');
            }
        }));
    }

    public function testNothingIsWrittenWhenNothingIsSaid(): void
    {
        self::assertSame([null, null], $this->headers(SubjectReference::of('book', '3')));
    }

    public function testOnlyTheMainResponseOfANamedWorkCarriesIt(): void
    {
        self::assertSame([null, null], $this->headers(null));
        self::assertSame([null, null], $this->headers('book:1'));
        self::assertSame([null, null], $this->headers(SubjectReference::of('book', '1'), HttpKernelInterface::SUB_REQUEST));
    }

    public function testAResponseKeepsItsOwnReservation(): void
    {
        $response = new Response();
        $response->headers->set('tdm-reservation', '0');

        self::assertSame(['0', null], $this->headers(SubjectReference::of('book', '1'), response: $response));
    }

    /**
     * @return array{string|null, string|null}
     */
    private function headers(mixed $subject, int $type = HttpKernelInterface::MAIN_REQUEST, Response $response = new Response()): array
    {
        $declarations = new InMemoryDeclarations();
        $allowed = Declarations::of(LicenseCatalog::ORC, '2');
        $allowed->reserveDataMining(DataMiningReservation::of(DataMining::Allowed), Declarations::at());

        $declarations->add($allowed);
        $unspecified = Declarations::of(LicenseCatalog::ORC, '3');
        $unspecified->reserveDataMining(DataMiningReservation::unspecified(), Declarations::at());

        $declarations->add($unspecified);

        $request = new Request();
        $request->attributes->set(TdmReservationHeaders::ATTRIBUTE, $subject);

        $kernel = self::createStub(HttpKernelInterface::class);
        $listener = new TdmReservationHeaders(new DataMiningReservations(DataMiningReservation::of(DataMining::Prohibited, 'https://example.com/p.json'), $declarations));

        $listener(new ResponseEvent($kernel, $request, $type, $response));

        return [$response->headers->get('tdm-reservation'), $response->headers->get('tdm-policy')];
    }
}
