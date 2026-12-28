<?php

declare(strict_types=1);

namespace Phil\ContentTransferBundle\Application;

use DateInterval;
use DateTimeImmutable;
use Phil\ContentTransfer\Contract\IdentityMapInterface;
use Phil\ContentTransfer\Contract\TargetSiteInterface;
use Phil\ContentTransfer\Exception\ContentTransferExceptionInterface;
use Phil\ContentTransfer\Exception\InvalidPackage;
use Phil\ContentTransfer\Importer;
use Phil\ContentTransfer\PackageJson;
use Phil\ContentTransfer\Planner;
use Phil\ContentTransfer\Rules;
use Phil\ContentTransfer\TransferPackage;
use Phil\ContentTransfer\TransferPlan;
use Phil\ContentTransfer\TransferReport;
use Phil\ContentTransferBundle\Application\Contract\ReceiptStoreInterface;
use Phil\ContentTransferBundle\Application\Exception\ForeignPackage;
use Phil\ContentTransferBundle\Application\Exception\ReceiptNotFound;
use Psr\Clock\ClockInterface;
use Symfony\Component\Uid\Ulid;

/**
 * The target site's side of a transfer: a package received is read without trust and kept, then previewed and imported
 * with the application's target site and the identity map. Once imported, its package is let go unless the
 * configuration keeps it, and its receipt keeps what the import did.
 */
final readonly class ContentTransfers
{
    public function __construct(
        private ReceiptStoreInterface $receipts,
        private TargetSiteInterface $target,
        private IdentityMapInterface $identities,
        private ClockInterface $clock,
        private Rules $rules,
        private bool $releaseAfterImport,
    ) {
    }

    /**
     * @param string|null $expectedOrigin the identifier of the site the package must come from; any when null
     *
     * @throws InvalidPackage when the document is not a package whose parts agree
     * @throws ForeignPackage when it comes from another site than the one expected
     */
    public function receive(string $json, ?string $source = null, ?string $expectedOrigin = null, bool $allowLocalhost = false): Receipt
    {
        $package = PackageJson::decode($json, $allowLocalhost);

        if (null !== $expectedOrigin && $package->origin->id !== $expectedOrigin) {
            throw ForeignPackage::from($package->origin->id, $expectedOrigin);
        }

        $now = $this->clock->now();
        $receipt = Receipt::of(Ulid::generate($now), $package, $json, $source, $now, $allowLocalhost);
        $this->receipts->add($receipt, $json);

        return $receipt;
    }

    /**
     * What the import would do, item by item, without writing anything.
     *
     * @throws ReceiptNotFound                   when there is no such package to import
     * @throws ContentTransferExceptionInterface when the target site refuses an identifier
     */
    public function preview(string $receipt, ?Rules $rules = null): TransferPlan
    {
        return $this->plan($this->received($receipt)[1], $rules);
    }

    /**
     * @throws ReceiptNotFound                   when there is no such package to import
     * @throws ContentTransferExceptionInterface when the target site refuses an identifier
     */
    public function import(string $receipt, ?Rules $rules = null): TransferReport
    {
        [$found, $package] = $this->received($receipt);
        $report = new Importer($this->target, $this->identities)->apply($this->plan($package, $rules));
        $this->receipts->markImported($found->imported($this->clock->now(), $report), $this->releaseAfterImport);

        return $report;
    }

    /**
     * When a package exported later than this one was exported, if one was already imported from the same site: this one
     * would then write an older version over it. The comparison is by site, not by item.
     *
     * @throws ReceiptNotFound when there is no such receipt
     */
    public function newerExport(string $receipt): ?DateTimeImmutable
    {
        $found = $this->receipts->find($receipt) ?? throw ReceiptNotFound::id($receipt);
        $last = $this->receipts->lastExportImported($found->origin);

        return $last instanceof DateTimeImmutable && $last > $found->exportedAt ? $last : null;
    }

    /**
     * Deletes the packages and the receipts older than a retention, except the last one imported from each site, kept
     * without its package. The identity map stays: without it, the next import would copy everything again.
     *
     * @return int the receipts deleted
     */
    public function purge(DateInterval $keep): int
    {
        return $this->receipts->purge($this->clock->now()->sub($keep));
    }

    private function plan(TransferPackage $package, ?Rules $rules): TransferPlan
    {
        return new Planner($this->target, $this->identities)->plan($package, $rules ?? $this->rules);
    }

    /**
     * @return array{Receipt, TransferPackage}
     *
     * @throws ReceiptNotFound
     */
    private function received(string $receipt): array
    {
        $found = $this->receipts->find($receipt) ?? throw ReceiptNotFound::id($receipt);
        $json = $this->receipts->package($receipt) ?? throw ReceiptNotFound::packageReleased($receipt);

        // Read again without trust, as on reception: the stored row may have been changed since.
        return [$found, PackageJson::decode($json, $found->allowLocalhost)];
    }
}
