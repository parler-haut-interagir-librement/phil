<?php

declare(strict_types=1);

namespace Phil\SecretSantaBundle\Tests\Unit\Application;

use Closure;
use DateTimeImmutable;
use Phil\SecretSanta\Constraints;
use Phil\SecretSanta\CyclePolicy;
use Phil\SecretSanta\Drawer;
use Phil\SecretSanta\Exception\NoValidDraw;
use Phil\SecretSantaBundle\Application\ExchangeOverview;
use Phil\SecretSantaBundle\Application\GiftExchanges;
use Phil\SecretSantaBundle\Application\PersonalPart;
use Phil\SecretSantaBundle\Application\QuestionView;
use Phil\SecretSantaBundle\Application\Sealer;
use Phil\SecretSantaBundle\Domain\Contract\ExchangeRepository;
use Phil\SecretSantaBundle\Domain\Exception\AccessDenied;
use Phil\SecretSantaBundle\Domain\Exception\ExchangeNotFound;
use Phil\SecretSantaBundle\Domain\Exception\InvalidRequest;
use Phil\SecretSantaBundle\Domain\Exception\NotAvailable;
use Phil\SecretSantaBundle\Domain\Exception\TamperedData;
use Phil\SecretSantaBundle\Domain\Exchange\Delivery;
use Phil\SecretSantaBundle\Domain\Exchange\Exchange;
use Phil\SecretSantaBundle\Domain\Exchange\Question;
use Phil\SecretSantaBundle\Infrastructure\InMemory\InMemoryExchanges;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(GiftExchanges::class)]
#[CoversClass(ExchangeOverview::class)]
#[CoversClass(QuestionView::class)]
#[CoversClass(PersonalPart::class)]
#[CoversClass(AccessDenied::class)]
#[CoversClass(NotAvailable::class)]
#[CoversClass(ExchangeNotFound::class)]
final class GiftExchangesTest extends TestCase
{
    private const array PEOPLE = ['ana', 'ben', 'chloe', 'david'];

    private InMemoryExchanges $store;

    private MockClock $clock;

    private GiftExchanges $exchanges;

    protected function setUp(): void
    {
        $this->store = new InMemoryExchanges();
        $this->clock = new MockClock('2026-12-01 12:00:00 UTC');
        $this->exchanges = new GiftExchanges($this->store, new Sealer(str_repeat('s', 32)), $this->clock, new Drawer(), 2);
    }

    public function testTheOrganizerDrawsWithoutLearningAnyPair(): void
    {
        $this->exchanges->open('noel', 'olivia', self::PEOPLE, Delivery::InPerson);
        $this->exchanges->draw('noel', 'olivia');

        $overview = $this->exchanges->overview('noel', 'olivia');

        self::assertEquals(new ExchangeOverview('noel', self::PEOPLE, Delivery::InPerson, null, true, []), $overview);
        self::assertSame(['id', 'participants', 'delivery', 'addressesFrom', 'drawn', 'withoutAddress'], array_keys(get_object_vars($overview)));
        $sealed = $this->store->find('noel')?->sealedDraw;
        self::assertIsString($sealed);

        foreach (self::PEOPLE as $person) {
            self::assertStringNotContainsString($person, $sealed);
        }
    }

    public function testEachGiverReadsTheirOwnReceiver(): void
    {
        $this->exchanges->open('noel', 'olivia', self::PEOPLE, Delivery::InPerson);
        $this->exchanges->draw('noel', 'olivia', Constraints::none()->forbidMutual('ana', 'ben'), CyclePolicy::SingleCycle);

        $receivers = array_map(fn (string $giver): string => $this->exchanges->receiverOf('noel', $giver), self::PEOPLE);
        $sorted = $receivers;
        sort($sorted);

        self::assertSame(self::PEOPLE, $sorted);
        self::assertNotSame('ben', $this->exchanges->receiverOf('noel', 'ana'));
        self::assertNotSame('ana', $this->exchanges->receiverOf('noel', 'ben'));

        foreach (self::PEOPLE as $i => $giver) {
            self::assertNotSame($giver, $receivers[$i]);
        }
    }

    public function testTheRulesAndThePolicyReachTheDrawer(): void
    {
        $this->exchanges->open('noel', 'olivia', ['ana', 'ben', 'chloe'], Delivery::InPerson);

        $this->expectException(NoValidDraw::class);

        $this->exchanges->draw('noel', 'olivia', Constraints::none()->forbid('ana', 'ben')->forbid('ana', 'chloe'));
    }

    public function testTheOrganizerOverviewListsWhoGaveNoAddressYet(): void
    {
        $from = new DateTimeImmutable('2026-12-10 00:00:00 UTC');
        $this->exchanges->open('noel', 'olivia', self::PEOPLE, Delivery::ByPost, $from);
        $this->exchanges->giveAddress('noel', 'chloe', '1 rue des Lutins');

        self::assertEquals(
            new ExchangeOverview('noel', self::PEOPLE, Delivery::ByPost, $from, false, ['ana', 'ben', 'david']),
            $this->exchanges->overview('noel', 'olivia'),
        );
    }

    public function testOnlyTheOrganizerSeesTheOverview(): void
    {
        $this->exchanges->open('noel', 'olivia', self::PEOPLE, Delivery::InPerson);

        $this->expectExceptionObject(AccessDenied::notOrganizer());

        $this->exchanges->overview('noel', 'ana');
    }

    public function testOnlyTheOrganizerDraws(): void
    {
        $this->exchanges->open('noel', 'olivia', self::PEOPLE, Delivery::InPerson);

        try {
            $this->exchanges->draw('noel', 'ana');
            self::fail('A participant drew.');
        } catch (AccessDenied $accessDenied) {
            self::assertEquals(AccessDenied::notOrganizer(), $accessDenied);
        }

        self::assertFalse($this->store->find('noel')?->isDrawn());
    }

    public function testAnExchangeIsDrawnOnce(): void
    {
        $this->exchanges->open('noel', 'olivia', self::PEOPLE, Delivery::InPerson);
        $this->exchanges->draw('noel', 'olivia');

        $sealed = $this->store->find('noel')?->sealedDraw;

        try {
            $this->exchanges->draw('noel', 'olivia');
            self::fail('The exchange was drawn twice.');
        } catch (NotAvailable $notAvailable) {
            self::assertEquals(NotAvailable::alreadyDrawn(), $notAvailable);
        }

        self::assertSame($sealed, $this->store->find('noel')?->sealedDraw);
    }

    public function testADrawThatLosesTheRaceIsRefused(): void
    {
        $store = self::createStub(ExchangeRepository::class);
        $store->method('find')->willReturn(new Exchange('noel', 'olivia', self::PEOPLE, Delivery::InPerson));
        $store->method('recordDraw')->willReturn(false);
        $exchanges = new GiftExchanges($store, new Sealer(str_repeat('s', 32)), $this->clock);

        $this->expectExceptionObject(NotAvailable::alreadyDrawn());

        $exchanges->draw('noel', 'olivia');
    }

    public function testAnExchangeIdentifierIsTakenOnce(): void
    {
        $this->exchanges->open('noel', 'olivia', self::PEOPLE, Delivery::InPerson);

        $this->expectExceptionObject(InvalidRequest::because('An exchange "noel" already exists.'));

        $this->exchanges->open('noel', 'ana', ['ben', 'chloe'], Delivery::InPerson);
    }

    public function testAnUnknownExchangeIsNamed(): void
    {
        $this->expectExceptionObject(ExchangeNotFound::withId('nowhere'));

        $this->exchanges->receiverOf('nowhere', 'ana');
    }

    /**
     * @return iterable<string, array{Closure(GiftExchanges): mixed}>
     */
    public static function outsiders(): iterable
    {
        yield 'receiver' => [static fn (GiftExchanges $exchanges): string => $exchanges->receiverOf('noel', 'olivia')];
        yield 'address given' => [static fn (GiftExchanges $exchanges) => $exchanges->giveAddress('noel', 'olivia', 'here')];
        yield 'address read' => [static fn (GiftExchanges $exchanges): string => $exchanges->addressOfReceiver('noel', 'olivia')];
        yield 'question asked' => [static fn (GiftExchanges $exchanges): string => $exchanges->ask('noel', 'olivia', 'Size?')];
        yield 'questions received' => [static fn (GiftExchanges $exchanges): array => $exchanges->questionsReceived('noel', 'olivia')];
        yield 'questions asked' => [static fn (GiftExchanges $exchanges): array => $exchanges->questionsAsked('noel', 'olivia')];
        yield 'answer' => [static fn (GiftExchanges $exchanges) => $exchanges->answer('noel', 'olivia', 'q', 'M')];
    }

    /**
     * @param Closure(GiftExchanges): mixed $act
     */
    #[DataProvider('outsiders')]
    public function testAnOrganizerWhoDoesNotTakePartReadsNoPartOfTheDraw(Closure $act): void
    {
        $this->exchanges->open('noel', 'olivia', self::PEOPLE, Delivery::ByPost);
        $this->exchanges->draw('noel', 'olivia');

        $this->expectExceptionObject(AccessDenied::notParticipant());

        $act($this->exchanges);
    }

    /**
     * @return iterable<string, array{Closure(GiftExchanges): mixed}>
     */
    public static function beforeTheDraw(): iterable
    {
        yield 'receiver' => [static fn (GiftExchanges $exchanges): string => $exchanges->receiverOf('noel', 'ana')];
        yield 'address read' => [static fn (GiftExchanges $exchanges): string => $exchanges->addressOfReceiver('noel', 'ana')];
        yield 'question asked' => [static fn (GiftExchanges $exchanges): string => $exchanges->ask('noel', 'ana', 'Size?')];
        yield 'questions received' => [static fn (GiftExchanges $exchanges): array => $exchanges->questionsReceived('noel', 'ana')];
        yield 'answer' => [static fn (GiftExchanges $exchanges) => $exchanges->answer('noel', 'ana', 'q', 'M')];
    }

    /**
     * @param Closure(GiftExchanges): mixed $act
     */
    #[DataProvider('beforeTheDraw')]
    public function testNothingOfTheDrawExistsBeforeIt(Closure $act): void
    {
        $this->exchanges->open('noel', 'olivia', self::PEOPLE, Delivery::ByPost);

        $this->expectExceptionObject(NotAvailable::notDrawn());

        $act($this->exchanges);
    }

    public function testTheGiverAloneReadsTheAddressOfTheirReceiver(): void
    {
        $this->exchanges->open('noel', 'olivia', self::PEOPLE, Delivery::ByPost);
        $this->exchanges->draw('noel', 'olivia');

        foreach (self::PEOPLE as $person) {
            $this->exchanges->giveAddress('noel', $person, " 1 rue de {$person}\r\nQuébec ");
        }

        foreach (self::PEOPLE as $giver) {
            $receiver = $this->exchanges->receiverOf('noel', $giver);
            self::assertSame("1 rue de {$receiver}\nQuébec", $this->exchanges->addressOfReceiver('noel', $giver));
        }

        foreach (self::PEOPLE as $person) {
            self::assertStringNotContainsString('rue', (string) $this->store->address('noel', $person));
        }
    }

    public function testAnAddressGivenAgainReplacesTheFirst(): void
    {
        $this->exchanges->open('noel', 'olivia', ['ana', 'ben'], Delivery::ByPost);
        $this->exchanges->draw('noel', 'olivia');
        $this->exchanges->giveAddress('noel', 'ben', 'old');
        $this->exchanges->giveAddress('noel', 'ben', 'new');

        self::assertSame('new', $this->exchanges->addressOfReceiver('noel', 'ana'));
    }

    public function testTheAddressWaitsForItsTime(): void
    {
        $this->exchanges->open('noel', 'olivia', ['ana', 'ben'], Delivery::ByPost, new DateTimeImmutable('2026-12-10 00:00:00 UTC'));
        $this->exchanges->draw('noel', 'olivia');
        $this->exchanges->giveAddress('noel', 'ben', '2 rue du Nord');

        try {
            $this->exchanges->addressOfReceiver('noel', 'ana');
            self::fail('The address was shown before its time.');
        } catch (NotAvailable $notAvailable) {
            self::assertEquals(NotAvailable::addressNotYet(), $notAvailable);
        }

        $this->clock->modify('2026-12-10 00:00:00 UTC');

        self::assertSame('2 rue du Nord', $this->exchanges->addressOfReceiver('noel', 'ana'));
    }

    public function testAnAddressNotGivenIsSaid(): void
    {
        $this->exchanges->open('noel', 'olivia', ['ana', 'ben'], Delivery::ByPost);
        $this->exchanges->draw('noel', 'olivia');

        $this->expectExceptionObject(NotAvailable::noAddress());

        $this->exchanges->addressOfReceiver('noel', 'ana');
    }

    public function testAnExchangeInPersonTakesNoAddress(): void
    {
        $this->exchanges->open('noel', 'olivia', ['ana', 'ben'], Delivery::InPerson);

        $this->expectExceptionObject(NotAvailable::inPerson());

        $this->exchanges->giveAddress('noel', 'ana', '1 rue');
    }

    public function testAnExchangeInPersonShowsNoAddress(): void
    {
        $this->exchanges->open('noel', 'olivia', ['ana', 'ben'], Delivery::InPerson);
        $this->exchanges->draw('noel', 'olivia');

        $this->expectExceptionObject(NotAvailable::inPerson());

        $this->exchanges->addressOfReceiver('noel', 'ana');
    }

    public function testTheQuestionReachesTheReceiverWithoutItsGiver(): void
    {
        $this->exchanges->open('noel', 'olivia', self::PEOPLE, Delivery::InPerson);
        $this->exchanges->draw('noel', 'olivia');

        $receiver = $this->exchanges->receiverOf('noel', 'ana');

        $first = $this->exchanges->ask('noel', 'ana', "  Quelle taille ?\r\nEt la couleur ?  ");
        $this->clock->sleep(1);
        $second = $this->exchanges->ask('noel', 'ana', 'Thé ou café ?');

        self::assertMatchesRegularExpression('/\A[0-9a-f]{32}\z/', $first);
        self::assertNotSame($first, $second);
        self::assertEquals([
            new QuestionView($first, "Quelle taille ?\nEt la couleur ?", null),
            new QuestionView($second, 'Thé ou café ?', null),
        ], $this->exchanges->questionsReceived('noel', $receiver));
        self::assertSame(['id', 'question', 'answer'], array_keys(get_object_vars($this->exchanges->questionsReceived('noel', $receiver)[0])));

        foreach (array_diff(self::PEOPLE, [$receiver]) as $other) {
            self::assertSame([], $this->exchanges->questionsReceived('noel', $other));
        }

        $stored = $this->store->question('noel', $first);
        self::assertNotNull($stored);
        self::assertSame(1, $stored->number);
        self::assertSame(2, $this->store->question('noel', $second)?->number);
        self::assertEquals(new DateTimeImmutable('2026-12-01 12:00:00 UTC'), $stored->askedAt);
        self::assertStringNotContainsString('taille', $stored->sealedText);
    }

    public function testTheAnswerReachesTheGiverAlone(): void
    {
        $this->exchanges->open('noel', 'olivia', self::PEOPLE, Delivery::InPerson);
        $this->exchanges->draw('noel', 'olivia');

        $receiver = $this->exchanges->receiverOf('noel', 'ana');
        $id = $this->exchanges->ask('noel', 'ana', 'Quelle taille ?');

        $this->exchanges->answer('noel', $receiver, $id, ' M, merci ');

        self::assertEquals([new QuestionView($id, 'Quelle taille ?', 'M, merci')], $this->exchanges->questionsAsked('noel', 'ana'));
        self::assertEquals([new QuestionView($id, 'Quelle taille ?', 'M, merci')], $this->exchanges->questionsReceived('noel', $receiver));
        self::assertStringNotContainsString('merci', (string) $this->store->question('noel', $id)?->sealedAnswer);

        foreach (array_diff(self::PEOPLE, ['ana']) as $other) {
            self::assertSame([], $this->exchanges->questionsAsked('noel', $other));
        }
    }

    public function testNobodyElseAnswersAQuestion(): void
    {
        $this->exchanges->open('noel', 'olivia', self::PEOPLE, Delivery::InPerson);
        $this->exchanges->draw('noel', 'olivia');

        $receiver = $this->exchanges->receiverOf('noel', 'ana');
        $id = $this->exchanges->ask('noel', 'ana', 'Quelle taille ?');

        foreach (array_diff(self::PEOPLE, [$receiver]) as $other) {
            try {
                $this->exchanges->answer('noel', $other, $id, 'XL');
                self::fail(\sprintf('%s answered a question asked of %s.', $other, $receiver));
            } catch (AccessDenied $refusal) {
                self::assertEquals(AccessDenied::notYourQuestion(), $refusal);
            }
        }

        self::assertNull($this->store->question('noel', $id)?->sealedAnswer);
    }

    public function testAnUnknownQuestionIsRefusedLikeSomeoneElses(): void
    {
        $this->exchanges->open('noel', 'olivia', self::PEOPLE, Delivery::InPerson);
        $this->exchanges->draw('noel', 'olivia');

        $this->expectExceptionObject(AccessDenied::notYourQuestion());

        $this->exchanges->answer('noel', 'ana', 'unknown', 'M');
    }

    public function testAQuestionIsAnsweredOnce(): void
    {
        $this->exchanges->open('noel', 'olivia', self::PEOPLE, Delivery::InPerson);
        $this->exchanges->draw('noel', 'olivia');

        $receiver = $this->exchanges->receiverOf('noel', 'ana');
        $id = $this->exchanges->ask('noel', 'ana', 'Quelle taille ?');
        $this->exchanges->answer('noel', $receiver, $id, 'M');

        try {
            $this->exchanges->answer('noel', $receiver, $id, 'L');
            self::fail('The answer was replaced.');
        } catch (NotAvailable $notAvailable) {
            self::assertEquals(NotAvailable::alreadyAnswered(), $notAvailable);
        }

        self::assertSame('M', $this->exchanges->questionsAsked('noel', 'ana')[0]->answer);
    }

    public function testAGiverAsksAtMostTheirShare(): void
    {
        $this->exchanges->open('noel', 'olivia', self::PEOPLE, Delivery::InPerson);
        $this->exchanges->draw('noel', 'olivia');
        $this->exchanges->ask('noel', 'ana', 'One?');
        $this->exchanges->ask('noel', 'ana', 'Two?');
        $this->exchanges->ask('noel', 'ben', 'Mine?');

        try {
            $this->exchanges->ask('noel', 'ana', 'Three?');
            self::fail('A third question was asked.');
        } catch (NotAvailable $notAvailable) {
            self::assertEquals(NotAvailable::tooManyQuestions(2), $notAvailable);
        }

        self::assertCount(2, $this->exchanges->questionsAsked('noel', 'ana'));
    }

    public function testTwentyQuestionsByDefault(): void
    {
        $exchanges = new GiftExchanges($this->store, new Sealer(str_repeat('s', 32)), $this->clock);
        $exchanges->open('noel', 'olivia', ['ana', 'ben'], Delivery::InPerson);
        $exchanges->draw('noel', 'olivia');

        for ($i = 0; $i < 20; ++$i) {
            $exchanges->ask('noel', 'ana', "Q{$i}?");
        }

        $this->expectExceptionObject(NotAvailable::tooManyQuestions(20));

        $exchanges->ask('noel', 'ana', 'Q20?');
    }

    public function testAGiverMayAskAtLeastOneQuestion(): void
    {
        self::assertInstanceOf(GiftExchanges::class, new GiftExchanges($this->store, new Sealer(str_repeat('s', 32)), $this->clock, maxQuestionsPerGiver: 1));

        $this->expectExceptionObject(InvalidRequest::because('A giver may ask at least one question.'));

        new GiftExchanges($this->store, new Sealer(str_repeat('s', 32)), $this->clock, maxQuestionsPerGiver: 0);
    }

    /**
     * @return iterable<string, array{string, int}>
     */
    public static function badTexts(): iterable
    {
        yield 'empty' => ['', GiftExchanges::MAX_QUESTION];
        yield 'blank' => [" \n ", GiftExchanges::MAX_QUESTION];
        yield 'control character' => ["a\x07b", GiftExchanges::MAX_QUESTION];
        yield 'carriage return alone' => ["a\rb", GiftExchanges::MAX_QUESTION];
        yield 'tab' => ["a\tb", GiftExchanges::MAX_QUESTION];
        yield 'delete' => ["a\x7Fb", GiftExchanges::MAX_QUESTION];
        yield 'not UTF-8' => ["a\xC3", GiftExchanges::MAX_QUESTION];
        yield 'too long' => [str_repeat('é', GiftExchanges::MAX_QUESTION + 1), GiftExchanges::MAX_QUESTION];
    }

    #[DataProvider('badTexts')]
    public function testAQuestionOutOfBoundsIsRefused(string $text, int $max): void
    {
        $this->exchanges->open('noel', 'olivia', self::PEOPLE, Delivery::InPerson);
        $this->exchanges->draw('noel', 'olivia');

        $this->expectExceptionObject(InvalidRequest::because(\sprintf('A text is 1 to %d characters, with line breaks as its only control characters.', $max)));

        $this->exchanges->ask('noel', 'ana', $text);
    }

    public function testTheLongestTextsAreKept(): void
    {
        $this->exchanges->open('noel', 'olivia', ['ana', 'ben'], Delivery::ByPost);
        $this->exchanges->draw('noel', 'olivia');

        $id = $this->exchanges->ask('noel', 'ana', str_repeat('é', GiftExchanges::MAX_QUESTION));
        $this->exchanges->answer('noel', 'ben', $id, str_repeat('é', GiftExchanges::MAX_ANSWER));
        $this->exchanges->giveAddress('noel', 'ben', str_repeat('é', GiftExchanges::MAX_ADDRESS));

        self::assertSame(str_repeat('é', GiftExchanges::MAX_ANSWER), $this->exchanges->questionsAsked('noel', 'ana')[0]->answer);
        self::assertSame(str_repeat('é', GiftExchanges::MAX_ADDRESS), $this->exchanges->addressOfReceiver('noel', 'ana'));
    }

    public function testTooLongAnAnswerIsRefused(): void
    {
        $this->exchanges->open('noel', 'olivia', ['ana', 'ben'], Delivery::InPerson);
        $this->exchanges->draw('noel', 'olivia');

        $id = $this->exchanges->ask('noel', 'ana', 'Q?');

        $this->expectExceptionObject(InvalidRequest::because('A text is 1 to 1000 characters, with line breaks as its only control characters.'));

        $this->exchanges->answer('noel', 'ben', $id, str_repeat('a', GiftExchanges::MAX_ANSWER + 1));
    }

    public function testTooLongAnAddressIsRefused(): void
    {
        $this->exchanges->open('noel', 'olivia', ['ana', 'ben'], Delivery::ByPost);

        $this->expectExceptionObject(InvalidRequest::because('A text is 1 to 1000 characters, with line breaks as its only control characters.'));

        $this->exchanges->giveAddress('noel', 'ben', str_repeat('a', GiftExchanges::MAX_ADDRESS + 1));
    }

    public function testASealedValueMovedToAnotherPlaceDoesNotOpen(): void
    {
        $this->exchanges->open('noel', 'olivia', ['ana', 'ben'], Delivery::ByPost);
        $this->exchanges->draw('noel', 'olivia');
        $this->exchanges->giveAddress('noel', 'ana', 'Ana’s address');

        $this->store->saveAddress('noel', 'ben', (string) $this->store->address('noel', 'ana'));

        $this->expectExceptionObject(TamperedData::create());

        $this->exchanges->addressOfReceiver('noel', 'ana');
    }

    public function testTheOrganizerClosesTheExchange(): void
    {
        $this->exchanges->open('noel', 'olivia', ['ana', 'ben'], Delivery::ByPost);

        try {
            $this->exchanges->close('noel', 'ana');
            self::fail('A participant closed the exchange.');
        } catch (AccessDenied $accessDenied) {
            self::assertEquals(AccessDenied::notOrganizer(), $accessDenied);
        }

        $this->exchanges->close('noel', 'olivia');

        self::assertNull($this->store->find('noel'));
    }

    /**
     * A store that ignores case, as MySQL's default collations do.
     */
    public function testAnExchangeIsNamedAsItWasOpened(): void
    {
        $store = self::createMock(ExchangeRepository::class);
        $store->method('find')->willReturn(new Exchange('noel', 'olivia', self::PEOPLE, Delivery::InPerson));
        $store->expects(self::never())->method('recordDraw');

        $this->expectExceptionObject(ExchangeNotFound::withId('Noel'));

        new GiftExchanges($store, new Sealer(str_repeat('s', 32)), $this->clock)->draw('Noel', 'olivia');
    }

    public function testAParticipantWithdrawsTheirAddress(): void
    {
        $this->exchanges->open('noel', 'olivia', ['ana', 'ben'], Delivery::ByPost);
        $this->exchanges->draw('noel', 'olivia');
        $this->exchanges->giveAddress('noel', 'ana', '1 rue du Nord');
        $this->exchanges->giveAddress('noel', 'ben', '2 rue du Nord');
        $this->exchanges->withdrawAddress('noel', 'ben');

        self::assertSame(['ben'], $this->exchanges->overview('noel', 'olivia')->withoutAddress);
        self::assertSame('1 rue du Nord', $this->exchanges->addressOfReceiver('noel', 'ben'));

        $this->expectExceptionObject(NotAvailable::noAddress());

        $this->exchanges->addressOfReceiver('noel', 'ana');
    }

    public function testNobodyOutsideTheExchangeWithdrawsAnAddress(): void
    {
        $this->exchanges->open('noel', 'olivia', ['ana', 'ben'], Delivery::ByPost);

        $this->expectExceptionObject(AccessDenied::notParticipant());

        $this->exchanges->withdrawAddress('noel', 'olivia');
    }

    public function testAQuestionTakenOverByAnotherGiverDoesNotOpen(): void
    {
        $this->exchanges->open('noel', 'olivia', ['ana', 'ben', 'chloe'], Delivery::InPerson);
        $this->exchanges->draw('noel', 'olivia');

        $id = $this->exchanges->ask('noel', 'ana', 'Quelle taille ?');
        $question = $this->store->question('noel', $id);
        self::assertNotNull($question);
        $this->exchanges->ask('noel', 'ben', 'Quelle couleur ?');
        $this->store->addQuestion(new Question($id, 'noel', 'ben', 2, $question->sealedText, $question->askedAt));

        $this->expectExceptionObject(TamperedData::create());

        $this->exchanges->questionsAsked('noel', 'ben');
    }

    public function testAnAnswerTakenOverByAnotherGiverDoesNotOpen(): void
    {
        $sealer = new Sealer(str_repeat('s', 32));
        $this->exchanges->open('noel', 'olivia', ['ana', 'ben'], Delivery::InPerson);
        $this->store->addQuestion(new Question('q', 'noel', 'ana', 1, $sealer->seal('Q?', 'noel', 'ana', 'q', 'question'), $this->clock->now(), $sealer->seal('M', 'noel', 'ben', 'q', 'answer')));

        $this->expectExceptionObject(TamperedData::create());

        $this->exchanges->questionsAsked('noel', 'ana');
    }

    public function testAQuestionThatLosesItsNumberTakesTheNext(): void
    {
        $exchange = new Exchange('noel', 'olivia', ['ana', 'ben'], Delivery::InPerson);
        $this->exchanges->open('noel', 'olivia', ['ana', 'ben'], Delivery::InPerson);
        $this->exchanges->draw('noel', 'olivia');

        $numbers = [];
        $store = self::createStub(ExchangeRepository::class);
        $store->method('find')->willReturn($this->store->find('noel') ?? $exchange);
        $store->method('questionsFrom')->willReturn([]);
        $store->method('addQuestion')->willReturnCallback(static function (Question $question) use (&$numbers): bool {
            $numbers[] = $question->number;

            return 2 === $question->number;
        });
        $exchanges = new GiftExchanges($store, new Sealer(str_repeat('s', 32)), $this->clock, maxQuestionsPerGiver: 2);
        $exchanges->ask('noel', 'ana', 'Q?');

        self::assertSame([1, 2], $numbers);

        $exchanges = new GiftExchanges($store, new Sealer(str_repeat('s', 32)), $this->clock, maxQuestionsPerGiver: 1);

        $this->expectExceptionObject(NotAvailable::tooManyQuestions(1));

        $exchanges->ask('noel', 'ana', 'Q?');
    }

    public function testAPersonReadsEverythingKeptOnThem(): void
    {
        $this->exchanges->open('fete', 'ana', ['ben', 'chloe'], Delivery::InPerson);
        $this->exchanges->open('noel', 'olivia', ['ana', 'ben'], Delivery::ByPost);
        $this->exchanges->open('pas-tire', 'ana', ['ana', 'chloe'], Delivery::ByPost);
        $this->exchanges->open('sans-elle', 'olivia', ['ben', 'chloe'], Delivery::ByPost);
        $this->exchanges->draw('noel', 'olivia');
        $this->exchanges->giveAddress('noel', 'ana', '1 rue du Nord');
        $this->exchanges->giveAddress('noel', 'ben', '2 rue du Nord');

        $asked = $this->exchanges->ask('noel', 'ana', 'Thé ou café ?');
        $received = $this->exchanges->ask('noel', 'ben', 'Quelle taille ?');
        $this->exchanges->answer('noel', 'ana', $received, 'M');

        self::assertEquals([
            new PersonalPart('fete', true, false, null, [], []),
            new PersonalPart('noel', false, true, '1 rue du Nord', [new QuestionView($asked, 'Thé ou café ?', null)], [new QuestionView($received, 'Quelle taille ?', 'M')]),
            new PersonalPart('pas-tire', true, true, null, [], []),
        ], $this->exchanges->partsOf('ana'));
        self::assertSame([], $this->exchanges->partsOf('zoe'));
    }

    public function testForgettingAPersonTakesTheirAddressQuestionsAndAnswers(): void
    {
        $this->exchanges->open('fete', 'ana', ['ben', 'chloe'], Delivery::InPerson);
        $this->exchanges->open('noel', 'olivia', ['ana', 'ben'], Delivery::ByPost);
        $this->exchanges->open('pas-tire', 'olivia', ['ana', 'chloe'], Delivery::ByPost);
        $this->exchanges->draw('noel', 'olivia');
        $this->exchanges->draw('fete', 'ana');

        $kept = $this->exchanges->ask('fete', 'ben', 'Quelle taille ?');
        $this->exchanges->answer('fete', 'chloe', $kept, 'S');
        $this->exchanges->giveAddress('noel', 'ana', '1 rue du Nord');
        $this->exchanges->giveAddress('pas-tire', 'ana', '1 rue du Nord');
        $this->exchanges->giveAddress('noel', 'ben', '2 rue du Nord');
        $this->exchanges->ask('noel', 'ana', 'Thé ou café ?');

        $received = $this->exchanges->ask('noel', 'ben', 'Quelle taille ?');
        $this->exchanges->answer('noel', 'ana', $received, 'M');

        $this->exchanges->forget('ana');
        $this->exchanges->forget('ana');

        self::assertNull($this->store->address('noel', 'ana'));
        self::assertNull($this->store->address('pas-tire', 'ana'));
        self::assertNotNull($this->store->address('noel', 'ben'));
        self::assertSame([], $this->exchanges->questionsAsked('noel', 'ana'));
        self::assertEquals([new QuestionView($received, 'Quelle taille ?', null)], $this->exchanges->questionsAsked('noel', 'ben'));
        self::assertEquals([new QuestionView($kept, 'Quelle taille ?', 'S')], $this->exchanges->questionsAsked('fete', 'ben'));
        self::assertSame('ben', $this->exchanges->receiverOf('noel', 'ana'));
    }

    /**
     * A store that ignores case may offer another person's exchange.
     */
    public function testAnotherPersonsExchangeIsLeftAlone(): void
    {
        $store = self::createMock(ExchangeRepository::class);
        $store->method('involving')->willReturn([new Exchange('noel', 'olivia', ['Ana', 'ben'], Delivery::ByPost)]);
        $store->expects(self::never())->method('removeAddress');
        $store->expects(self::never())->method('removeQuestionsFrom');
        $exchanges = new GiftExchanges($store, new Sealer(str_repeat('s', 32)), $this->clock);

        self::assertSame([], $exchanges->partsOf('ana'));

        $exchanges->forget('ana');
    }

    public function testThePartsStayAListPastAnotherPersonsExchange(): void
    {
        $store = self::createStub(ExchangeRepository::class);
        $store->method('involving')->willReturn([
            new Exchange('fete', 'olivia', ['Ana', 'ben'], Delivery::InPerson),
            new Exchange('noel', 'olivia', ['ana', 'ben'], Delivery::InPerson),
        ]);
        $parts = new GiftExchanges($store, new Sealer(str_repeat('s', 32)), $this->clock)->partsOf('ana');

        self::assertSame([0], array_keys($parts));
        self::assertSame('noel', $parts[0]->exchange);
    }
}
