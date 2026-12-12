<?php

declare(strict_types=1);

namespace Phil\CommerceCatalogBundle\Infrastructure\Redirects;

use Doctrine\ORM\Event\PostPersistEventArgs;
use Doctrine\ORM\Event\PostRemoveEventArgs;
use Doctrine\ORM\Event\PostUpdateEventArgs;
use Phil\CommerceCatalogBundle\Domain\Model\Product;
use Phil\RedirectsBundle\Application\RedirectTableCache;

/**
 * Drops the table of redirects when the ORM writes a product that changes `WithdrawnProductRedirects`: withdrawn,
 * restored, given another successor, stored withdrawn, or removed. `phil/redirects-bundle` keeps the table until a
 * provider says its redirects changed.
 */
final readonly class WithdrawalListener
{
    /** The fields of a product that the redirects read. */
    private const array FIELDS = ['active', 'successor'];

    public function __construct(
        private RedirectTableCache $table,
    ) {
    }

    public function postPersist(PostPersistEventArgs $event): void
    {
        $product = $event->getObject();

        if ($product instanceof Product && !$product->isActive()) {
            $this->table->invalidate();
        }
    }

    public function postUpdate(PostUpdateEventArgs $event): void
    {
        $product = $event->getObject();

        if (!$product instanceof Product) {
            return;
        }

        $changes = $event->getObjectManager()->getUnitOfWork()->getEntityChangeSet($product);

        if ([] !== array_intersect(self::FIELDS, array_keys($changes))) {
            $this->table->invalidate();
        }
    }

    /**
     * A product removed, even one still sold, may have been the successor another redirect sends to.
     */
    public function postRemove(PostRemoveEventArgs $event): void
    {
        if ($event->getObject() instanceof Product) {
            $this->table->invalidate();
        }
    }
}
