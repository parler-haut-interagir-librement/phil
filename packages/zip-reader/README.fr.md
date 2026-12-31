<!-- phil-dev source-sha256=552cb900d2946ea60884d9b28eb9e8860715aa971b5e2ed67217342ac9c44078 -->
# phil/zip-reader

**Lire une archive ZIP faite par quelqu'un d'autre : taille, nombre et taux de compression bornés, chemins dangereux
refusés, sommes de contrôle vérifiées, rien d'extrait sur le disque.**

phil/zip-reader est une bibliothèque PHP, posée sur l'extension zip de PHP. Elle sert aux archives qu'une application
reçoit : un cours, une campagne à restaurer, un document.

- **Toute l'archive est vérifiée d'abord** : une seule entrée dangereuse la fait refuser, avant toute décompression.
- **Tout est borné** : la taille de l'archive, ses entrées, chaque fichier, leur total et le taux de compression.
- **Des chemins sûrs seulement** : ni `../`, ni chemin absolu, ni barre oblique inverse, ni lien symbolique, ni deux
  noms qui ne diffèrent que par la casse.
- **Les en-têtes ne sont pas crus** : la taille et la somme de contrôle d'un fichier sont vérifiées pendant sa lecture.
- **Rien n'est extrait** : un fichier se lit par son nom, en entier ou par morceaux ; vous choisissez où il va.
- **Une raison pour chaque refus**, que l'application traduit.

## État

| Partie | État |
|---|---|
| Ouvrir une archive depuis un fichier ou ses octets | Implémenté et testé |
| Limites et chemins sûrs | Implémenté et testé |
| Lire un fichier en entier ou par morceaux | Implémenté et testé |
| Compter les valeurs d'un fichier JSON | Implémenté et testé |
| Archives chiffrées | Pas prises en charge ; refusées |
| Écrire une archive | Pas pris en charge : `ZipArchive` le fait |

## Documentation

| Document | Contenu |
|---|---|
| [Installation](doc/fr/installation.md) | Les prérequis et l'installation. |
| [Lire une archive](doc/fr/reading.md) | Ouvrir, lister, lire par morceaux, et quoi faire d'un refus. |
| [Limites et sécurité](doc/fr/limits-and-security.md) | Chaque limite et chaque vérification, et ce que la bibliothèque ne vérifie pas. |
| [Points d'extension](doc/fr/extension-points.md) | Ce qu'une application peut régler, et quand c'est stable. |
| [Tests](doc/fr/testing.md) | Les tests du paquet et sa cible de fuzz. |
| [Référence](doc/fr/reference.md) | Chaque type public, avec son rôle. |

## Démarrage rapide

```sh
composer require phil/zip-reader
```

```php
use Phil\ZipReader\Exception\ArchiveRefused;
use Phil\ZipReader\Limits;
use Phil\ZipReader\ZipReader;

$reader = new ZipReader(new Limits(archiveBytes: 50 * 1024 * 1024, entries: 2_000));

try {
    $archive = $reader->open('/path/to/upload.zip');
    $manifest = $archive->read('manifest.json', maxBytes: 4 * 1024 * 1024);
    $archive->close();
} catch (ArchiveRefused $refused) {
    echo $refused->reason->name, "\n";
}
```

## Prérequis

PHP 8.5 ou une version plus récente, avec les extensions mbstring et zip.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.fr.md) et
le [code de conduite](CODE_OF_CONDUCT.fr.md). Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.fr.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir
[LICENSE](LICENSE).
