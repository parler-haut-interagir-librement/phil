<?php

declare(strict_types=1);

namespace Phil\TenancyBundle\Tests\Functional\App;

use Phil\TenancyBundle\Application\TenantContext;
use Phil\TenancyBundle\Domain\ValueObject\TenantId;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\DispatchAfterCurrentBusStamp;

/**
 * Dispatches three messages from its handler: one sent to the transport, one handled once the current message is,
 * and one dispatched after entering `wholesale`.
 */
#[AsMessageHandler]
final readonly class RemindCustomersHandler
{
    public function __construct(
        private MessageBusInterface $bus,
        private TenantContext $context,
    ) {
    }

    public function __invoke(RemindCustomers $message): void
    {
        $this->bus->dispatch(new CountInvoices());
        $this->bus->dispatch(new Envelope(new TallyInvoices(), [new DispatchAfterCurrentBusStamp()]));

        $this->context->within(TenantId::fromString('wholesale'), fn (): Envelope => $this->bus->dispatch(new CountInvoices()));
    }
}
