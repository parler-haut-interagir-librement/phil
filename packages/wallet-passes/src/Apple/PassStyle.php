<?php

declare(strict_types=1);

namespace Phil\WalletPasses\Apple;

/**
 * The styles of a pass this package makes. A boarding pass has rules of its own, and is not one of them.
 */
enum PassStyle: string
{
    case EventTicket = 'eventTicket';
    case Coupon = 'coupon';
    case StoreCard = 'storeCard';
    case Generic = 'generic';

    /**
     * The images Wallet shows on this style, besides the icon and the logo.
     *
     * @return list<string>
     */
    public function images(): array
    {
        return match ($this) {
            self::EventTicket => ['strip', 'background', 'thumbnail'],
            self::Coupon, self::StoreCard => ['strip'],
            self::Generic => ['thumbnail'],
        };
    }
}
