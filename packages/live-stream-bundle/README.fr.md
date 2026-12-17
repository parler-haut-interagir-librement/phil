<!-- phil-dev source-sha256=a489e4338242efe66f81446a8561bcc05674156f2f695ea94c7996cd1c24643e -->
# phil/live-stream-bundle

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/live-stream-bundle/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/live-stream-bundle)

**Diffusions en direct dans Symfony : annoncées, intégrées derrière une façade qui ne charge rien avant que la
personne le demande, archivées avec leurs trous et leurs sous-titres, et les questions semblables de leur scène
placées côte à côte.**

phil/live-stream-bundle est un bundle Symfony.

Une diffusion est annoncée sur la page de son événement pour une heure, passe en direct, se termine et devient une
rediffusion. La page suit d'elle-même : une tâche planifiée demande à la plateforme si la chaîne est en ondes,
enregistre la réponse et distribue `StreamWentLive` ou `StreamEnded`, pour que l'application annonce la diffusion à
ses abonnés. Une diffusion qui commence en retard reste annoncée jusqu'à ce qu'elle soit vraiment en ondes. Owncast,
auto-hébergé, est la première plateforme interrogée ; YouTube, Twitch et une liste de lecture HLS que sert le site sont
intégrés ou liés.

En direct, un lecteur tiers est une façade : l'affiche que sert le site, un lien vers la plateforme et un bouton. Rien
de la plateforme ne se charge avant que le bouton soit pressé ; YouTube joue alors depuis son domaine qui n'écrit aucun
témoin. Sans JavaScript, le lien mène à la plateforme. La page porte aussi le `VideoObject` schema.org d'une diffusion
en direct.

L'enregistrement se lit dans sa liste de lecture HLS : les parties déclarées manquantes (`EXT-X-GAP`) s'affichent comme
des interruptions, deux segments manquants de suite comme une seule, avec l'endroit d'où reprendre ; et puisqu'une
partie manquante garde sa durée, une question posée 13 minutes après le début mène à la 13e minute de la rediffusion.
Les sous-titres sont découpés en segments WebVTT d'un rendu de sous-titres HLS, une réplique qui chevauche une frontière
répétée dans chaque segment où elle s'affiche, pour qu'une personne qui arrive en cours de route lise la réplique en
train d'être dite.

Les questions de la scène sont placées côte à côte quand elles emploient presque les mêmes mots, telles qu'elles ont
été écrites, pour que la modératrice y réponde ensemble ou les garde séparées : les mêmes mots dans un autre ordre
peuvent demander autre chose.

## État

| Partie | État |
|---|---|
| `LiveStream` : annoncée, en direct, terminée, rediffusion ; `StreamWentLive` et `StreamEnded` | Implémenté et testé |
| `Channel` : Owncast, YouTube, Twitch et HLS, leurs liens et leurs lecteurs, en HTTPS seulement | Implémenté et testé |
| `StatusRefresher` et `OwncastStatus` : la phase suivie d'après la réponse de la plateforme | Implémenté et testé |
| `FacadeHtml`, `FacadeWording` et le contrôleur Stimulus `facade` : le bloc de chaque phase, le lecteur sur demande | Implémenté et testé, le contrôleur sous Node |
| `LiveStreamJsonLd` : le `VideoObject` schema.org et son `BroadcastEvent` | Implémenté et testé |
| `MediaPlaylistReader` et `Recording` : la chronologie d'un enregistrement, ses trous, la place d'un instant | Implémenté, testé et fuzzé |
| `CaptionSegmenter` : les segments WebVTT et la liste de lecture d'un rendu de sous-titres | Implémenté et testé |
| `QuestionBoard` et `SimilarQuestions` : les questions semblables proposées par paires, répondues ensemble ou gardées séparées | Implémenté et testé |
| L'état de YouTube et de Twitch | Pas fait ici : leurs API demandent les clés de l'application, un adaptateur de `LiveStatus` |
| Servir la vidéo | Pas fait ici : une plateforme, ou `phil/video-bundle` pour un flux HLS que sert le site |

## Documentation

| Document | Contenu |
|---|---|
| [Installation](doc/fr/installation.md) | Les prérequis, l'activation du bundle, les services qu'il demande, le contrôleur Stimulus. |
| [Configuration](doc/fr/configuration.md) | Chaque clé de `phil_live_stream`. |
| [Les diffusions et leur page](doc/fr/streams.md) | Les chaînes, les phases, la vérification de l'état et ses événements, la façade, le JSON-LD. |
| [Rediffusions et sous-titres](doc/fr/replays.md) | La chronologie d'un enregistrement, ses trous, les liens vers un moment, le rendu de sous-titres. |
| [Les questions de la scène](doc/fr/questions.md) | Le tableau, les questions semblables, les décisions de la modératrice. |
| [Points d'extension](doc/fr/extension-points.md) | Le port, les événements, les mots et le contrôleur. |
| [Tests](doc/fr/testing.md) | Les tests, la cible de fuzz, le contrôleur sous Node. |
| [Référence](doc/fr/reference.md) | Chaque type public, avec son rôle. |

## Démarrage rapide

```php
use Phil\LiveStreamBundle\Domain\Model\LiveStream;
use Phil\LiveStreamBundle\Domain\ValueObject\Channel;
use Phil\Url\Url;

$stream = new LiveStream('session-12', 'The ruins of Arrakeen', Channel::owncast(Url::fromString('https://live.example.com')),
    new DateTimeImmutable('2026-12-12T19:00:00-05:00'), poster: Url::fromString('https://example.com/session-12.jpg'));

$phase = $statusRefresher->refresh($stream);          // every minute around the start, from a scheduled task
$html = $facadeHtml->render($stream, 'example.com');  // the block of the event page
```

## Prérequis

PHP 8.5 ou une version plus récente, avec intl et mbstring ; Symfony 8.2 ou une version plus récente. La
vérification de l'état emploie le client HTTP et l'horloge de FrameworkBundle.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).
