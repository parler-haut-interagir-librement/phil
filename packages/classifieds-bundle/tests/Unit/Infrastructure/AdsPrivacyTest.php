<?php

declare(strict_types=1);

namespace Phil\ClassifiedsBundle\Tests\Unit\Infrastructure;

use Doctrine\DBAL\Connection;
use Phil\ClassifiedsBundle\Domain\Model\Ad;
use Phil\ClassifiedsBundle\Domain\Model\AdResponse;
use Phil\ClassifiedsBundle\Domain\Outcome;
use Phil\ClassifiedsBundle\Domain\Photo;
use Phil\ClassifiedsBundle\Domain\Price;
use Phil\ClassifiedsBundle\Integration\Privacy\AdsPrivacy;
use Phil\ClassifiedsBundle\Tests\Unit\Fixture\AssertsRefusal;
use Phil\ClassifiedsBundle\Tests\Unit\Fixture\World;
use Phil\Listings\ListingId;
use Phil\Listings\MemberId;
use Phil\Listings\Moderation;
use Phil\Listings\ModerationReason;
use Phil\Listings\ResponseId;
use Phil\PrivacyBundle\Domain\Retention\ErasureEffect;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use Phil\PrivacyBundle\Domain\Subject\ErasureReport;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(AdsPrivacy::class)]
final class AdsPrivacyTest extends TestCase
{
    use AssertsRefusal;

    public function testTheExportHoldsAllThatIsKeptOfAMember(): void
    {
        $world = new World(moderation: Moderation::BeforePublication);
        $world->ad('full', content: World::content(event: 'spring', hours: [World::hours('2027-04-10 10:00', '2027-04-10 11:00')], minimumAge: 13, places: ['library']));
        $world->photos->describe(...$this->withPhoto($world, 'full'));
        $world->ads->reject(World::id('full'), ModerationReason::of('not_allowed'));
        $world->travel('+1 minute');
        $world->ad('sold', content: World::content(title: 'Given', category: 'toys', price: Price::free()));
        $world->ads->approve(World::id('sold'), 1);
        $world->ads->close(World::id('sold'), World::member('ada'), Outcome::Given);

        self::assertSame(['ads' => [
            [
                'title' => 'Given', 'description' => 'Complete, played twice.', 'category' => 'toys', 'fields' => [], 'price' => 'free', 'amount' => null,
                'area' => 'Rosemont', 'exact_place' => '12 Example Street', 'event' => null, 'meeting_places' => [], 'photos' => [], 'minimum_age' => null,
                'status' => 'closed', 'moderation_reason' => null, 'outcome' => 'given',
                'created_at' => '2027-03-20T12:01:00+00:00', 'published_at' => '2027-03-20T12:01:00+00:00', 'expires_at' => '2027-04-19T12:01:00+00:00',
            ],
            [
                'title' => 'Cooperative board game', 'description' => 'Complete, played twice.', 'category' => 'games', 'fields' => ['condition' => ['used']], 'price' => 'amount', 'amount' => '25.00 CAD',
                'area' => 'Rosemont', 'exact_place' => '12 Example Street',
                'event' => ['id' => 'spring', 'name' => 'Spring Fair', 'zone' => 'America/Toronto', 'hours' => [['2027-04-10T14:00:00+00:00', '2027-04-10T15:00:00+00:00']]],
                'meeting_places' => ['library'], 'photos' => ['Described'], 'minimum_age' => 13,
                'status' => 'rejected', 'moderation_reason' => 'not_allowed', 'outcome' => null,
                'created_at' => '2027-03-20T12:00:00+00:00', 'published_at' => null, 'expires_at' => null,
            ],
        ]], $this->privacy($world)->export(DataSubject::fromString('ada')));
    }

    public function testTheResponsesAndTheReportsOfAMember(): void
    {
        $world = new World();
        $world->ad();
        $world->respond('a_b');
        $world->ads->report(World::id('ad-1'), World::member('a_b'));
        $world->ad('ad-2', content: World::content(title: 'Other'));
        $world->travel('+1 minute');
        $world->accepted('a_b', 'ad-2');
        $world->ads->report(World::id('ad-2'), World::member('axb'));

        $privacy = $this->privacy($world);

        self::assertSame('classifieds', $privacy->module()->value);
        self::assertSame([
            'responses' => [
                ['ad' => 'Other', 'status' => 'accepted', 'sent_at' => '2027-03-20T12:01:00+00:00', 'decided_at' => '2027-03-20T12:01:00+00:00'],
                ['ad' => 'Cooperative board game', 'status' => 'pending', 'sent_at' => '2027-03-20T12:00:00+00:00', 'decided_at' => null],
            ],
            'reported_ads' => ['Cooperative board game'],
        ], $privacy->export(DataSubject::fromString('a_b')));
        self::assertSame(['reported_ads' => ['Other']], $privacy->export(DataSubject::fromString('axb')));
        self::assertSame([], $privacy->export(DataSubject::fromString('nobody')));
    }

    public function testAnErasureLeavesWhatIsOfOthers(): void
    {
        $world = new World();
        $world->ad('of-ada');
        $this->withPhoto($world, 'of-ada');
        $world->ad('of-bob', 'bob');
        $this->withPhoto($world, 'of-bob');
        $world->respond('bob', 'of-ada');
        $world->respond('ada', 'of-bob');
        $world->respond('eve', 'of-bob');
        $world->ads->report(World::id('of-bob'), World::member('ada'));
        $world->ads->report(World::id('of-bob'), World::member('eve'));

        $privacy = $this->privacy($world);
        $report = $privacy->erase(DataSubject::fromString('ada'));

        self::assertEquals(ErasureReport::of('classifieds', [Ad::TABLE => ErasureEffect::Deleted, AdResponse::TABLE => ErasureEffect::Deleted]), $report);
        self::assertSame([[1, 1], ['photo-of-bob']], [$world->rows(), array_keys($world->store->kept)]);
        self::assertSame([false, true], [$world->stored('of-bob')->isReportedBy('ada'), $world->stored('of-bob')->isReportedBy('eve')]);
        self::assertSame([], $privacy->export(DataSubject::fromString('ada')));
        self::assertEquals($report, $privacy->erase(DataSubject::fromString('ada')));
        self::assertSame([1, 1], $world->rows());
    }

    public function testMoreThanOneBatch(): void
    {
        $world = new World();
        $world->ad('own');
        $world->ad('found', 'bob');
        $world->respond('ada', 'found');
        $world->responses->withdraw(ResponseId::of('ada-found'), World::member('ada'));

        $connection = $world->entityManager->getConnection();
        $connection->transactional(static function (Connection $connection): void {
            foreach (['phil_classifieds_ad' => 'own', 'phil_classifieds_response' => 'ada-found'] as $table => $id) {
                $row = $connection->fetchAssociative('SELECT * FROM '.$table.' WHERE id = ?', [$id]);
                self::assertIsArray($row);

                foreach (range(1, 100) as $number) {
                    $connection->insert($table, ['id' => $id.'-'.$number] + $row);
                }
            }
        });
        $privacy = $this->privacy($world);
        $export = $privacy->export(DataSubject::fromString('ada'));
        self::assertSame([101, 101], [\count((array) $export['ads']), \count((array) $export['responses'])]);
        $privacy->erase(DataSubject::fromString('ada'));
        self::assertSame([1, 0], $world->rows());
    }

    public function testAnErasureStoppedByTheStoreOfPhotosIsTakenUpAgain(): void
    {
        $world = new World();
        $world->ad();
        $this->withPhoto($world, 'ad-1');
        $world->store->down = true;
        $privacy = $this->privacy($world);
        self::assertThrows(RuntimeException::class, static fn (): ErasureReport => $privacy->erase(DataSubject::fromString('ada')));
        self::assertSame([1, 0], $world->rows());

        $world->store->down = false;
        $privacy->erase(DataSubject::fromString('ada'));
        self::assertSame([], $world->store->ids());
        self::assertSame([0, 0], $world->rows());
    }

    public function testAnIdentifierTheAdsNeverTakeNamesNoOne(): void
    {
        $world = new World();
        $world->ad();

        $subject = DataSubject::fromString('ada/lovelace?é');

        self::assertSame([], $this->privacy($world)->export($subject));
        self::assertSame('classifieds', $this->privacy($world)->erase($subject)->module->value);
        self::assertSame([1, 0], $world->rows());
    }

    private function privacy(World $world): AdsPrivacy
    {
        return new AdsPrivacy($world->repository, $world->answers, $world->upkeep, $world->policy->kind);
    }

    /**
     * @return array{ListingId, MemberId, string, string}
     */
    private function withPhoto(World $world, string $id): array
    {
        $world->store->kept['photo-'.$id] = 'photo.png';
        $world->repository->change(World::id($id), static function (Ad $ad) use ($id): void {
            $ad->addPhoto(Photo::of('photo-'.$id, 'A photo'), 8);
        });

        return [World::id($id), World::member('ada'), 'photo-'.$id, 'Described'];
    }
}
