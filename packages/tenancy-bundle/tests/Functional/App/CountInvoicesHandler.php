<?php

declare(strict_types=1);

namespace Phil\TenancyBundle\Tests\Functional\App;

use Doctrine\ORM\EntityManagerInterface;
use Phil\TenancyBundle\Application\TenantContext;
use Phil\TenancyBundle\Tests\Functional\App\Entity\Invoice;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Counts the invoices it can read, and records the tenant it was handled in and a link made there, to be read by the tests.
 */
#[AsMessageHandler]
final class CountInvoicesHandler
{
    /** @var list<array{?string, int}> */
    public array $handled = [];

    /** @var list<string> */
    public array $links = [];

    public function __construct(
        private readonly TenantContext $context,
        private readonly EntityManagerInterface $entityManager,
        private readonly UrlGeneratorInterface $urls,
    ) {
    }

    public function __invoke(CountInvoices $message): void
    {
        $this->entityManager->clear();
        $this->handled[] = [$this->context->current()?->value, \count($this->entityManager->getRepository(Invoice::class)->findAll())];
        $this->links[] = $this->urls->generate('current', referenceType: UrlGeneratorInterface::ABSOLUTE_URL);
    }
}
