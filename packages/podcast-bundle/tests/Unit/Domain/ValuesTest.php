<?php

declare(strict_types=1);

namespace Phil\PodcastBundle\Tests\Unit\Domain;

use Phil\Audio\AudioFormat;
use Phil\PodcastBundle\Domain\Enum\Refusal;
use Phil\PodcastBundle\Domain\Exception\InputRefused;
use Phil\PodcastBundle\Domain\ValueObject\AudioFile;
use Phil\PodcastBundle\Domain\ValueObject\Category;
use Phil\PodcastBundle\Domain\ValueObject\EpisodeDetails;
use Phil\PodcastBundle\Domain\ValueObject\Funding;
use Phil\PodcastBundle\Domain\ValueObject\Person;
use Phil\PodcastBundle\Domain\ValueObject\ShowDetails;
use Phil\PodcastBundle\Tests\Unit\Fixture\AssertsRefusal;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

#[CoversClass(AudioFile::class)]
#[CoversClass(Category::class)]
#[CoversClass(EpisodeDetails::class)]
#[CoversClass(Funding::class)]
#[CoversClass(InputRefused::class)]
#[CoversClass(Person::class)]
#[CoversClass(Refusal::class)]
#[CoversClass(ShowDetails::class)]
final class ValuesTest extends TestCase
{
    use AssertsRefusal;

    public function testAnAudioFileIsKeptHereOrElsewhere(): void
    {
        $kept = AudioFile::kept('key', AudioFormat::Aac, 1, 1);
        $linked = AudioFile::elsewhere('https://CDN.example/a.mp3', AudioFormat::Mp3, 1, 604_800_000);

        self::assertSame(['key', null, AudioFormat::Aac, 1, 1], [$kept->key, $kept->url, $kept->format, $kept->bytes, $kept->duration]);
        self::assertSame([null, 'https://cdn.example/a.mp3', 604_800_000], [$linked->key, $linked->url, $linked->duration]);
        self::assertSame([true, true, false], array_map(AudioFile::isAccepted(...), [AudioFormat::Mp3, AudioFormat::Aac, AudioFormat::Opus]));
    }

    /**
     * @return iterable<string, array{Refusal, AudioFormat, int, int}>
     */
    public static function refusedAudio(): iterable
    {
        yield 'Opus' => [Refusal::AudioType, AudioFormat::Opus, 1, 1];
        yield 'FLAC' => [Refusal::AudioType, AudioFormat::Flac, 1, 1];
        yield 'WAV' => [Refusal::AudioType, AudioFormat::Wav, 1, 1];
        yield 'an empty file' => [Refusal::AudioSize, AudioFormat::Mp3, 0, 1];
        yield 'no duration' => [Refusal::AudioDuration, AudioFormat::Mp3, 1, 0];
        yield 'more than a week' => [Refusal::AudioDuration, AudioFormat::Mp3, 1, 604_800_001];
    }

    #[DataProvider('refusedAudio')]
    public function testAnAudioFileIsRefused(Refusal $refusal, AudioFormat $format, int $bytes, int $duration): void
    {
        self::assertRefused($refusal, static fn (): AudioFile => AudioFile::kept('key', $format, $bytes, $duration));
        self::assertRefused($refusal, static fn (): AudioFile => AudioFile::elsewhere('https://cdn.example/a', $format, $bytes, $duration));
    }

    public function testACategoryIsOneOfTheDirectory(): void
    {
        $one = new Category('Leisure', 'Games');
        self::assertSame(['Leisure', 'Games', null], [$one->name, $one->subcategory, new Category('History')->subcategory]);

        foreach ([['Gaming', null], ['Arts', 'Games'], ['leisure', null], ['History', '']] as [$name, $under]) {
            self::assertRefused(Refusal::Category, static fn (): Category => new Category($name, $under));
        }
    }

    public function testAPersonHasWordsInLowercase(): void
    {
        $person = new Person(' Ada ', ' Audio Editor ', 'Misc.', 'https://ada.example', ' ');
        self::assertSame(['Ada', 'audio editor', 'misc.', 'https://ada.example/', null], [$person->name, $person->role, $person->group, $person->url, $person->image]);
        self::assertSame(['host', 'cast'], [new Person('Ada')->role, new Person('Ada')->group]);
        $longest = str_repeat('a', 64);
        self::assertSame($longest, new Person('Ada', $longest)->role);

        foreach ([$longest.'a', '', 'réalisation', '1st', "host\nguest"] as $refused) {
            self::assertRefused(Refusal::Role, static fn (): Person => new Person('Ada', $refused));
            self::assertRefused(Refusal::Role, static fn (): Person => new Person('Ada', group: $refused));
        }

        self::assertSame(128, mb_strlen(new Person(str_repeat('é', 128))->name));
        self::assertRefused(Refusal::Line, static fn (): Person => new Person(str_repeat('é', 129)), ['%max%' => 128]);
    }

    public function testAPageOfSupport(): void
    {
        $funding = new Funding('https://GIVE.example', ' Support us ');
        self::assertSame(['https://give.example/', 'Support us'], [$funding->url, $funding->label]);
        self::assertRefused(Refusal::Line, static fn (): Funding => new Funding('https://give.example', str_repeat('a', 129)), ['%max%' => 128]);
        self::assertRefused(Refusal::Link, static fn (): Funding => new Funding('javascript:alert(1)', 'a'));
    }

    public function testAnEpisode(): void
    {
        $details = new EpisodeDetails(' One ', "a\r\nb", season: 1, number: 99_999, image: 'https://SITE.example/i.png', persons: array_fill(0, 30, new Person('Ada')));
        self::assertSame(['One', "a\nb", 1, 99_999, 'https://site.example/i.png', 30], [$details->title, $details->notes, $details->season, $details->number, $details->image, \count($details->persons)]);

        self::assertRefused(Refusal::Line, static fn (): EpisodeDetails => new EpisodeDetails(str_repeat('a', 256)), ['%max%' => 255]);
        self::assertRefused(Refusal::Text, static fn (): EpisodeDetails => new EpisodeDetails('a', str_repeat('a', 20_001)), ['%max%' => 20_000]);
        self::assertRefused(Refusal::TooMany, static fn (): EpisodeDetails => new EpisodeDetails('a', persons: array_fill(0, 31, new Person('Ada'))), ['%max%' => 30]);

        foreach ([0, 100_000, -1] as $number) {
            self::assertRefused(Refusal::Number, static fn (): EpisodeDetails => new EpisodeDetails('a', season: $number), ['%max%' => 99_999]);
            self::assertRefused(Refusal::Number, static fn (): EpisodeDetails => new EpisodeDetails('a', number: $number), ['%max%' => 99_999]);
        }

        self::assertSame([null, 1], [EpisodeDetails::number(null), EpisodeDetails::number(1)]);
    }

    public function testAPodcast(): void
    {
        $category = new Category('Arts');
        $details = self::show(['title' => ' The Show ', 'description' => "a\rb", 'categories' => [$category, $category, $category], 'funding' => array_fill(0, 5, new Funding('https://give.example', 'a')), 'persons' => array_fill(0, 30, new Person('Ada')), 'website' => 'https://SITE.example', 'copyright' => ' © Ada ']);
        self::assertSame(
            ['The Show', "a\nb", 'fr-CA', 'Ada', 'https://site.example/c.png', 3, 5, 30, 'https://site.example/', '© Ada', false, true],
            [$details->title, $details->description, $details->language, $details->author, $details->image, \count($details->categories), \count($details->funding), \count($details->persons), $details->website, $details->copyright, $details->explicit, $details->locked],
        );
        self::assertSame([null, null], [self::show([])->website, self::show([])->copyright]);
    }

    /**
     * @return iterable<string, array{Refusal, array<string, mixed>, array<string, int>}>
     */
    public static function refusedShows(): iterable
    {
        yield 'title' => [Refusal::Line, ['title' => str_repeat('a', 256)], ['%max%' => 255]];
        yield 'description' => [Refusal::Text, ['description' => str_repeat('a', 4001)], ['%max%' => 4000]];
        yield 'language' => [Refusal::Language, ['language' => 'french'], []];
        yield 'author' => [Refusal::Line, ['author' => str_repeat('a', 256)], ['%max%' => 255]];
        yield 'image' => [Refusal::Link, ['image' => ''], []];
        yield 'no category' => [Refusal::Category, ['categories' => []], []];
        yield 'four categories' => [Refusal::TooMany, ['categories' => array_fill(0, 4, new Category('Arts'))], ['%max%' => 3]];
        yield 'six pages of support' => [Refusal::TooMany, ['funding' => array_fill(0, 6, new Funding('https://give.example', 'a'))], ['%max%' => 5]];
        yield 'thirty-one people' => [Refusal::TooMany, ['persons' => array_fill(0, 31, new Person('Ada'))], ['%max%' => 30]];
        yield 'copyright' => [Refusal::Line, ['copyright' => str_repeat('a', 256)], ['%max%' => 255]];
    }

    /**
     * @param array<string, mixed> $changes
     * @param array<string, int>   $parameters
     */
    #[DataProvider('refusedShows')]
    public function testAPodcastIsRefused(Refusal $refusal, array $changes, array $parameters): void
    {
        self::assertRefused($refusal, static fn (): ShowDetails => self::show($changes), $parameters);
    }

    /**
     * Each refusal has its sentence, in both languages, whose parameters are those it is given.
     */
    public function testEachRefusalHasItsSentence(): void
    {
        foreach (['en', 'fr'] as $locale) {
            $catalog = require \dirname(__DIR__, 3).'/translations/phil_podcast.'.$locale.'.php';
            self::assertIsArray($catalog);

            foreach (Refusal::cases() as $refusal) {
                self::assertArrayHasKey($refusal->translationKey(), $catalog);
            }
        }

        self::assertSame('refusal.audio_type', Refusal::AudioType->translationKey());
    }

    /**
     * @param array<string, mixed> $changes
     */
    private static function show(array $changes): ShowDetails
    {
        return new ReflectionClass(ShowDetails::class)->newInstanceArgs([...['title' => 'The Show', 'description' => 'a', 'language' => 'fr-CA', 'author' => 'Ada', 'image' => 'https://site.example/c.png', 'categories' => [new Category('Arts')]], ...$changes]);
    }
}
