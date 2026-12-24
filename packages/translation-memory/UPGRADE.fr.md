<!-- phil-dev source-sha256=3e288461e6fd0cc43d8534bab2cd00961f0b505e9b5046ada68185e1e1436e76 -->
# Mise à niveau

[English](UPGRADE.md)

Ce qui change d'une version mineure de `phil/translation-memory` à la suivante, et ce qu'une application en fait. Le
[journal des modifications](CHANGELOG.fr.md) liste chaque changement.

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
