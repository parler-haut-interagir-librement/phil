<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Tests\Unit\Infrastructure\Http;

use DateTimeZone;
use Phil\SpeakersBundle\Domain\Enum\Refusal;
use Phil\SpeakersBundle\Domain\Exception\InputRefused;
use Phil\SpeakersBundle\Domain\ValueObject\AvailabilityWindows;
use Phil\SpeakersBundle\Domain\ValueObject\ProfileLink;
use Phil\SpeakersBundle\Domain\ValueObject\SpeakerProfile;
use Phil\SpeakersBundle\Infrastructure\Http\SpaceForm;
use Phil\SpeakersBundle\Tests\Unit\Fixture\Refused;
use Phil\SpeakersBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\InputBag;

#[CoversClass(SpaceForm::class)]
final class SpaceFormTest extends TestCase
{
    use Refused;

    public function testAProfileAndItsRows(): void
    {
        $fields = new InputBag(['name' => 'Ana', 'pronouns' => 'she/her', 'headline' => 'Cartographer', 'biography' => 'Maps', 'link_label' => [3 => ' ', 5 => ' Site ', 6 => ['x'], 7 => 'Blog'], 'link_url' => ['', ' https://example.org/ ', '', 'https://example.org/blog', 'https://example.org/without-a-row']]);
        self::assertEquals(new SpeakerProfile('Ana', 'she/her', 'Cartographer', 'Maps', [new ProfileLink('Site', 'https://example.org/'), new ProfileLink('Blog', 'https://example.org/blog')]), SpaceForm::profile($fields));
        self::assertEquals(new SpeakerProfile('Ana'), SpaceForm::profile(new InputBag(['name' => 'Ana', 'link_label' => 'Site', 'link_url' => 'https://example.org/'])));
        self::assertRefused(Refusal::Link, static fn (): SpeakerProfile => SpaceForm::profile(new InputBag(['name' => 'Ana', 'link_label' => ['Site'], 'link_url' => [['x']]])));
        self::assertRefused(Refusal::Link, static fn (): SpeakerProfile => SpaceForm::profile(new InputBag(['name' => 'Ana', 'link_label' => ['Site']])));
    }

    public function testNoMoreRowsThanTheBounds(): void
    {
        $most = SpeakerProfile::MAX_LINKS;
        $rows = static fn (int $number): InputBag => new InputBag(['name' => 'Ana', 'link_label' => [...array_fill(0, $number, 'Site'), '', ''], 'link_url' => array_fill(0, $number, 'https://example.org/')]);
        self::assertCount($most, SpaceForm::profile($rows($most))->links);

        self::assertRefused(Refusal::TooManyLinks, static fn (): SpeakerProfile => SpaceForm::profile($rows($most + 1)), ['%max%' => $most]);
        self::assertRefused(Refusal::TooManyWindows, static fn (): ?AvailabilityWindows => SpaceForm::availability(new InputBag(['answer' => 'windows', 'from' => array_fill(0, 51, 'x'), 'until' => []]), new DateTimeZone('UTC'), null), ['%max%' => 50]);
    }

    /**
     * @param array<string, array<int, string>|string> $posted
     * @param list<string>|null                        $expected
     */
    #[DataProvider('answers')]
    public function testTheAnswerOfASpeaker(array $posted, ?AvailabilityWindows $before, ?array $expected): void
    {
        $answer = SpaceForm::availability(new InputBag($posted), new DateTimeZone('America/Toronto'), $before);
        self::assertSame($expected, $answer instanceof AvailabilityWindows ? World::shown($answer) : null);
    }

    /**
     * @return iterable<string, array{array<string, array<int, string>|string>, AvailabilityWindows|null, list<string>|null}>
     */
    public static function answers(): iterable
    {
        $typed = ['from' => ['', '2027-04-10T09:00'], 'until' => ['', '2027-04-10T12:00']];
        $times = World::windows('2027-04-10 09:00', '2027-04-10 12:00');
        $never = new AvailabilityWindows([]);

        yield 'times' => [['answer' => 'windows'] + $typed, null, ['10 09:00-12:00']];
        yield 'no answer' => [['answer' => 'unknown'], $times, null];
        yield 'nothing posted' => [[], $times, null];
        yield 'never' => [['answer' => 'never'], null, []];
        yield 'never again' => [['answer' => 'never'], $never, []];
        yield 'times typed without the answer, none given before' => [['answer' => 'unknown'] + $typed, null, ['10 09:00-12:00']];
        yield 'times typed without the answer, never before' => [['answer' => 'never'] + $typed, $never, ['10 09:00-12:00']];
        yield 'times shown again, now never' => [['answer' => 'never'] + $typed, $times, []];
        yield 'times shown again, now no answer' => [['answer' => 'unknown'] + $typed, $times, null];
        yield 'times typed, now never' => [['answer' => 'never'] + $typed, null, []];
        yield 'times typed, back to no answer' => [['answer' => 'unknown'] + $typed, $never, null];
        yield 'a row with an end of spaces' => [['answer' => 'windows', 'from' => ['', '2027-04-10T09:00'], 'until' => ['  ', '2027-04-10T12:00 ']], null, ['10 09:00-12:00']];
        yield 'rows with gaps' => [['answer' => 'windows', 'from' => [4 => '2027-04-10T09:00'], 'until' => [7 => '2027-04-10T12:00']], null, ['10 09:00-12:00']];
        yield 'the hour before the clocks go back' => [['answer' => 'windows', 'from' => ['2027-11-07T00:30'], 'until' => ['2027-11-07T01:30']], null, ['07 00:30-01:30']];
    }

    /**
     * @param list<mixed> $from
     * @param list<mixed> $until
     */
    #[DataProvider('wrongTimes')]
    public function testATimeThatIsNone(array $from, array $until): void
    {
        self::assertRefused(Refusal::Window, static fn (): ?AvailabilityWindows => SpaceForm::availability(new InputBag(['answer' => 'windows', 'from' => $from, 'until' => $until]), new DateTimeZone('America/Toronto'), null));
    }

    /**
     * @return iterable<string, array{list<mixed>, list<mixed>}>
     */
    public static function wrongTimes(): iterable
    {
        yield 'none' => [[], []];
        yield 'blank rows' => [['', ' '], [' ', '']];
        yield 'a start alone' => [['2027-04-10T09:00'], []];
        yield 'an end alone' => [[''], ['2027-04-10T09:00']];
        yield 'backwards' => [['2027-04-10T12:00'], ['2027-04-10T09:00']];
        yield 'one of two backwards' => [['2027-04-10T09:00', '2027-04-10T15:00'], ['2027-04-10T12:00', '2027-04-10T14:00']];
        yield 'no such day' => [['2027-02-30T09:00'], ['2027-04-10T09:00']];
        yield 'an hour the clocks skip' => [['2027-03-14T02:30'], ['2027-03-14T12:00']];
        yield 'seconds' => [['2027-04-10T09:00:00'], ['2027-04-10T12:00']];
        yield 'words' => [['tomorrow'], ['2027-04-10T12:00']];
        yield 'a list' => [[['2027-04-10T09:00']], ['2027-04-10T12:00']];
    }

    public function testAFormThatArrivedWhole(): void
    {
        SpaceForm::checkComplete(new InputBag(['complete' => '']));
        self::assertRefused(Refusal::CutShort, static fn () => SpaceForm::checkComplete(new InputBag(['name' => 'Ana'])));
    }

    /**
     * What is of another shape than the page posts is dropped: a template would fail to write it.
     */
    public function testWhatFillsTheFormAgain(): void
    {
        $posted = new InputBag(['name' => 'Ana', 'biography' => ['a list'], 'from' => [4 => 'a', 5 => ['b'], 6 => 'c'], 'until' => 'a string', 'link_label' => ['l'], 'link_url' => ['u'], 'revision' => 3]);
        self::assertSame(['name' => 'Ana', 'from' => ['a', '', 'c'], 'link_label' => ['l'], 'link_url' => ['u']], SpaceForm::posted($posted, InputRefused::because(Refusal::Csrf)));
        self::assertNull(SpaceForm::posted($posted, InputRefused::because(Refusal::CutShort)));
    }
}
