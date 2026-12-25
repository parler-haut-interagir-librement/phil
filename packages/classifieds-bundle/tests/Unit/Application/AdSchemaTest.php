<?php

declare(strict_types=1);

namespace Phil\ClassifiedsBundle\Tests\Unit\Application;

use Phil\ClassifiedsBundle\Application\AdSchema;
use Phil\ClassifiedsBundle\Domain\Outcome;
use Phil\ClassifiedsBundle\Domain\Price;
use Phil\ClassifiedsBundle\Tests\Unit\Fixture\World;
use Phil\Listings\Location;
use Phil\StructuredData\Node;
use Phil\Url\Url;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(AdSchema::class)]
final class AdSchemaTest extends TestCase
{
    private const string PAGE = 'https://example.org/ads/ad-1';

    public function testTheProductAndItsOffer(): void
    {
        $world = new World();
        $world->ad();

        $data = $this->data($world, 'ad-1', [Url::fromString('https://example.org/photo.webp')]);

        self::assertSame([
            '@type' => 'Product',
            '@id' => self::PAGE.'#ad',
            'name' => 'Cooperative board game',
            'description' => 'Complete, played twice.',
            'url' => self::PAGE,
            'image' => ['https://example.org/photo.webp'],
            'offers' => [
                '@type' => 'Offer',
                'price' => '25.00',
                'priceCurrency' => 'CAD',
                'availability' => 'https://schema.org/InStock',
                'url' => self::PAGE,
                'availabilityStarts' => '2027-03-20T12:00:00+00:00',
                'availabilityEnds' => '2027-04-19T12:00:00+00:00',
                'availableAtOrFrom' => ['@type' => 'Place', 'address' => ['@type' => 'PostalAddress', 'addressLocality' => 'Rosemont']],
            ],
        ], $data);
        self::assertStringNotContainsString('Example Street', json_encode($data, \JSON_THROW_ON_ERROR));
        self::assertStringNotContainsString('ada', json_encode($data, \JSON_THROW_ON_ERROR));
    }

    public function testWhatIsFreeHasAPriceOfZeroAndASwapHasNone(): void
    {
        $world = new World();

        foreach (['free' => Price::free(), 'swap' => Price::swap(), 'unstated' => Price::unstated()] as $id => $price) {
            $world->ad($id, content: World::content(price: $price, location: Location::online()));
        }

        $free = $this->offer($world, 'free');
        self::assertSame(['0', 'CAD', false], [$free['price'] ?? null, $free['priceCurrency'] ?? null, isset($free['availableAtOrFrom'])]);

        foreach (['swap', 'unstated'] as $id) {
            self::assertSame([], array_intersect_key($this->offer($world, $id), ['price' => 1, 'priceCurrency' => 1]));
        }
    }

    public function testAnAdSoldIsSoldOut(): void
    {
        $world = new World();
        $world->ad();
        $world->ads->close(World::id('ad-1'), World::member('ada'), Outcome::Sold);

        $offer = $this->offer($world, 'ad-1');

        self::assertSame(['https://schema.org/SoldOut', false], [$offer['availability'] ?? null, isset($offer['availabilityEnds'])]);
    }

    public function testAnAdNoOneSeesHasNone(): void
    {
        $world = new World();
        $world->draft();

        self::assertNull(new AdSchema($world->clock, 'CAD')->node($world->stored(), Url::fromString(self::PAGE)));
    }

    /**
     * @return array<array-key, mixed>
     */
    private function offer(World $world, string $id): array
    {
        $offer = $this->data($world, $id)['offers'] ?? null;
        self::assertIsArray($offer);

        return $offer;
    }

    /**
     * @param list<Url> $images
     *
     * @return array<array-key, mixed>
     */
    private function data(World $world, string $id, array $images = []): array
    {
        $node = new AdSchema($world->clock, 'CAD')->node($world->stored($id), Url::fromString(self::PAGE), $images);
        self::assertInstanceOf(Node::class, $node);
        $data = json_decode(json_encode($node->toArray(), \JSON_THROW_ON_ERROR), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($data);

        return $data;
    }
}
