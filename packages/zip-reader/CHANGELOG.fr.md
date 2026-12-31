<!-- phil-dev source-sha256=dfe365b3d7024265affcfe3964f0fc780bd763c63ba9ff16e311e6718c7d37c5 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/zip-reader` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est 0.1.0-alpha.

### Ajouté

- `ZipReader` : ouvre une archive ZIP depuis un fichier ou ses octets, et vérifie tout son répertoire avant de
  décompresser un fichier.
- `Limits` : la taille de l'archive, ses entrées, chaque fichier, leur total, le taux de compression et les octets lus
  sont bornés.
- `EntryPath` : un chemin qui sortirait de l'archive est refusé, jamais nettoyé ; les fichiers qu'ajoutent macOS et
  Windows sont reconnus.
- `Archive` : liste les fichiers et les lit en entier ou par morceaux, taille et somme de contrôle vérifiées.
- `JsonValues` : compte les valeurs des fichiers JSON d'une archive avant leur décodage.
- `ArchiveRefused` : chaque refus porte sa raison, un `ArchiveProblem`, que l'application traduit.
- La documentation dans `doc/`, avec son miroir français.
