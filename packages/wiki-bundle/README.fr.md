<!-- phil-dev source-sha256=fbd00b548528b013de1e1f2af2b756b70ebba4e7b3fc81feece44e48bfd2d554 -->
# phil/wiki-bundle

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/wiki-bundle/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/wiki-bundle)

**Faire écrire une communauté ensemble : révisions comparées mot à mot, liens [[ ]], rétroliens, catégories, arbre
libre, protection des pages, pages Twig.**

phil/wiki-bundle donne un wiki à une application Symfony. Les membres créent des pages dans un wiki que l'application
nomme — un cours, un groupe, un espace — et chaque enregistrement garde la page entière comme une nouvelle révision.
Deux révisions se comparent bloc par bloc, puis mot à mot, par `phil/text-diff`. Une modification nomme la révision
sur laquelle elle a été faite : quand quelqu'un a enregistré entre-temps, elle est refusée au lieu d'écraser son
travail. Les pages se lient par `[[Titre]]`, `[[Titre|libellé]]` ou `[[Titre#ancre]]` ; les liens sont indexés à chaque
enregistrement, si bien qu'une page liste les pages qui la lient, et le wiki liste les titres liés qu'aucune page ne
porte encore et les pages que personne ne lie. Renommer une page laisse son ancienne adresse rediriger vers elle. Les
pages sont classées par catégories, rangées dans un arbre libre aux noms de niveaux facultatifs (un livre, un chapitre,
une page), et peuvent être protégées. Les titres des autres pages se lient dans le texte d'une page sur demande,
proposition par proposition ou toutes à la fois.

Il sert à toute application Symfony où des gens tiennent un savoir commun : les notes de cours écrites par une classe,
le manuel d'une équipe, l'univers d'un jeu, la documentation d'un club. L'application dit qui lit, écrit, déplace et
protège, par une seule politique ; le bundle garde les pages, vérifie chaque valeur et émet des événements qui ne
portent que des identifiants.

C'est un bundle Symfony sur Doctrine ORM, `phil/ujo` pour le contenu — des documents UJO (Universal JSON Output) — et
`phil/text-diff` pour les comparaisons. Avec `phil/edit-lock-bundle`, plusieurs personnes modifient une page à la fois,
un rédacteur par bloc, et chaque bloc enregistré sous son bail est écrit dans la page. Chaque liste est bornée, chaque
entrée est vérifiée là où elle entre, et les services ne gardent aucun état entre les requêtes.

## État

| Partie | État |
|---|---|
| `Pages` : créer, modifier sur une révision nommée, enregistrer automatiquement, restaurer, effacer une ancienne révision (Loi 25), renommer avec redirection, déplacer avec le sous-arbre, protéger, classer, supprimer | Implémenté et testé |
| `WikiPages` : ouvrir par slug, titre ou ancien slug, ancêtres, enfants, rétroliens, derniers changements, catégories, orphelines, pages voulues, suggestions pour un titre mal tapé | Implémenté et testé |
| `Revisions` : historique et comparaisons par `phil/text-diff`, en changements ou en HTML | Implémenté et testé |
| `TitleLinker`, `WikiLinkRenderer` : titres liés sur demande, liens `[[ ]]` rendus en ancres | Implémenté, testé et soumis au fuzzing |
| `DoctrineWikiRepository`, `InMemoryWikiRepository` | Implémenté et testé, sur SQLite |
| `WikiBlockStore` : le magasin de blocs de `phil/edit-lock-bundle` | Implémenté et testé |
| `ProtectedWikiPolicy` : les protections de `phil/page-protection` par geste, niveau, motif et fin, devant la politique | Implémenté et testé |
| Gabarits Twig d'une page, de son historique et d'une comparaison, en anglais et en français | Implémenté et testé |
| Contrôleurs, bloc d'inclusion d'une page dans une autre, écran de l'arbre par glisser-déposer | Pas encore dans le bundle : l'application affiche les gabarits depuis ses propres contrôleurs |

## Documentation

| Document | Ce qu'il couvre |
|---|---|
| [Installation](doc/fr/installation.md) | Prérequis, activation du bundle, tables. |
| [Mise à niveau](UPGRADE.fr.md) | Ce qui change d'une version mineure à la suivante, et ce qu'il faut faire. |
| [Configuration](doc/fr/configuration.md) | Chaque option, avec un exemple. |
| [Pages et révisions](doc/fr/pages-and-revisions.md) | Créer, modifier, conflits, enregistrements automatiques, restaurer, renommer, arbre, protection, catégories, suppression. |
| [Liens](doc/fr/links.md) | La syntaxe `[[ ]]`, rétroliens, pages voulues, orphelines, suggestions, titres liés, rendu. |
| [Modification à plusieurs](doc/fr/collaborative-editing.md) | Le magasin de blocs de `phil/edit-lock-bundle`. |
| [Protection des pages](doc/fr/page-protection.md) | Les protections de `phil/page-protection` devant la politique : gestes, sujets, membres. |
| [Gabarits](doc/fr/templates.md) | Les gabarits Twig d'une page, de son historique et d'une comparaison, leurs variables et leurs blocs. |
| [Points d'extension](doc/fr/extension-points.md) | La politique, les adresses, les événements, et ce que l'application remplace. |
| [Tests](doc/fr/testing.md) | Les tests du bundle, sa cible de fuzzing et son banc d'essai. |
| [Référence](doc/fr/reference.md) | Chaque classe et service du bundle. |

## Démarrage rapide

```php
// config/bundles.php
Phil\WikiBundle\PhilWikiBundle::class => ['all' => true],
```

```yaml
# config/packages/phil_wiki.yaml
phil_wiki:
    policy: App\Wiki\CoursePolicy
    routes:
        page: app_wiki_page
        create: app_wiki_create
```

```php
$page = $pages->create('course-12', $memberId, 'Linear algebra', $document);
$revision = $pages->edit($page->id(), $memberId, $newDocument, baseRevision: 1, baseFingerprint: $fingerprint, summary: 'Added an example');
$html = $renderer->render($ujo->toHtml($revision->content()), 'course-12');
```

## Prérequis

PHP 8.5 ou une version plus récente, Symfony 8.2.2 ou une version plus récente et Doctrine ORM 3.8 ou une version plus
récente.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).
