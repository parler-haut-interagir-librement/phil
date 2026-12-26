<!-- phil-dev source-sha256=4310980f349e307fade2638190737922a5fe732173e85af57709aaf7bb6b2505 -->
# Balados et épisodes

Les services ne vérifient aucun droit : appelez-les d'un contrôleur ou d'une commande qui le fait.

## Un balado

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

- Le **slug** et le `podcast:guid`, tiré de l'adresse du fil, ne changent jamais. `update()` change le reste.
- La **pochette** est l'adresse d'une image. Apple demande un carré JPEG ou PNG de 1400 à 3000 pixels ; le bundle ne le
  vérifie pas.
- Les **catégories** sont celles d'Apple Podcasts, en anglais, d'une à trois : `Category::ALL` les énumère.
- `type` est `ShowType::Episodic`, ou `ShowType::Serial` pour une histoire qui s'écoute dans l'ordre.
- `locked`, vrai par défaut, dit aux autres plateformes de ne pas importer le fil.

`remove()` supprime le balado, ses épisodes, leurs fichiers et ses fils privés.

## Un épisode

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

Un épisode est un brouillon jusqu'à sa publication. `publish()` accepte une date : si elle est à venir, l'épisode paraît
de lui-même quand elle arrive ; rien ne s'exécute à ce moment et aucun événement n'est émis. `unpublish()` en refait un
brouillon.

Les notes sont du texte simple.

La saison et le numéro sont à vous d'écrire. Quand un épisode va être publié pour la première fois, `proposedNumber()`
donne le numéro suivant de sa saison, que l'auteur confirme ou change :

```php
$proposed = $episodes->proposedNumber($episode->id); // shown in the form
$episodes->publish($episode->id, number: $number);   // what the author sent
```

Il compte les épisodes complets publiés, même ceux retirés depuis : un brouillon abandonné ne laisse pas de trou. Il est
nul pour une bande-annonce ou un supplément. `publish()` sans numéro n'en écrit aucun, et `update()` le change plus
tard. Apple Podcasts demande un numéro à chaque épisode d'un balado en série.

## L'audio

`EpisodeAudio::keep()` copie un fichier local. Son type est lu dans son contenu : MP3, ou AAC dans un fichier M4A ; une
vidéo MP4, qui a le même conteneur, n'en est pas distinguée. Sa
durée est lue par le `MetadataReader` de `phil/audio`, que `phil/audio-bundle` enregistre avec ffprobe ; sans lui, ou
quand il ne sait pas la lire, donnez la durée en millisecondes :

```php
$audio->keep($episode->id, $path, duration: 2_712_000);
```

`EpisodeAudio::link()` nomme un fichier gardé ailleurs, avec sa taille et sa durée. Le fil donne quand même l'adresse de
votre site, qui compte le téléchargement, puis redirige. Quiconque a l'adresse de ce fichier peut l'écouter : un épisode
réservé aux abonnés le refuse donc.

Les fichiers sont lus d'un chemin local et envoyés par PHP. Derrière nginx ou Apache, laissez le serveur les envoyer,
avec `BinaryFileResponse::trustXSendfileTypeHeader()` et l'en-tête `X-Sendfile-Type`.

## Les chapitres et les transcriptions

```php
use Phil\PodcastBundle\Application\EpisodeTexts;
use Phil\TimedText\ChapterFormat;
use Phil\TimedText\TranscriptFormat;

$texts->saveTranscript($episode->id, 'en-CA', $webVtt, TranscriptFormat::WebVtt);
$texts->saveChapters($episode->id, $json, ChapterFormat::Json);
```

Une transcription entre en WebVTT, en SRT, en JSON de Podcasting 2.0 ou en HTML, une par langue, 4 Mio au plus ; elle
est offerte en WebVTT, en SRT et en JSON ; les noms des voix, quand elle en a, sont dans le WebVTT et le JSON. Les
styles et les commentaires d'un fichier WebVTT sont laissés de côté. Les chapitres entrent en JSON de Podcasting 2.0 ou
en WebVTT, 1000 au plus.

Les deux suivent leur épisode : ce que contient un brouillon, un épisode à venir ou un épisode réservé aux abonnés n'est
jamais servi à qui ne peut pas l'écouter.

## Les pages

La page d'un balado énumère ses épisodes, du plus récent au plus ancien, ou dans l'ordre de parution s'il est
`ShowType::Serial`. La page d'un épisode a le lecteur du navigateur, les notes, les personnes, les chapitres en liens
vers le moment de l'audio, et le texte de la transcription dans la langue du balado. Elles fonctionnent sans JavaScript.

## Un refus

Une valeur refusée lève `InputRefused`. Son `refusal` a une traduction dans le domaine `phil_podcast` :

```php
use Phil\PodcastBundle\Domain\Exception\InputRefused;

try {
    $episodes->publish($id);
} catch (InputRefused $refused) {
    $message = $translator->trans($refused->refusal->translationKey(), $refused->parameters, 'phil_podcast');
}
```
