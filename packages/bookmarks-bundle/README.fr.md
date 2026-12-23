<!-- phil-dev source-sha256=ffa909d253a826f02e2771e507f848a94eecb77321f9a64b7d40c68c3caa8c85 -->
# phil/bookmarks-bundle

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/bookmarks-bundle/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/bookmarks-bundle)

**Laissez vos membres garder ce à quoi ils veulent revenir, dans Symfony : signets privés, listes partagées par lien
secret, notes, rappels, fichiers de signets du navigateur.**

phil/bookmarks-bundle donne à une application Symfony le « garder pour plus tard » d'une plateforme d'apprentissage ou
d'une communauté : un membre met en signet une leçon, un fil de forum, une page de wiki, une question — toute cible que
l'application nomme par un type et un identifiant — et la retrouve. Un signet est privé : aucun autre membre ne le voit,
et rien ne compte en public les signets d'une cible. Un membre garde un signet par cible, avec pour libellé le titre
qu'avait la cible et une note à lui ; il le range dans une de ses listes nommées, et fixe une date pour qu'on le lui
rappelle. Une liste peut être partagée par un lien secret, qui montre son nom et ses signets, jamais son membre ni ses
notes. Quand une cible est renommée ou retirée, l'application le dit, et le signet garde sa place et dit « contenu
retiré » au lieu de disparaître.

Il sert à toute application Symfony dont les membres lisent des choses auxquelles ils veulent revenir : les leçons d'un
cours, les fils d'un forum, les pages d'un wiki, les questions d'un site de questions et réponses. Le bundle ne lit
jamais les cibles : l'application dit qui peut mettre une cible en signet et qui peut la voir dans une liste partagée,
par une seule politique. Il garde les signets dans Doctrine, vérifie chaque valeur là où elle entre, borne chaque liste
et envoie des événements qui ne portent que des identifiants.

C'est un bundle Symfony sur Doctrine ORM. Les rappels sont envoyés par lots bornés par la commande
`phil:bookmarks:remind`, et chacun devient un événement que l'application change en notification. Les membres sont des
identifiants stables, jamais des adresses courriel ; l'export des signets d'un membre répond à une demande d'accès, et
leur effacement à une demande d'effacement.

## État

| Partie | État |
|---|---|
| `Bookmarks` : ajouter une fois par cible, retirer, basculer, trouver parmi les cibles d'une page, lister, annoter, ranger, rappeler | Implémenté et testé |
| `BookmarkLists` : listes nommées uniques sans égard à la casse, supprimées en gardant leurs signets, partagées par lien secret | Implémenté et testé |
| `Reminders` et `phil:bookmarks:remind` : les rappels dus, envoyés par lots bornés | Implémenté et testé |
| `BookmarkMaintenance` : cibles retirées ou renommées, export et effacement d'un membre, raccordés aux demandes de `phil/privacy-bundle` par `BookmarksPrivacy` | Implémenté et testé |
| `DoctrineBookmarkRepository`, `InMemoryBookmarkRepository` | Implémenté et testé, sur SQLite |
| `BookmarkFiles` : aperçu, import et export des fichiers de signets Netscape des navigateurs, notes sur plusieurs lignes, dossiers en listes, chaque signet privé | Implémenté, testé et fuzzé |
| Gabarits Twig des signets, d'une liste partagée, de l'import, de l'export et du bouton, en anglais et en français | Implémenté et testé |
| Contrôleur Stimulus du bouton, contrôleurs d'exemple | Pas encore dans le bundle : le bouton fonctionne sans JavaScript, et l'application écrit ses contrôleurs |

## Documentation

| Document | Contenu |
|---|---|
| [Installation](doc/fr/installation.md) | Les prérequis, l'activation du bundle, les tables. |
| [Configuration](doc/fr/configuration.md) | Chaque option, avec un exemple. |
| [Signets et listes](doc/fr/bookmarks-and-lists.md) | Les cibles, l'ajout, le bouton, les notes, les listes, le partage par lien secret. |
| [Rappels et vie privée](doc/fr/reminders-and-privacy.md) | Les rappels datés, les cibles retirées et renommées, l'export et l'effacement. |
| [Fichiers de signets](doc/fr/bookmark-files.md) | L'import et l'export des fichiers Netscape des navigateurs : l'aperçu, les dossiers, les notes, la vie privée. |
| [Gabarits](doc/fr/templates.md) | Les gabarits Twig des signets, d'une liste partagée, de l'import, de l'export et du bouton, leurs variables et leurs blocs. |
| [Points d'extension](doc/fr/extension-points.md) | La politique, les événements, et ce que l'application remplace. |
| [Tests](doc/fr/testing.md) | Les tests du bundle et son banc d'essai. |
| [Référence](doc/fr/reference.md) | Chaque classe et chaque service du bundle. |

## Démarrage rapide

```php
// config/bundles.php
Phil\BookmarksBundle\PhilBookmarksBundle::class => ['all' => true],
```

```yaml
# config/packages/phil_bookmarks.yaml
phil_bookmarks:
    policy: App\Bookmarks\CoursePolicy
    target_types: [lesson, forum.thread, wiki.page]
```

```php
$bookmark = $bookmarks->toggle($memberId, new Target('lesson', '42'), 'Linear algebra');
$kept = $bookmarks->among($memberId, $targetsOfThePage); // by "type:id", for the buttons
$bookmarks->remind($memberId, $bookmark->id(), new DateTimeImmutable('+1 week'));
```

## Prérequis

PHP 8.5 ou une version plus récente avec l'extension sodium, Symfony 8.2 ou une version plus récente et Doctrine ORM 3.8
ou une version plus récente.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).
