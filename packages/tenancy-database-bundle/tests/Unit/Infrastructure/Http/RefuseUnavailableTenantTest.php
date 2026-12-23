<?php

declare(strict_types=1);

namespace Phil\TenancyDatabaseBundle\Tests\Unit\Infrastructure\Http;

use Phil\TenancyBundle\Application\TenantContext;
use Phil\TenancyBundle\Domain\ValueObject\TenantId;
use Phil\TenancyDatabaseBundle\Domain\Exception\TenantDatabaseUnavailable;
use Phil\TenancyDatabaseBundle\Infrastructure\Availability\TenantAvailabilityGuard;
use Phil\TenancyDatabaseBundle\Infrastructure\Http\RefuseUnavailableTenant;
use Phil\TenancyDatabaseBundle\Tests\Unit\Fixture\FixedPlacements;
use Phil\TenancyDatabaseBundle\Tests\Unit\Fixture\MemoryAvailability;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;
use Symfony\Component\HttpKernel\HttpKernelInterface;

#[CoversClass(RefuseUnavailableTenant::class)]
final class RefuseUnavailableTenantTest extends TestCase
{
    private TenantContext $context;

    private MemoryAvailability $availability;

    private FixedPlacements $placements;

    private RefuseUnavailableTenant $listener;

    protected function setUp(): void
    {
        $this->context = new TenantContext();
        $this->availability = new MemoryAvailability();
        $this->availability->suspendTenant(TenantId::fromString('retail'));

        $this->placements = new FixedPlacements();

        $this->listener = new RefuseUnavailableTenant($this->context, new TenantAvailabilityGuard($this->placements, $this->availability), 45);
    }

    public function testARequestInASuspendedTenantIsAnsweredWithA503(): void
    {
        $this->context->enter(TenantId::fromString('retail'));

        try {
            $this->listener->onRequest($this->event(HttpKernelInterface::MAIN_REQUEST));
            self::fail('The request was not refused.');
        } catch (ServiceUnavailableHttpException $serviceUnavailableHttpException) {
            self::assertSame(503, $serviceUnavailableHttpException->getStatusCode());
            self::assertSame(['Retry-After' => 45], $serviceUnavailableHttpException->getHeaders());
            self::assertSame('This site is under maintenance; try again shortly.', $serviceUnavailableHttpException->getMessage());
            self::assertInstanceOf(TenantDatabaseUnavailable::class, $serviceUnavailableHttpException->getPrevious());
        }
    }

    public function testARequestInAnAvailableTenantGoesOn(): void
    {
        $this->context->enter(TenantId::fromString('wholesale'));
        $event = $this->event(HttpKernelInterface::MAIN_REQUEST);

        $this->listener->onRequest($event);

        self::assertFalse($event->hasResponse());
    }

    public function testARequestInNoTenantGoesOn(): void
    {
        $event = $this->event(HttpKernelInterface::MAIN_REQUEST);

        $this->listener->onRequest($event);

        self::assertFalse($event->hasResponse());
    }

    public function testASubRequestIsNotCheckedAgain(): void
    {
        $this->context->enter(TenantId::fromString('retail'));
        $event = $this->event(HttpKernelInterface::SUB_REQUEST);

        $this->listener->onRequest($event);

        self::assertFalse($event->hasResponse());
    }

    public function testTheSecondCheckOfARequestStillInItsTenantAsksNothing(): void
    {
        $this->context->enter(TenantId::fromString('wholesale'));
        $event = $this->event(HttpKernelInterface::MAIN_REQUEST);

        $this->listener->onRequest($event);
        $this->context->enter(TenantId::fromString('wholesale'));
        $this->listener->onRequest($event);

        self::assertSame(1, $this->placements->asked);
    }

    public function testTheTenantOfTheAccountIsCheckedWhenItIsNotTheTenantOfTheHost(): void
    {
        $event = $this->event(HttpKernelInterface::MAIN_REQUEST);
        $this->context->enter(TenantId::fromString('wholesale'));
        $this->listener->onRequest($event);
        $this->context->enter(TenantId::fromString('retail'));

        $this->expectException(ServiceUnavailableHttpException::class);
        $this->listener->onRequest($event);
    }

    /**
     * One listener, as in a worker: a request learns nothing from those of the same tenant, or of another, before it.
     */
    public function testEachRequestOfAWorkerIsChecked(): void
    {
        foreach (['wholesale', 'online', 'wholesale'] as $tenant) {
            $this->context->enter(TenantId::fromString($tenant));
            $this->listener->onRequest($this->event(HttpKernelInterface::MAIN_REQUEST));
        }

        self::assertSame(3, $this->placements->asked);

        $this->availability->suspendTenant(TenantId::fromString('wholesale'));

        $this->expectException(ServiceUnavailableHttpException::class);
        $this->listener->onRequest($this->event(HttpKernelInterface::MAIN_REQUEST));
    }

    public function testARefusedRequestIsRefusedAgain(): void
    {
        $this->context->enter(TenantId::fromString('retail'));
        $event = $this->event(HttpKernelInterface::MAIN_REQUEST);

        try {
            $this->listener->onRequest($event);
            self::fail('The request was not refused.');
        } catch (ServiceUnavailableHttpException) {
        }

        $this->expectException(ServiceUnavailableHttpException::class);
        $this->listener->onRequest($event);
    }

    private function event(int $type): RequestEvent
    {
        return new RequestEvent(self::createStub(HttpKernelInterface::class), Request::create('/'), $type);
    }
}
