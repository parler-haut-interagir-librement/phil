<?php

declare(strict_types=1);

namespace Phil\ClassifiedsBundle\Tests\Unit\Infrastructure;

use Phil\ClassifiedsBundle\Domain\EventHandover;
use Phil\ClassifiedsBundle\Domain\HandoverEvent;
use Phil\ClassifiedsBundle\Domain\Model\Ad;
use Phil\ClassifiedsBundle\Domain\Photo;
use Phil\ClassifiedsBundle\Domain\Place\MeetingPlace;
use Phil\ClassifiedsBundle\Domain\Price;
use Phil\ClassifiedsBundle\Infrastructure\Twig\ClassifiedsExtension;
use Phil\ClassifiedsBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Translation\Loader\ArrayLoader;
use Symfony\Component\Translation\Translator;

#[CoversClass(ClassifiedsExtension::class)]
final class ClassifiedsExtensionTest extends TestCase
{
    public function testTheFieldsAreInTheOrderAndTheLanguageOfTheSite(): void
    {
        $world = new World();
        $ad = $world->ad(content: World::content(fields: ['players' => 4, 'complete' => false, 'languages' => ['38', 'fr'], 'condition' => ['used']]));

        self::assertSame([
            ['label' => 'État', 'value' => 'Used'],
            ['label' => 'Languages', 'value' => 'Size 38, French'],
            ['label' => 'Players', 'value' => '4'],
            ['label' => 'Complete', 'value' => 'Non'],
        ], $this->extension($world, 'fr')->fields($ad));
        $ad = $world->ad('ad-2', content: World::content(fields: ['condition' => ['used'], 'complete' => true]));
        self::assertSame([['label' => 'Condition', 'value' => 'Used'], ['label' => 'Complete', 'value' => 'Yes']], $this->extension($world)->fields($ad));
    }

    public function testAnAdOutlivesItsConfiguration(): void
    {
        $world = new World();
        $world->ad();

        $connection = $world->entityManager->getConnection();
        $connection->executeStatement('UPDATE phil_classifieds_ad SET fields = \'{"condition": ["worn"], "colour": 3}\'');
        self::assertSame([['label' => 'Condition', 'value' => 'worn']], $this->extension($world)->fields($world->stored()));

        $connection->executeStatement("UPDATE phil_classifieds_ad SET category = 'gone'");
        self::assertNull($this->extension($world)->category($world->stored()));
        self::assertSame([], $this->extension($world)->fields($world->stored()));
    }

    public function testACategoryByItsKeyOrItsAd(): void
    {
        $world = new World();
        $extension = $this->extension($world, 'fr_CA');

        self::assertSame(['games', 'toys', null], [$extension->category($world->draft())?->key, $extension->category('toys')?->key, $extension->category('gone')]);
        self::assertSame('fr_CA', $extension->locale());
    }

    public function testThePhotosStillInTheirStore(): void
    {
        $world = new World();
        $ad = $world->draft();
        $world->store->kept = ['p1' => '', 'p3' => ''];

        foreach (['p1', 'p2', 'p3'] as $id) {
            $ad->addPhoto(Photo::of($id, 'Photo '.$id), 3);
        }

        $extension = $this->extension($world);
        self::assertSame([['/photos/p1.webp', 'Photo p1'], ['/photos/p3.webp', 'Photo p3']], array_map(static fn (array $photo): array => [$photo['image']->url, $photo['alt']], $extension->photos($ad)));
        self::assertCount(1, $extension->photos($ad, 1));
        self::assertCount(1, $extension->photos($ad, 2));
    }

    public function testTheCoversOfAListAreReadAtOnce(): void
    {
        $world = new World();
        $ads = array_map($world->draft(...), ['a', 'b', 'c', 'd']);
        $world->store->kept = ['pa' => '', 'pa2' => '', 'pc' => ''];
        $ads[0]->addPhoto(Photo::of('pa', 'First'), 3);
        $ads[0]->addPhoto(Photo::of('pa2', 'Second'), 3);
        $ads[1]->addPhoto(Photo::of('gone', 'Gone'), 3);
        $ads[2]->addPhoto(Photo::of('pc', 'Third'), 3);
        $covers = $this->extension($world)->covers($ads);

        self::assertSame(['a' => ['/photos/pa.webp', 'First'], 'c' => ['/photos/pc.webp', 'Third']], array_map(static fn (array $photo): array => [$photo['image']->url, $photo['alt']], $covers));
        self::assertSame(1, $world->store->reads);
        self::assertSame([], $this->extension($world)->covers([]));
    }

    public function testThePlacesOfAnAdOrOfTheSite(): void
    {
        $world = new World();
        $extension = $this->extension($world);
        $keys = static fn (?Ad $ad): array => array_map(static fn (MeetingPlace $place): string => $place->key, $extension->places($ad));

        self::assertSame([['station', 'library'], [], ['library']], [$keys(null), $keys($world->draft('a')), $keys($world->draft('b', content: World::content(places: ['library'])))]);
    }

    public function testAPriceInTheLanguageOfThePage(): void
    {
        $world = new World();
        $amount = Price::amount(World::dollars('1234.50'));

        self::assertSame(['CA$1,234.50', 'Free', 'To swap', 'Price to be agreed'], array_map($this->extension($world)->price(...), [$amount, Price::free(), Price::swap(), Price::unstated()]));
        self::assertSame('1 234,50 $', self::plain($this->extension($world, 'fr_CA')->price($amount)));
        self::assertSame('À donner', $this->extension($world, 'fr')->price(Price::free()));
    }

    public function testTheHoursOnTheClockOfTheEvent(): void
    {
        $world = new World();
        $event = HandoverEvent::of('night', 'Night', World::at('2027-04-10 20:00'), World::at('2027-04-11 02:00'), World::at('now')->getTimezone());
        $handover = EventHandover::at($event, [World::hours('2027-04-10 20:00', '2027-04-10 21:30'), World::hours('2027-04-10 23:00', '2027-04-11 01:00')]);

        self::assertSame([
            ['from' => 'Saturday, April 10, 2027 at 8:00 PM', 'to' => '9:30 PM', 'from_iso' => '2027-04-10T20:00:00-04:00', 'to_iso' => '2027-04-10T21:30:00-04:00'],
            ['from' => 'Saturday, April 10, 2027 at 11:00 PM', 'to' => 'Sunday, April 11, 2027 at 1:00 AM', 'from_iso' => '2027-04-10T23:00:00-04:00', 'to_iso' => '2027-04-11T01:00:00-04:00'],
        ], array_map(static fn (array $hours): array => array_map(self::plain(...), $hours), $this->extension($world)->hours($handover)));
        self::assertStringStartsWith('samedi 10 avril 2027', $this->extension($world, 'fr_CA')->hours($handover)[0]['from']);
    }

    private function extension(World $world, string $locale = 'en'): ClassifiedsExtension
    {
        $translator = new Translator($locale);
        $translator->setFallbackLocales(['en']);
        $translator->addLoader('array', new ArrayLoader());

        foreach (['en', 'fr'] as $language) {
            $translator->addResource('array', require __DIR__.'/../../../translations/phil_classifieds+intl-icu.'.$language.'.php', $language, 'phil_classifieds+intl-icu');
        }

        $translator->addResource('array', ['Condition' => 'État'], 'fr', 'messages');

        return new ClassifiedsExtension($world->categories, $world->places, $world->store, $translator);
    }

    /**
     * The text with ordinary spaces in place of those ICU chooses.
     */
    private static function plain(string $text): string
    {
        return (string) preg_replace('/\p{Zs}/u', ' ', $text);
    }
}
