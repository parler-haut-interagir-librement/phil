<!-- phil-dev source-sha256=5890c61646c5fc21b4680dbd6e6c21bbbdb99e9d43cfe92c497e9027fb3841c5 -->
# phil/speakers-bundle

**Les présentateurs de vos événements dans Symfony, sans compte : un profil pour tous les événements, disponibilités,
espace personnel, diapositives, rétroaction et messages.**

phil/speakers-bundle est un bundle Symfony pour les personnes qui présentent à un événement. L'organisation les gère,
avec ou sans compte : une personne est un seul profil, gardé d'un événement à l'autre, avec une biographie qui peut
différer à un seul événement.

Chaque personne reçoit un **lien personnel** vers son propre espace, sans mot de passe. Elle y change son profil, dit
quand elle est disponible, modifie le titre et la description de ses conférences, ajoute ses diapositives, lit ce que
les participants ont pensé et leur écrit. Le bundle trouve les moments où **toutes les personnes d'une conférence** sont
disponibles, leurs autres conférences enlevées, et énumère les conférences placées à un moment qui ne convient pas à
quelqu'un.

Les pages marchent sans JavaScript, en anglais et en français, sur la mise en page et les recettes de
`phil/ux-kit-bundle`. Tout ce qu'écrit une personne qui présente ou qui participe est du texte simple, échappé par
Twig : aucun gabarit du bundle n'emploie `|raw`.

## État

| Partie | État |
|---|---|
| Présentateurs sans compte, un profil pour tous les événements, une biographie pour un seul | Fait et testé |
| Disponibilités dans le fuseau de l'événement, moments communs, conflits d'horaire | Fait et testé |
| Liens personnels sur `phil/access-links`, envoyés par courriel | Fait et testé |
| L'espace : profil, disponibilités, conférences, diapositives, rétroaction, inscrits, note de la salle | Fait et testé |
| Diapositives par adresse ou par fichier : PDF, PowerPoint, OpenDocument | Fait et testé |
| Lien perdu redemandé par la personne, sans dire si l'adresse est connue | Fait et testé |
| Limites de débit des formulaires publics, toujours actives et réglables | Fait et testé |
| La recette Flex : le bundle, sa configuration pour un seul serveur, ses routes, ses clés | Fait et testé |
| Rétroaction de 1 à 5 avec commentaire, anonyme sauf si elle est signée | Fait et testé |
| Messages aux inscrits, un courriel chacun | Fait et testé |
| Page publique avec les conférences de tous les événements | Fait et testé |
| Export et effacement avec `phil/privacy-bundle` | Fait et testé |
| Le profil public d'un membre, par `phil/profiles-bundle` | Fait et testé |
| Une photo | Pas écrit |

## Documentation

| Document | Contenu |
|---|---|
| [Installation](doc/fr/installation.md) | Les prérequis, l'installation, les tables et les routes. |
| [Configuration](doc/fr/configuration.md) | Chaque option, avec un exemple. |
| [Présentateurs](doc/fr/speakers.md) | Profils, événements, conférences, disponibilités, page publique. |
| [L'espace personnel](doc/fr/space.md) | Les liens, ce qui se change et jusqu'à quand, diapositives, messages. |
| [Rétroaction](doc/fr/feedback.md) | Qui la donne, quand, et ce qui reste anonyme. |
| [Points d'extension](doc/fr/extension-points.md) | Les ports, les événements, les gabarits. |
| [Tests](doc/fr/testing.md) | Ce que couvrent les tests, et les serveurs qu'ils lisent. |
| [Référence](doc/fr/reference.md) | Chaque classe et chaque service du bundle. |

## Démarrage rapide

```php
// config/bundles.php
Phil\SpeakersBundle\PhilSpeakersBundle::class => ['all' => true],
```

```yaml
# config/packages/phil_speakers.yaml
phil_speakers:
    links:
        keys: ['%env(SPEAKERS_LINK_KEY)%']
        page: 'https://example.org/speakers/space'
    feedback:
        key: '%env(SPEAKERS_FEEDBACK_KEY)%'
```

```php
use Phil\SpeakersBundle\Application\SpeakerEvents;
use Phil\SpeakersBundle\Application\SpeakerLinks;
use Phil\SpeakersBundle\Application\Speakers;
use Phil\SpeakersBundle\Application\Talks;
use Phil\SpeakersBundle\Domain\ValueObject\SpeakerProfile;

$zone = new DateTimeZone('America/Toronto');
$events->save('spring-2027', 'Spring Days 2027', 'America/Toronto', new DateTimeImmutable('2027-04-10 09:00', $zone), new DateTimeImmutable('2027-04-11 18:00', $zone));

$ana = $speakers->reuseOrCreate(new SpeakerProfile('Ana Lopes', 'she/her'), 'ana@example.org');
$events->invite('spring-2027', $ana->id);
$talk = $talks->create('spring-2027', 'Maps drawn by hand', speakers: [$ana->id]);

$links->send('spring-2027', $ana->id); // a mail with her personal link
```

## Prérequis

PHP 8.5 ou une version plus récente avec `ext-mbstring` et `ext-zip`, Symfony 8.2 ou une version plus récente, et
Doctrine ORM 3.8 ou une version plus récente.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).
