<!-- phil-dev source-sha256=78b0101ca90e6e5ab5752e8143895ebe77bf0d6fb9a611cc2e67c9aafa4494de -->
# phil/press-kit-bundle

**Une trousse de presse pour une application Symfony : fiche, logos, photos, biographies et communiqués sous embargo, sur une page et dans une archive ZIP.**

phil/press-kit-bundle donne à un jeu, un livre, un événement ou un organisme la page qu'un journaliste cherche : la
fiche, une description et son historique, les caractéristiques, les logos pour chaque fond avec leurs règles
d'usage, des photos, les biographies de l'équipe, les communiqués, ce qu'en dit la presse, les prix, des liens et
les relations de presse. Sa structure est celle que presskit() a rendue courante, réécrite pour Symfony.

Une trousse est gardée dans une table Doctrine DBAL, ajoutée au schéma que l'ORM génère, et trouvée par sa clé, le
dernier segment de son adresse. Elle n'est montrée qu'une fois publiée, et chaque communiqué attend son embargo :
avant son instant, il n'est ni montré, ni listé, ni mis dans l'archive. L'archive contient toute la trousse dans un
fichier ZIP — `press-kit.md`, chaque communiqué, les logos nommés selon leur fond, les photos et les portraits —,
refusée plutôt que tronquée au-delà de la taille que l'application permet.

Les logos, les photos et les portraits sont des médias de `phil/media-bundle` : la trousse les nomme par leur
identifiant, et leur crédit et leur licence, lus sur le média, sont écrits près de chaque fichier sur la page et dans
l'archive. Ils sont servis comme
le public les reçoit, une image dépouillée de ses métadonnées, seulement quand une trousse publiée les nomme. L'adresse
d'une image matricielle l'affiche dans le navigateur ; un SVG ou tout autre fichier est téléchargé, sous une politique qui
n'exécute rien.

Il s'adresse à un site qui répond à la presse sans service tiers. Le bundle ne compte aucun téléchargement et ne
nomme aucun journaliste ; lire un communiqué avant son embargo est le choix de l'application, par un lien à elle,
comme ceux de `phil/share-links`.

## État

| Partie | État |
|---|---|
| `PressKit` et ses parties : `Fact`, `Logo`, `Photo`, `Biography`, `PressRelease`, `Quote`, `Link` | Implémenté et testé |
| `PressKits` : une trousse une fois publiée, un communiqué une fois l'embargo passé, l'effacement d'une personne | Implémenté et testé |
| `PressKitArchive` et `PressKitText` : l'archive ZIP et son Markdown | Implémenté et testé |
| `DbalPressKitStore`, `PressKitTables`, `PressKitSchemaListener`, `InMemoryPressKitStore` | Implémenté et testé |
| `MediaLibraryKitFiles` : les fichiers de `phil/media-bundle` | Implémenté et testé |
| `PressKitController` et `config/routes.php` : la page, l'archive, les fichiers | Implémenté et testé |
| Les gabarits `@PhilPressKit/page.html.twig` et `kit.html.twig`, le domaine `phil_press_kit` en anglais et en français | Implémenté et testé |
| `NewsArticles` : les communiqués montrés comme `NewsArticle` de schema.org, en JSON-LD | Implémenté et testé |
| La recette Flex | Implémenté et testé |
| Des formulaires pour modifier une trousse, un tableau de bord des trousses | Pas prévu dans ce paquet : l'application écrit les trousses par `PressKitStore` |

## Documentation

| Document | Ce qu'il couvre |
|---|---|
| [Installation](doc/fr/installation.md) | Prérequis, enregistrement, la table, les routes. |
| [Configuration](doc/fr/configuration.md) | Chaque option, avec un exemple. |
| [Trousses de presse](doc/fr/press-kits.md) | Une trousse et ses parties, publication et embargo, l'archive, les pages publiques, l'effacement d'une personne. |
| [Points d'extension](doc/fr/extension-points.md) | Les services à remplacer, et quand ils sont stables. |
| [Tests](doc/fr/testing.md) | Les tests du bundle, sa cible de fuzz, et les serveurs que lisent ses tests d'intégration. |
| [Référence](doc/fr/reference.md) | Chaque classe et service du bundle. |

## Démarrage rapide

```php
// config/bundles.php
Phil\PressKitBundle\PhilPressKitBundle::class => ['all' => true],
```

```yaml
# config/packages/phil_press_kit.yaml
phil_press_kit: ~

# config/routes/phil_press_kit.yaml
phil_press_kit:
    resource: '@PhilPressKitBundle/config/routes.php'
    prefix: /press
```

```php
use Phil\PressKitBundle\Domain\Contract\PressKitStore;
use Phil\PressKitBundle\Domain\Fact;
use Phil\PressKitBundle\Domain\PressKit;

$store->save(new PressKit('lantern', 'Lantern', published: true, facts: [new Fact('Developer', 'Le Gnome Archiviste')]));
// GET /press/lantern, GET /press/lantern/press-kit.zip
```

## Prérequis

PHP 8.5 ou une version plus récente avec les extensions `zip` et `mbstring`, Symfony 8.2 ou une version plus récente,
Doctrine DBAL 4.6, Twig 3 et `phil/media-bundle` 0.8 ou 0.9.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).
