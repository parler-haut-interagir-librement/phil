<?php

declare(strict_types=1);

namespace Phil\LocaleBundle\Domain\Model;

use Doctrine\ORM\Mapping as ORM;

/**
 * The language an account chose: one row an account, named by the identifier of its Symfony user.
 */
#[ORM\Entity]
#[ORM\Table(name: 'phil_locale_account')]
final class AccountLocale
{
    /** The longest account identifier kept, the longest key MySQL indexes in `utf8mb4` on every row format. */
    public const int MAX_ACCOUNT_LENGTH = 191;

    public function __construct(
        #[ORM\Id]
        #[ORM\Column(name: 'account', length: self::MAX_ACCOUNT_LENGTH)]
        public readonly string $account,
        #[ORM\Column(name: 'locale', length: 16)]
        public readonly string $locale,
    ) {
    }
}
