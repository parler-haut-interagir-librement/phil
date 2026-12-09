<?php

declare(strict_types=1);

namespace Phil\DigitalDownloads;

use DateTimeImmutable;

/**
 * The right a sale gave: the files of a product, fixed when it was granted. A later change to the product's price or
 * to the files it sells takes nothing away; a refund revokes it.
 */
final readonly class Entitlement
{
    /**
     * @param string       $id      the package's identifier, 32 hexadecimal characters
     * @param string       $email   where the purchase is delivered, normalized
     * @param string       $order   the order that paid for it
     * @param string       $product the product it grants
     * @param list<string> $files   the files the product sold when it was granted
     * @param string|null  $buyer   the name stamped on its PDF, the address when there is none
     */
    public function __construct(
        public string $id,
        public string $email,
        public string $order,
        public string $product,
        public array $files,
        public ?string $buyer,
        public DateTimeImmutable $grantedAt,
        public ?DateTimeImmutable $revokedAt = null,
    ) {
    }

    public function isRevoked(): bool
    {
        return $this->revokedAt instanceof DateTimeImmutable;
    }

    /**
     * Whether the right covers the file: a file it was granted with, even withdrawn since; or a file added since, not
     * withdrawn and not kept for later buyers.
     */
    public function covers(File $file): bool
    {
        return \in_array($file->id, $this->files, true) || (!$file->withdrawn && $file->forEarlierBuyers);
    }

    /**
     * The files of the product the right covers, in the product's order.
     *
     * @return list<File>
     */
    public function filesOf(Product $product): array
    {
        return array_values(array_filter($product->files, $this->covers(...)));
    }
}
