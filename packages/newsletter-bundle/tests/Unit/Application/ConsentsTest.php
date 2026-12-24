<?php

declare(strict_types=1);

namespace Phil\NewsletterBundle\Tests\Unit\Application;

use Phil\NewsletterBundle\Application\Consents;
use Phil\NewsletterBundle\Application\SubscribeOutcome;
use Phil\NewsletterBundle\Application\Subscriptions;
use Phil\NewsletterBundle\Domain\Enum\ConsentSource;
use Phil\NewsletterBundle\Domain\Enum\ImpliedConsent;
use Phil\NewsletterBundle\Domain\Exception\InvalidNewsletterValue;
use Phil\NewsletterBundle\Domain\Model\MailingList;
use Phil\NewsletterBundle\Domain\Model\Subscriber;
use Phil\NewsletterBundle\Domain\ValueObject\ConsentEvidence;
use Phil\NewsletterBundle\Domain\ValueObject\ConsentRecord;
use Phil\NewsletterBundle\Domain\ValueObject\Site;
use Phil\NewsletterBundle\Infrastructure\Automations\SubscribeAction;
use Phil\NewsletterBundle\Infrastructure\Automations\UnsubscribeAction;
use Phil\NewsletterBundle\Infrastructure\Console\PurgeConsentsCommand;
use Phil\NewsletterBundle\Tests\Unit\Fixture\Newsletter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;

#[CoversClass(Consents::class)]
#[CoversClass(ConsentRecord::class)]
#[CoversClass(PurgeConsentsCommand::class)]
#[CoversClass(Subscriptions::class)]
#[CoversClass(SubscribeAction::class)]
#[CoversClass(UnsubscribeAction::class)]
final class ConsentsTest extends TestCase
{
    private Newsletter $newsletter;

    private Consents $consents;

    protected function setUp(): void
    {
        $this->newsletter = new Newsletter();
        $this->consents = new Consents($this->newsletter->consents, $this->newsletter->clock);
    }

    public function testADoubleOptInKeepsTheRequestThenTheConfirmationThenTheUnsubscription(): void
    {
        $list = $this->newsletter->list();
        $this->newsletter->subscriptions->subscribe($list, 'Ada@example.com', new ConsentEvidence(ConsentSource::Form, 'Send me the news.', '3'));
        self::assertSame(['news requested form'], $this->history());

        $this->newsletter->clock->sleep(60);
        $id = $this->subscriber()->id;
        self::assertTrue($this->newsletter->subscriptions->confirm($id, $list->id));
        self::assertFalse($this->newsletter->subscriptions->confirm($id, $list->id));
        $this->newsletter->subscriptions->leave($id);
        self::assertFalse($this->newsletter->subscriptions->leave($id));

        self::assertSame(['news requested form', 'news given confirmation', 'news withdrawn unsubscribe'], $this->history());
        $first = $this->consents->history(Site::default(), ' ADA@example.com ')[0];
        self::assertSame(['Send me the news.', '3', '2026-11-13 10:00:00'], [$first->evidence->wording, $first->evidence->formVersion, $first->at->format('Y-m-d H:i:s')]);
    }

    public function testASubscriptionWithoutDoubleOptInAndAListJoinedAreGivenAtOnce(): void
    {
        $news = $this->newsletter->list('news', false);
        $this->newsletter->subscriptions->subscribe($news, 'ada@example.com', Newsletter::consent());
        $this->newsletter->subscriptions->subscribe($news, 'ada@example.com', Newsletter::consent());
        $this->newsletter->subscriptions->join($this->subscriber()->id, $this->newsletter->list('offers'), Newsletter::consent());

        self::assertSame(['news given application', 'offers given application'], $this->history());
    }

    public function testASubscriptionWithoutProofIsRefusedBeforeAnything(): void
    {
        $list = $this->newsletter->list();
        $refused = InvalidNewsletterValue::because('A subscription needs the proof of the consent: the text the person agreed to, or the reason their consent is implied.');

        // The address is not one either: the proof is asked for first, so that the refusal tells nothing of the address.
        foreach (['ada@example.com', 'not an address'] as $email) {
            foreach (ConsentSource::cases() as $source) {
                try {
                    $this->newsletter->subscriptions->subscribe($list, $email, new ConsentEvidence($source, formVersion: '3'));
                    self::fail('No proof was asked for.');
                } catch (InvalidNewsletterValue $exception) {
                    self::assertSame($refused->getMessage(), $exception->getMessage());
                }
            }
        }

        self::assertNull($this->newsletter->subscribers->byEmail(Site::default(), 'ada@example.com'));
        self::assertSame([], $this->history());
        self::assertSame([], $this->newsletter->bus->envelopes);
    }

    public function testAnImpliedConsentKeepsItsReasonAndStillConfirmsADoubleOptIn(): void
    {
        $implied = new ConsentEvidence(ConsentSource::Application, implied: ImpliedConsent::NonBusinessRelationship);

        self::assertSame(SubscribeOutcome::ConfirmationSent, $this->newsletter->subscriptions->subscribe($this->newsletter->list(), 'ada@example.com', $implied));
        self::assertSame(['news requested application'], $this->history());
        self::assertEquals($implied, $this->consents->history(Site::default(), 'ada@example.com')[0]->evidence);
    }

    public function testAnApplicationProvesTheConsentToJoinAListAndAnAutomationItsProvenanceOnly(): void
    {
        $this->newsletter->subscriptions->subscribe($this->newsletter->list('news', false), 'ada@example.com', Newsletter::consent());
        $id = $this->subscriber()->id;
        $offers = $this->newsletter->list('offers');

        foreach ([ConsentSource::Application, ConsentSource::Preferences] as $source) {
            try {
                $this->newsletter->subscriptions->join($id, $offers, new ConsentEvidence($source));
                self::fail('No proof was asked for.');
            } catch (InvalidNewsletterValue) {
                self::assertSame(['news given application'], $this->history());
            }
        }

        self::assertTrue($this->newsletter->subscriptions->join($id, $offers, new ConsentEvidence(ConsentSource::Automation)));
        self::assertTrue($this->newsletter->subscriptions->join($id, $this->newsletter->list('events'), new ConsentEvidence(ConsentSource::Application, implied: ImpliedConsent::PublishedAddress)));
        self::assertSame(['news given application', 'offers given automation', 'events given application'], $this->history());
    }

    public function testTheErasureWithdrawsWhatStillHoldsAndTheProofOutlivesIt(): void
    {
        $news = $this->newsletter->list('news', false);
        $offers = $this->newsletter->list('offers', false);
        $this->newsletter->subscriptions->subscribe($news, 'ada@example.com', Newsletter::consent());
        $this->newsletter->subscriptions->subscribe($offers, 'ada@example.com', Newsletter::consent());

        $ada = $this->subscriber();
        $this->newsletter->subscriptions->leave($ada->id, $offers->id);

        $this->newsletter->subscriptions->forget($ada);

        self::assertNull($this->newsletter->subscribers->get($ada->id));
        self::assertSame(['news given application', 'offers given application', 'offers withdrawn unsubscribe', 'news withdrawn erasure'], $this->history());
    }

    public function testThePurgeWaitsForTheProofToBeUselessToTheDay(): void
    {
        $this->newsletter->subscriptions->subscribe($this->newsletter->list('news', false), 'ada@example.com', Newsletter::consent());
        $this->newsletter->subscriptions->leave($this->subscriber()->id);

        $command = new Application();
        $command->addCommand(new PurgeConsentsCommand($this->consents));

        $tester = new CommandTester($command->find('phil:newsletter:purge-consents'));
        self::assertSame(1000, $command->find('phil:newsletter:purge-consents')->getDefinition()->getArgument('limit')->getDefault());

        $this->newsletter->clock->modify('+3 years');
        self::assertSame(0, $tester->execute([]));
        self::assertStringContainsString('0 consent histories were deleted.', $tester->getDisplay());
        self::assertCount(2, $this->history());

        $this->newsletter->clock->sleep(1);
        self::assertSame(0, new Consents($this->newsletter->consents, $this->newsletter->clock, 4)->purge(10));
        $tester->execute([]);
        self::assertStringContainsString('1 consent histories were deleted.', $tester->getDisplay());
        self::assertSame([], $this->history());
    }

    public function testAPurgeDeletesOneHistoryAtLeast(): void
    {
        foreach (['ada', 'bob'] as $name) {
            $this->newsletter->subscriptions->subscribe($this->newsletter->list('news', false), $name.'@example.com', Newsletter::consent());
            $subscriber = $this->newsletter->subscribers->byEmail(Site::default(), $name.'@example.com');
            self::assertInstanceOf(Subscriber::class, $subscriber);
            $this->newsletter->subscriptions->leave($subscriber->id);
        }

        $this->newsletter->clock->modify('+4 years');

        self::assertSame([1, 1, 0], [$this->consents->purge(0), $this->consents->purge(1), $this->consents->purge(1)]);
    }

    public function testAProofShorterThanThePrescriptionIsRefused(): void
    {
        $this->expectExceptionObject(InvalidNewsletterValue::because('The proof of a consent is kept 3 years at least after its withdrawal.'));

        new Consents($this->newsletter->consents, $this->newsletter->clock, 2);
    }

    private function subscriber(): Subscriber
    {
        $subscriber = $this->newsletter->subscribers->byEmail(Site::default(), 'ada@example.com');
        self::assertInstanceOf(Subscriber::class, $subscriber);

        return $subscriber;
    }

    /**
     * @return list<string> the list, the act and the source of each record
     */
    private function history(): array
    {
        return array_map(function (ConsentRecord $record): string {
            $list = $this->newsletter->lists->get($record->listId);
            self::assertInstanceOf(MailingList::class, $list);

            return $list->key.' '.$record->act->value.' '.$record->evidence->source->value;
        }, $this->consents->history(Site::default(), 'ada@example.com'));
    }
}
