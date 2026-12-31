# Podcasts and episodes

The services check no right: call them from a controller or a command that does.

## A podcast

```php
use Phil\PodcastBundle\Application\Podcasts;
use Phil\PodcastBundle\Domain\ValueObject\Category;
use Phil\PodcastBundle\Domain\ValueObject\Funding;
use Phil\PodcastBundle\Domain\ValueObject\Person;
use Phil\PodcastBundle\Domain\ValueObject\ShowDetails;

$podcast = $podcasts->create('dice-and-tales', new ShowDetails(
    title: 'Dice and Tales',
    description: 'Two friends talk about the games they play.',
    language: 'en-CA',
    author: 'Ana Lopes',
    image: 'https://example.org/images/dice-and-tales.jpg',
    categories: [new Category('Leisure', 'Games')],
    funding: [new Funding('https://example.org/support', 'Support the podcast')],
    persons: [new Person('Ana Lopes'), new Person('Sam Roy', 'co-host')],
));
```

- The **slug** and the `podcast:guid`, derived from the address of the feed, never change. `update()` changes the rest.
- The **cover** is the address of an image. Apple asks for a JPEG or PNG square of 1400 to 3000 pixels; the bundle does
  not check it.
- The **categories** are those of Apple Podcasts, in English, one to three: `Category::ALL` lists them.
- `type` is `ShowType::Episodic`, or `ShowType::Serial` for a story heard in order.
- `locked`, true by default, tells the other platforms not to import the feed.

`remove()` deletes the podcast, its episodes, their files and its private feeds.

## An episode

```php
use Phil\PodcastBundle\Application\EpisodeAudio;
use Phil\PodcastBundle\Application\Episodes;
use Phil\PodcastBundle\Domain\ValueObject\EpisodeDetails;

$episode = $episodes->add($podcast->id, 'the-first-campaign', new EpisodeDetails(
    title: 'The first campaign',
    notes: "How a table is born.\n\nRecorded in Montreal.",
    season: 1,
    number: 1,
));

$audio->keep($episode->id, $uploadedFile->getPathname());
$episodes->publish($episode->id);
```

An episode is a draft until it is published. `publish()` takes a date: with one to come, the episode is out by itself
when the date comes; nothing runs then, and no event is dispatched. `unpublish()` makes it a draft again.

The notes are plain text; they may also come [in HTML](#the-rich-notes).

The season and the number are yours to write. When an episode is about to be published for the first time,
`proposedNumber()` gives the next number of its season, for the author to confirm or to change:

```php
$proposed = $episodes->proposedNumber($episode->id); // shown in the form
$episodes->publish($episode->id, number: $number);   // what the author sent
```

It counts the full episodes published, even those withdrawn since: a draft given up leaves no hole. It is null for a
trailer or a bonus. `publish()` without a number writes none, and `update()` changes it later. Apple Podcasts asks for a
number on each episode of a serial podcast.

### The rich notes

`richNotes` takes the notes in HTML, 100,000 characters at most, beside the plain ones:

```php
new EpisodeDetails(
    title: 'The first campaign',
    notes: 'How a table is born. The rules: https://example.org/rules',
    richNotes: '<p>How a table is born.</p><ul><li><a href="https://example.org/rules">The rules</a></li></ul>',
);
```

The feed carries them in `content:encoded`, and the page of the episode shows them in place of the plain ones. Fill both:
the plain ones are the `description` of the feed, which every application reads; without them, it is the HTML.

`symfony/html-sanitizer` makes the HTML safe when `EpisodeDetails` is built. It keeps the text, the headings from `h2`
to `h6`, the lists, the tables, the links and the images; it removes the scripts, the styles, the classes, the forms and
the frames. A link keeps its address when it is absolute, in `http`, `https` or `mailto`, and an image when it is in
`http` or `https`: a feed is read away from your site, where `/rules` leads nowhere.

- An image is asked to its own host by whoever reads the notes, and your content security policy must allow that host.
- What is in the table is shown as it is. A migration that writes the column itself takes the safe HTML from
  `new EpisodeDetails($title, richNotes: $html)->richNotes`.

## The audio

`EpisodeAudio::keep()` copies a local file. Its type is read from its content: MP3, or AAC in an M4A file; an MP4 video,
which has the same container, is not told apart. Its duration is read by the `MetadataReader` of `phil/audio`, which
`phil/audio-bundle` registers with ffprobe; without it, or when it cannot tell, give the duration in milliseconds:

```php
$audio->keep($episode->id, $path, duration: 2_712_000);
```

`EpisodeAudio::link()` names a file kept elsewhere, with its size and its duration. The feed still gives the address of
your site, which counts the download, then redirects. Whoever has the address of that file can hear it, so an episode
for the subscribers refuses it.

The files are read from a local path and sent by PHP. Behind nginx or Apache, let the server send them, with
`BinaryFileResponse::trustXSendfileTypeHeader()` and the `X-Sendfile-Type` header.

## The chapters and the transcripts

```php
use Phil\PodcastBundle\Application\EpisodeTexts;
use Phil\TimedText\ChapterFormat;
use Phil\TimedText\TranscriptFormat;

$texts->saveTranscript($episode->id, 'en-CA', $webVtt, TranscriptFormat::WebVtt);
$texts->saveChapters($episode->id, $json, ChapterFormat::Json);
```

A transcript comes in as WebVTT, SRT, Podcasting 2.0 JSON or HTML, one per language, 4 MiB at most; it is offered as
WebVTT, SRT and JSON; the names of the voices, when it has them, are in the WebVTT and the JSON. The styles and the
comments of a WebVTT file are left out. Give `captions: true` for a transcript that also writes the sounds,
`[applause]`, for who does not hear them: the feed then says `rel="captions"`. Chapters come in as Podcasting 2.0 JSON or
WebVTT, 1000 at most.

Both follow their episode: what a draft, an episode to come or one for the subscribers holds is never served to who may
not hear it.

## The pages

The page of a podcast lists its episodes, the newest first, or the oldest first when it is
`ShowType::Serial`. The page of an episode has the player of the browser, the
notes, the people, the chapters as links into the audio, and the text of the transcript in the language of the podcast,
with the name of the voice where the transcript says it.
They work without JavaScript.

## A refusal

A value refused throws `InputRefused`. Its `refusal` has a translation in the domain `phil_podcast`:

```php
use Phil\PodcastBundle\Domain\Exception\InputRefused;

try {
    $episodes->publish($id);
} catch (InputRefused $refused) {
    $message = $translator->trans($refused->refusal->translationKey(), $refused->parameters, 'phil_podcast');
}
```
