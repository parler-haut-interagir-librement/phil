<?php

declare(strict_types=1);

namespace Phil\Credits\Tests\Benchmark;

use Closure;
use Phil\Bench\Attribute\Groups;
use Phil\Credits\Contributor;
use Phil\Credits\Credit;
use Phil\Credits\CreditGroup;
use Phil\Credits\Credits;
use Phil\Credits\Export\HtmlCredits;
use Phil\Credits\Export\SchemaOrgCredits;
use Phil\Credits\Format\CreditsJson;
use Phil\Credits\Relator;
use Phil\Credits\StandardGroup;
use Phil\Credits\Terms;

/**
 * The largest group, five thousand names such as the backers of a book: its page, its export, its reading; and as many
 * namesakes, each with a page of their own.
 */
#[Groups('credits')]
final readonly class CreditsBench
{
    private Credits $credits;

    private Credits $namesakes;

    private string $json;

    private Terms $terms;

    public function __construct()
    {
        $this->terms = Terms::english();
        $this->credits = $this->credits(static fn (int $i): Contributor => Contributor::person('Backer '.$i));
        $this->namesakes = $this->credits(static fn (int $i): Contributor => Contributor::person('Ann', url: 'https://a.example/'.$i));
        $this->json = CreditsJson::encode($this->credits);
    }

    public function benchThePage(): void
    {
        new HtmlCredits($this->terms)->render($this->credits);
    }

    public function benchTheProperties(): void
    {
        SchemaOrgCredits::properties($this->credits, $this->terms);
    }

    public function benchTheReading(): void
    {
        CreditsJson::decode($this->json);
    }

    public function benchFiveThousandNamesakes(): void
    {
        $this->namesakes->contributors();
    }

    /**
     * @param Closure(int): Contributor $contributor
     */
    private function credits(Closure $contributor): Credits
    {
        return Credits::of(null, [CreditGroup::standard(StandardGroup::Support, array_map(
            static fn (int $i): Credit => Credit::of($contributor($i), [Relator::Funder]),
            range(1, CreditGroup::CREDITS),
        ))]);
    }
}
