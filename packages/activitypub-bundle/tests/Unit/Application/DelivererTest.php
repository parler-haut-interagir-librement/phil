<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Tests\Unit\Application;

use Phil\ActivitypubBundle\Application\Delivery\Deliverer;
use Phil\ActivitypubBundle\Application\Delivery\Delivery;
use Phil\ActivitypubBundle\Application\Delivery\DeliveryOutcome;
use Phil\ActivitypubBundle\Domain\ValueObject\Address;
use Phil\ActivitypubBundle\Tests\Fixtures\Actors;
use Phil\ActivitypubBundle\Tests\Fixtures\Federation;
use Phil\ActivitypubBundle\Tests\Fixtures\RecordingTransport;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Deliverer::class)]
final class DelivererTest extends TestCase
{
    private RecordingTransport $transport;

    protected function setUp(): void
    {
        $this->transport = new RecordingTransport();
    }

    public function testADeliveryIsSignedAndPosted(): void
    {
        self::assertSame(DeliveryOutcome::Delivered, $this->deliverer(202)->deliver($this->delivery()));

        self::assertCount(1, $this->transport->posts);
        [$inbox, $headers, $body] = $this->transport->posts[0];
        self::assertSame('https://remote.example/inbox', $inbox);
        self::assertSame('{"type":"Create"}', $body);
        self::assertSame('application/activity+json', $headers['Content-Type']);
        self::assertStringContainsString('("@method" "@target-uri" "content-digest");created=1796644800;keyid="'.Federation::LOCAL.'#main-key"', $headers['Signature-Input']);
    }

    /**
     * @return iterable<string, array{int, DeliveryOutcome}>
     */
    public static function statuses(): iterable
    {
        yield '200' => [200, DeliveryOutcome::Delivered];
        yield '299' => [299, DeliveryOutcome::Delivered];
        yield '199' => [199, DeliveryOutcome::Abandoned];
        yield '300' => [300, DeliveryOutcome::Abandoned];
        yield '404' => [404, DeliveryOutcome::Abandoned];
        yield '410' => [410, DeliveryOutcome::Abandoned];
        yield '408' => [408, DeliveryOutcome::Retry];
        yield '429' => [429, DeliveryOutcome::Retry];
        yield '499' => [499, DeliveryOutcome::Abandoned];
        yield '500' => [500, DeliveryOutcome::Retry];
        yield '503' => [503, DeliveryOutcome::Retry];
    }

    #[DataProvider('statuses')]
    public function testTheStatusDecidesWhatFollows(int $status, DeliveryOutcome $outcome): void
    {
        self::assertSame($outcome, $this->deliverer($status)->deliver($this->delivery()));
    }

    public function testAServerThatDoesNotAnswerIsTriedAgain(): void
    {
        self::assertSame(DeliveryOutcome::Retry, $this->deliverer(null)->deliver($this->delivery()));
    }

    public function testADeliveryOfAGoneActorIsAbandoned(): void
    {
        $delivery = new Delivery(Address::of('https://remote.example/inbox'), Address::of('https://example.com/actors/gone'), '{}', ['remote.example']);

        self::assertSame(DeliveryOutcome::SignerGone, $this->deliverer(202)->deliver($delivery));
        self::assertSame([], $this->transport->posts);
    }

    private function delivery(): Delivery
    {
        return new Delivery(Address::of('https://remote.example/inbox'), Address::of(Federation::LOCAL), '{"type":"Create"}', ['remote.example']);
    }

    private function deliverer(?int $status): Deliverer
    {
        $this->transport = new RecordingTransport($status);

        return new Deliverer(new Actors(Federation::local()), Federation::knock(), $this->transport);
    }
}
