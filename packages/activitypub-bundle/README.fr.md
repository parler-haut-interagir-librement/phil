<!-- phil-dev source-sha256=d0ce980bcc7e351a9850a07e20e0a91e44de177fbd3da37830120cb8921889f8 -->
# phil/activitypub-bundle

[![OpenSSF
Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/activitypub-bundle/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/activitypub-bundle)

**Fédération complète au Fediverse : un acteur par membre (sur adhésion), groupe, section ou étiquette, WebFinger,
boîte d'envoi signée, abonnés, réponses distantes, modération des entrants et bouton de partage, visant la
compatibilité avec Lemmy et Mbin.**

phil/activitypub-bundle est un bundle Symfony, écrit d'après la recommandation ActivityPub du W3C et d'après ce que
Mastodon, Lemmy et Mbin acceptent vraiment, sans bibliothèque ni service hébergé entre le site et les autres serveurs.

**Aucun serveur du Fediverse n'a encore été essayé.** Les essais vont jusqu'à deux applications qui se suivent et se
répondent sur une même machine.

L'application dit quels **acteurs** le site a — ses membres qui ont activé la fédération (elle est désactivée par
défaut), ses groupes, sections et étiquettes — par son propre service `LocalActors`. Un autre serveur trouve un acteur
par **WebFinger** (`nom@hôte`), lit son **document**, et s'y abonne en postant un `Follow` à sa **boîte de
réception**. Toute requête à une boîte de réception doit porter une **signature HTTP** — selon la RFC 9421, ou selon
l'ancien draft-cavage qu'une partie du Fediverse envoie encore — que le bundle vérifie avec la clé de l'acteur, lue
par `phil/safe-http` ; l'acteur de l'activité doit être celui qui a signé, et une requête reçue deux fois est refusée.
Le site **bloque** des serveurs entiers, ou nomme les seuls avec lesquels il fédère, avant toute requête vers eux.

Un `Follow` est gardé et reçoit un `Accept` en réponse ; son `Undo` retire l'abonné. Toute autre activité — une
réponse, un « j'aime », un partage, un signalement — est remise aux écouteurs de `ActivityReceived`, qui la modèrent et
la gardent, ou l'écartent. La **boîte d'envoi** livre une activité du site à ses abonnés, une fois par serveur qui a
une boîte de réception partagée, chaque livraison **signée** avec la clé de son acteur : selon la RFC 9421 d'abord, puis
selon l'ancien brouillon quand le serveur la refuse.

## État

| Partie | État |
|---|---|
| `PhilActivitypubBundle` et sa configuration `phil_activitypub` | Implémenté et testé |
| Le vocabulaire : adresses, identifiants, acteurs, acteurs distants, activités, clés, lus strictement | Implémenté, testé et fuzzé |
| WebFinger et les documents des acteurs | Implémenté et testé |
| Les signatures HTTP selon la RFC 9421, avec `Content-Digest`, et selon draft-cavage : signées et vérifiées, rejeux refusés | Implémenté, testé et fuzzé |
| La boîte de réception et la boîte partagée : abonnements, leur retrait, les autres activités remises à `ActivityReceived` | Implémenté et testé |
| La boîte d'envoi, ses livraisons signées, la politique des serveurs | Implémenté et testé |
| Les abonnés en mémoire ; le stockage propre à l'application par son service | Implémenté et testé |
| Les clés expirées et révoquées refusées, les clés publiées à part, la lecture signée des autres serveurs | Implémenté et testé |
| Le stockage dans Doctrine DBAL, sur SQLite, MySQL, MariaDB et PostgreSQL | Implémenté et testé |
| La livraison par Messenger : essais espacés, serveurs morts laissés en paix | Implémenté et testé |
| Les abonnés approuvés à la main, les acteurs des autres serveurs trouvés et suivis | Implémenté et testé |
| `Publisher`, les collections d'envoi et d'abonnés, les réponses reçues, les pages annoncées | Implémenté et testé |
| Les groupes qui annoncent pour Lemmy et Mbin, les votes au choix du site, la rotation des clés | Implémenté et testé |
| La page de partage et son bouton, dessinés avec le kit UX de PHIL, en anglais et en français | Implémenté et testé |
| La recette Flex : le bundle, ses routes et sa configuration | Implémenté et testé |
| Les preuves FEP-8b32, la lecture d'un objet par son adresse | Prévu après la 1.0 |

## Documentation

| Document | Contenu |
|---|---|
| [Installation](doc/fr/installation.md) | Les prérequis et l'installation. |
| [Configuration](doc/fr/configuration.md) | Chaque option, avec un exemple. |
| [Fédération](doc/fr/federation.md) | WebFinger, les signatures, la boîte de réception et la boîte d'envoi, pas à pas. |
| [Publier et suivre](doc/fr/publishing.md) | Les textes, les réponses, les abonnements, les groupes, les votes, les clés, les pages, la page de partage. |
| [Modèle de menaces](doc/fr/threat-model.md) | Ce que le bundle protège, de qui, et ce qu'il laisse à l'application. |
| [Points d'extension](doc/fr/extension-points.md) | Les services à remplacer, l'événement à écouter, et quand c'est stable. |
| [Tests](doc/fr/testing.md) | Les tests du bundle, sur de vraies bases aussi, et ses cibles de fuzzing. |
| [Référence](doc/fr/reference.md) | Chaque classe et chaque service du bundle. |

## Démarrage rapide

```php
// config/bundles.php
Phil\ActivitypubBundle\PhilActivitypubBundle::class => ['all' => true],
Phil\UxKitBundle\PhilUxKitBundle::class => ['all' => true],
```

```yaml
# config/packages/phil_activitypub.yaml
phil_activitypub:
    hosts: [example.com]
    local_actors: App\Federation\Actors
```

```yaml
# config/routes/phil_activitypub.yaml
phil_activitypub:
    resource: '@PhilActivitypubBundle/config/routes.php'
```

## Prérequis

PHP 8.5 ou une version plus récente, avec les extensions `mbstring`, `openssl`, `sodium` et `uri`, Symfony 8.2 ou une
version plus récente et Doctrine ORM 3.8 ou une version plus récente.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir
[LICENSE](LICENSE).
