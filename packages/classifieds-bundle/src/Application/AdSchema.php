<?php

declare(strict_types=1);

namespace Phil\ClassifiedsBundle\Application;

use Phil\ClassifiedsBundle\Domain\Model\Ad;
use Phil\ClassifiedsBundle\Domain\Price;
use Phil\ClassifiedsBundle\Domain\PriceKind;
use Phil\Money\Money;
use Phil\StructuredData\Exception\InvalidStructuredData;
use Phil\StructuredData\Id;
use Phil\StructuredData\Node;
use Phil\StructuredData\Type\ItemAvailability;
use Phil\Url\Url;
use Psr\Clock\ClockInterface;

/**
 * The schema.org `Product` of an ad and its `Offer`, for the graph of its page that phil/structured-data prints.
 *
 * An ad whose page is not public has none. Neither the author nor the exact place is ever in it. A swap and an unstated
 * price give an offer without a price, which search engines read without showing one.
 */
final readonly class AdSchema
{
    /**
     * @param string $currency the ISO 4217 code of what is free, whose price is zero
     */
    public function __construct(
        private ClockInterface $clock,
        private string $currency,
    ) {
    }

    /**
     * @param Url       $page   the public page of the ad
     * @param list<Url> $images the absolute addresses of its photos
     *
     * @throws InvalidStructuredData
     */
    public function node(Ad $ad, Url $page, array $images = []): ?Node
    {
        $now = $this->clock->now();

        if (!$ad->isShownAt($now)) {
            return null;
        }

        $details = $ad->details();
        $listing = $ad->listing();
        $area = $listing->location->area;
        $visible = $ad->isVisibleAt($now);

        return Node::of('Product', [
            'name' => $listing->title->value,
            'description' => $details->description->value,
            'url' => $page->toString(),
            'image' => array_map(static fn (Url $image): string => $image->toString(), $images),
            'offers' => Node::of('Offer', [
                ...$this->price($details->price),
                'availability' => $visible ? ItemAvailability::InStock : ItemAvailability::SoldOut,
                'url' => $page->toString(),
                'availabilityStarts' => $listing->publishedAt,
                'availabilityEnds' => $visible ? $listing->expiresAt : null,
                'availableAtOrFrom' => null === $area ? null : Node::of('Place', [
                    'address' => Node::of('PostalAddress', ['addressLocality' => $area]),
                ]),
            ]),
        ], Id::of($page->toString(), 'ad'));
    }

    /**
     * @return array<string, string>
     */
    private function price(Price $price): array
    {
        if ($price->amount instanceof Money) {
            return ['price' => $price->amount->toDecimal(), 'priceCurrency' => $price->amount->currency->code];
        }

        return PriceKind::Free === $price->kind ? ['price' => '0', 'priceCurrency' => $this->currency] : [];
    }
}
