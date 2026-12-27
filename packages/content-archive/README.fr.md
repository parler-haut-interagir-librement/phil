<!-- phil-dev source-sha256=fbfa7c589a2fb4f974f58818a1a9b96c15920f31bce4be7854fe294ae329e47d -->
# phil/content-archive

**Archive de contenu portable : le document UJO fidèle, du Markdown lisible avec en-tête YAML, les médias et un aperçu avant l'import.**

phil/content-archive écrit les contenus d'un site dans un seul fichier ZIP, qu'une personne peut ouvrir et qu'un autre
site peut importer : chaque contenu avec son document UJO tel quel, le même texte en Markdown avec un en-tête YAML, ses
fichiers médias et un index. Il transporte un paquet de `phil/content-transfer`, qui exporte les éléments d'un site,
planifie un import et réécrit les liens.

- **Un manifeste** : la version du format, le site source, les éléments, et la taille et le SHA-256 de chaque fichier. Un
  fichier manquant, ajouté ou modifié fait refuser l'archive.
- **Du Markdown à lire ou à retoucher** : les liens entre les contenus mènent à leurs fichiers. Une personne peut
  retoucher les fichiers Markdown, recompresser le dossier et l'importer : seul ce qu'elle a retouché est lu du Markdown.
- **Un aperçu avant toute écriture**, contenu par contenu : créé, mis à jour avec ses changements, inchangé, lié,
  manquant, absent ou en erreur.
- **Les auteurs et les éléments absents associés** aux enregistrements du site cible, au choix d'une personne, et retenus
  pour la prochaine archive.
- **Des métadonnées vérifiées par type** : un modèle dit ce que contient chaque champ ; une date fautive nomme son champ
  et écarte ce contenu, pas l'archive.
- **Des révisions lues comme un éditeur les lit** : les sauvegardes identiques regroupées, un texte remis en place
  reconnu, un lien de relecture qui reste sur une révision, et une purge qui montre ce qu'elle retire et garde les repères.

C'est une bibliothèque PHP, sans base de données ni page. Ce n'est pas une sauvegarde : `phil/backup` garde un site
entier.

## État

Le code est écrit ; ses tests ne le sont pas. Ne l'utilisez pas pour des contenus dont vous n'avez pas d'autre copie.

| Partie | État |
|---|---|
| Les archives écrites et lues, avec leur manifeste, leurs sommes et leurs limites | Implémenté, pas testé |
| Les documents UJO écrits en Markdown, et les fichiers retouchés relus | Implémenté, pas testé |
| Les modèles de métadonnées, l'aperçu, les associations et l'import | Implémenté, pas testé |
| Les révisions : groupes, retours, relecture d'une révision, purge | Implémenté, pas testé |
| Les révisions dans l'archive ; des pages d'export et d'import | Non écrit |

## Documentation

| Document | Contenu |
|---|---|
| [Installation](doc/fr/installation.md) | Les prérequis et la construction des services. |
| [Archives](doc/fr/archives.md) | Les fichiers d'une archive, ses modèles, ses limites, et sa lecture sans confiance. |
| [Markdown](doc/fr/markdown.md) | Ce que contiennent les fichiers Markdown, ce qu'ils simplifient, et comment un fichier retouché est lu. |
| [Import](doc/fr/import.md) | L'aperçu, ses résultats, les associations et l'import. |
| [Révisions](doc/fr/revisions.md) | Groupes, retours à un ancien texte, liens de relecture et purges. |
| [Points d'extension](doc/fr/extension-points.md) | Ce qu'une application peut remplacer ou ajouter, et quand c'est stable. |
| [Tests](doc/fr/testing.md) | Comment tester du code qui utilise des archives. |
| [Référence](doc/fr/reference.md) | Chaque type public, avec son rôle. |

## Démarrage rapide

```sh
composer require phil/content-archive
```

```php
use Phil\ContentArchive\ArchiveImporter;
use Phil\ContentArchive\ArchiveReader;
use Phil\ContentArchive\ArchiveWriter;
use Phil\ContentArchive\ContentModel;
use Phil\ContentArchive\ContentModels;
use Phil\ContentArchive\FieldRule;
use Phil\ContentArchive\FieldType;
use Phil\ContentArchive\Outcome;
use Phil\ContentTransfer\Exporter;
use Phil\ContentTransfer\ItemRef;
use Phil\ContentTransfer\Origin;
use Symfony\Component\Clock\NativeClock;

$models = new ContentModels(new ContentModel('page', parent: 'parent', rules: [
    new FieldRule('publishedAt', FieldType::DateTime),
], bookkeeping: ['views']));

// Sur le site source.
$origin = new Origin('site-a.example', ['https://site-a.example']);
$package = new Exporter($sourceSite, new NativeClock())->export($origin, [new ItemRef('page', '42')]);
$export = new ArchiveWriter($models)->write($package);
file_put_contents('site-a.zip', $export->bytes);

// Sur le site cible.
$archive = new ArchiveReader($models)->read((string) file_get_contents('site-a.zip'));
$importer = new ArchiveImporter($targetSite, $identities, $models);
$preview = $importer->preview($archive);

$preview->count(Outcome::Created);  // montré à l'éditeur avant l'import
$report = $importer->import($preview);
```

`$sourceSite`, `$targetSite` et `$identities` sont les ports de `phil/content-transfer` que l'application implémente.

## Prérequis

PHP 8.5 ou une version plus récente, avec `ext-dom`, `ext-libxml`, `ext-mbstring` et `ext-zip`.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).
