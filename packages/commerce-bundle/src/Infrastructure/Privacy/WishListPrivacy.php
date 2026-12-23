<?php

declare(strict_types=1);

namespace Phil\CommerceBundle\Infrastructure\Privacy;

use DateTimeInterface;
use Doctrine\ORM\EntityManagerInterface;
use Override;
use Phil\CommerceBundle\Domain\Contract\WishListRepository;
use Phil\CommerceBundle\Domain\Model\WishList;
use Phil\CommerceBundle\Domain\ValueObject\WishListItem;
use Phil\PrivacyBundle\Application\Contract\PersonalDataEraser;
use Phil\PrivacyBundle\Application\Contract\PersonalDataExporter;
use Phil\PrivacyBundle\Domain\Retention\ErasureEffect;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use Phil\PrivacyBundle\Domain\Subject\ErasureReport;
use Phil\PrivacyBundle\Domain\Subject\ModuleName;

/**
 * The wish lists' part of an access or erasure request, the data subject being their owner: the export gives each list,
 * with what it wishes for and how many were bought, never by whom; the erasure deletes the lists, and their links open
 * nothing any more. An order that bought from a list keeps its id, which leads nowhere. Run twice, it reports the same.
 */
final readonly class WishListPrivacy implements PersonalDataExporter, PersonalDataEraser
{
    public const string MODULE = 'commerce.wish_lists';

    /** The store the erasure reports. */
    public const string TABLE = 'phil_commerce_wish_list';

    public function __construct(
        private WishListRepository $lists,
        private EntityManagerInterface $entityManager,
    ) {
    }

    #[Override]
    public function module(): ModuleName
    {
        return ModuleName::fromString(self::MODULE);
    }

    #[Override]
    public function export(DataSubject $subject): array
    {
        $lists = array_map(static fn (WishList $list): array => [
            'name' => $list->name(),
            'shared' => $list->isShared(),
            'created_at' => $list->createdAt->format(DateTimeInterface::ATOM),
            'items' => array_map(static fn (WishListItem $item): array => [
                'reference' => $item->reference->value(),
                'wanted' => $item->wanted,
                'bought' => $item->bought,
            ], $list->items()),
        ], $this->listsOf($subject));

        return [] === $lists ? [] : ['wish_lists' => $lists];
    }

    #[Override]
    public function erase(DataSubject $subject): ErasureReport
    {
        foreach ($this->listsOf($subject) as $list) {
            $this->lists->removeWishList($list);
        }

        $this->entityManager->flush();

        return ErasureReport::of(self::MODULE, [self::TABLE => ErasureEffect::Deleted]);
    }

    /**
     * @return list<WishList>
     */
    private function listsOf(DataSubject $subject): array
    {
        return $this->lists->wishListsOf($subject->value, \PHP_INT_MAX);
    }
}
