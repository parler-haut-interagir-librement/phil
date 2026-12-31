<!-- phil-dev source-sha256=4531915780d59b805d922b502d1b5872abba97ff8ac2068c14fd08668e5dcb24 -->
# Déménager un balado

Un balado change d'hébergeur sans perdre personne quand chaque épisode garde son `guid` : les applications reconnaissent
un épisode par lui, et prennent pour un nouveau celui dont le `guid` a changé. Les deux déménagements ci-dessous suivent
[ce que demande Apple Podcasts](https://podcasters.apple.com/support/3965-how-to-change-hosting-providers), lu le
24 décembre 2026.

## D'un autre hébergeur vers votre site

N'importez qu'un balado que vous avez le droit de publier : le bundle ne peut pas savoir à qui il est.

```sh
php bin/console phil:podcast:import https://old.example.com/feed.xml dice-and-tales --dry-run
php bin/console phil:podcast:import https://old.example.com/feed.xml dice-and-tales
```

Le deuxième argument est le slug du balado ici. La commande lit le fil, crée le balado, ajoute ses épisodes, puis copie
leur audio, leurs transcriptions et leurs chapitres. Relancez-la après une interruption, ou pour prendre les épisodes
publiés là-bas depuis : ce qui est déjà ici reste tel quel, et un épisode que vous avez supprimé ici revient tant que le
fil de là-bas le contient. Avec `--link-only`, les fichiers restent chez l'autre hébergeur, et les épisodes cessent de
jouer quand il ferme.

| Gardé du fil | Comment |
|---|---|
| `guid` | À la lettre ; l'adresse de l'audio quand un élément n'en a pas, comme le font les applications |
| `podcast:guid` | Tel quel ; sans lui, tiré de l'adresse de l'ancien fil |
| `pubDate`, `itunes:season`, `itunes:episode`, `itunes:episodeType` | Tels quels |
| `description` | En texte simple, l'adresse d'un lien après ses mots, coupée aux limites du bundle |
| `content:encoded` | Dans les [notes riches](episodes.md#les-notes-riches), assaini ; au-delà de 100 000 caractères, seul le texte simple est gardé |
| `podcast:transcript` | Une par langue, dans le format qui en garde le plus, avec son `rel="captions"` |

Ensuite :

1. Regardez le balado ici. Les pochettes sont encore des adresses chez l'ancien hébergeur, et le `link` du balado peut
   être son ancienne page : changez-les avec `Podcasts::update()` et `Episodes::update()`.
2. Demandez à l'ancien hébergeur une redirection permanente, une `301`, de son fil vers celui d'ici.
3. Gardez l'ancien hébergeur ouvert
   [au moins quatre semaines](https://podcasters.apple.com/support/837-change-the-rss-feed-url).

Le fil d'ici porte `itunes:new-feed-url` avec sa propre adresse, ce qui annonce le déménagement à Apple Podcasts.

Ce qui n'est pas importé :

- Un fil dont `podcast:locked` vaut `yes` : son hébergeur demande aux autres de le refuser. Déverrouillez-le d'abord
  là-bas.
- Un épisode sans durée dans le fil, ou dont l'audio n'est ni du MP3 ni de l'AAC en MPEG-4. La commande nomme chacun
  avec sa raison, et finit par une erreur.
- Un fichier audio plus gros que `audio.max_bytes`, ou que 8 Mio chez un hébergeur qui n'envoie pas un fichier par
  parties. L'épisode est importé, son audio encore là-bas : donnez-lui le fichier avec `EpisodeAudio::keep()`.
- Une transcription dont la langue n'est pas un code de langue, comme `fr_CA`. Sans langue, elle est dans celle du balado.

Le fil ne dit pas combien de fois un épisode a été téléchargé : `Downloads::carryOver()` reprend
[ce que l'ancien hébergeur a compté](downloads.md#ce-quun-autre-hébergeur-a-compté).

Chaque épisode arrive destiné à tous, et aucun `EpisodePublished` n'est émis. Les adresses sont lues par
`phil/safe-http`, qui refuse celles d'un réseau privé.

### De votre propre code

`PodcastImport` fait la même chose étape par étape, pour une page de l'application ou pour un message par épisode :

```php
use Phil\PodcastBundle\Application\Import\PodcastImport;

$feed = $import->read('https://old.example.com/feed.xml');
$podcast = $import->create('dice-and-tales', $feed);

foreach ($feed->items as $item) {
    $imported = $import->add($podcast->id, $item);
    $import->copy($imported->episode->id, $item);
}
```

`create()` accepte un `ShowDetails` en troisième argument, pour un fil à qui il manque une pochette ou une catégorie :
`$feed->details` est alors nul. Chaque étape lève `InputRefused` quand elle ne peut pas se faire.

## De votre site vers un autre hébergeur

1. Déverrouillez le fil : `locked: false` dans le `ShowDetails` donné à `Podcasts::update()`.
2. Importez le balado chez le nouvel hébergeur, et vérifiez que chaque épisode y a le même `guid`.
3. Envoyez-y l'auditoire :

```php
$podcasts->moveTo($podcast->id, 'https://new.example.com/dice-and-tales.xml');
```

Le fil public répond alors par une `301` vers cette adresse, et les pages la donnent. Les pages, l'audio et les fils
privés restent ouverts ici : supprimez le balado une fois que son auditoire a suivi, après quatre semaines au moins. Le
nouvel hébergeur met `itunes:new-feed-url` dans son propre fil.

`moveBack()` sert de nouveau le fil ici ; les applications qui ont suivi la redirection peuvent garder l'autre adresse.
