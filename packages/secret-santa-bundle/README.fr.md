<!-- phil-dev source-sha256=e514a4fb5b2e90c618a501d674d901dee383d37a84df60a3fbe53f752298d0df -->
# Secret Santa bundle

**Le Père Noël secret dans Symfony : des échanges de cadeaux scellés au repos, l'adresse montrée au seul donneur, et un
organisateur qui ne voit jamais les paires.**

Le bundle inscrit le service `GiftExchanges`, qui mène les tirages de
[phil/secret-santa](https://github.com/parler-haut-interagir-librement/secret-santa) de sorte que chacun n'apprenne que
sa propre part. Un donneur lit son receveur, lui pose des questions sans être nommé, et lit son adresse quand l'échange
se fait par la poste et que le moment est venu. Un receveur lit les questions qu'on lui pose et y répond.
L'organisateur ouvre l'échange, le tire et suit qui doit encore donner une adresse ; le tirage ne lui revient jamais.
Le tirage, les adresses, les questions et les réponses sont scellés avec un secret de l'application avant d'atteindre
le magasin, et aucune colonne ne garde une paire en clair.

## État

| Partie | État |
|---|---|
| `PhilSecretSantaBundle` et sa configuration `phil_secret_santa` | Implémenté et testé |
| `GiftExchanges` : échanges, tirages, receveurs, vue de l'organisateur | Implémenté et testé |
| Questions anonymes au receveur et leurs réponses | Implémenté et testé |
| Adresse montrée au seul donneur, à partir du moment choisi par l'organisateur | Implémenté et testé |
| Retrait d'une adresse, export et effacement par phil/privacy-bundle | Implémenté et testé |
| Magasin Doctrine DBAL et ses tables dans le schéma de l'ORM, scellement au repos | Implémenté et testé |
| Désistements et arrivées après le tirage, plafond de prix, listes de souhaits, pages | Prévu |

## Documentation

| Document | Ce qu'il couvre |
|---|---|
| [Installation](doc/fr/installation.md) | Prérequis, installation et tables. |
| [Configuration](doc/fr/configuration.md) | Chaque option, avec un exemple. |
| [Vie privée](doc/fr/privacy.md) | Qui lit quoi, chaque refus, et ce que protège le scellement. |
| [Points d'extension](doc/fr/extension-points.md) | Les services à remplacer, et quand ils sont stables. |
| [Tests](doc/fr/testing.md) | Les tests du bundle. |
| [Référence](doc/fr/reference.md) | Chaque classe et chaque service du bundle. |

## Démarrage rapide

```php
// config/bundles.php
Phil\SecretSantaBundle\PhilSecretSantaBundle::class => ['all' => true],
```

```yaml
# config/packages/phil_secret_santa.yaml
phil_secret_santa:
    secret: '%env(SECRET_SANTA_SECRET)%'
```

```php
$exchanges->open('bureau-2026', $organizer, $participants, Delivery::ByPost, new DateTimeImmutable('2026-12-10'));
$exchanges->draw('bureau-2026', $organizer);

$receiver = $exchanges->receiverOf('bureau-2026', $me);
$exchanges->ask('bureau-2026', $me, 'Quelle taille portes-tu ?');
```

## Prérequis

PHP 8.5 ou plus récent avec ext-sodium et ext-mbstring, Symfony 8.2 ou plus récent et Doctrine DBAL 4.6 ou plus récent.

## Contribuer

Les contributions sont les bienvenues dans le monodépôt PHIL : lisez le [guide de contribution](CONTRIBUTING.fr.md) et
le [code de conduite](CODE_OF_CONDUCT.fr.md). Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.fr.md), jamais dans une issue publique.

## Licence

MIT, © Philippe Gamache, faisant affaire sous le nom Le Gnome Archiviste ; un projet Parler Haut Interagir Librement. Voir [LICENSE](LICENSE).
