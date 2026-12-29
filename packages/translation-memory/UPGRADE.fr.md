<!-- phil-dev source-sha256=a62e974d1d1fe702e50ed14d82858333d1e6126228d1f1e98b397468bc00c62b -->
# Mise à niveau

[English](UPGRADE.md)

Ce qui change d'une version mineure de `phil/translation-memory` à la suivante, et ce qu'une application en fait. Le
[journal des modifications](CHANGELOG.fr.md) liste chaque changement.

## De la 0.2 à la 0.3

### Une proposition périmée reste une proposition

Une application qui enregistre elle-même ses segments enregistre aussi `Segment::$proposed`, et le redonne en dernier
argument du constructeur. Sans lui, tout segment périmé relu compte comme une proposition : quand sa source retrouve son
premier texte, il redevient `suggested`, même si un traducteur l'avait accepté, et demande d'être accepté de nouveau.

### Une correspondance exacte peut obtenir moins de 1

`TranslationMemory` retire 0,05 au score d'une traduction apprise sans révision, et 0,1 à celui d'une traduction lue
d'un fichier TMX. Une application qui reconnaît une correspondance exacte à son score lit plutôt `MemoryMatch::$kind`.
Pour garder les scores de la 0.2, donnez `penalties: Penalties::none()`.

`TmxReader::read()` marque ses unités comme importées. Pour relire une mémoire à vous, donnez la fiabilité de ses
traductions : `read($xml, Reliability::Reviewed)`, ou `null` si elle est inconnue.

### Un stockage qui garde les contextes

Un `MemoryStore` à vous continue de fonctionner. Pour proposer d'abord la traduction du même endroit, il range le
contexte de chaque unité dans sa clé, à côté des langues et de l'empreinte, ainsi que sa fiabilité ; `exact()` donne
alors les unités de tous les contextes. Voir [Unités et stockages](doc/fr/memory.md#unités-et-stockages).

## De la 0.1 à la 0.2

### Une fusion ne remplace plus une cible changée depuis l'exportation

`XliffMerge::merge()` appliquait chaque unité faite à partir de la source courante. Une unité qui apporte un autre texte
que celui d'un segment changé depuis l'exportation est maintenant un `Conflict`, listé dans `MergeResult::$conflicts` et
absent de `applied` ; le segment garde sa cible.

Une application qui fusionne elle-même des fichiers :

1. Lit `$result->conflicts` après chaque fusion, et montre pour chacun la cible du segment et celle du fichier.
2. Quand une personne prend la version du fichier, fusionne l'unité que donne `$conflict->unit()`. Voir
   [Conflits](doc/fr/xliff.md#conflits).

### Les fichiers exportés par la 0.1

Ils ne portent pas d'empreinte. Chaque unité qui apporte un autre texte que celui du segment est un conflit, même là où
personne n'a touché au segment : le fichier ne peut pas le dire. Pour l'éviter, exportez de nouveau depuis la 0.2 avant
que les traducteurs commencent.

### Une application qui compare le XML

Le fichier de `XliffFile::fromSegments()` déclare l'espace de noms `https://ph-il.ca/ns/translation-memory`, et chaque
unité a l'attribut `phil:target-sha256`. Un test qui compare le fichier entier est à mettre à jour.
