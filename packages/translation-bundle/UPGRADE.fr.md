<!-- phil-dev source-sha256=8fe8887eb10fc67e4c01d7bc958f51b4407b3baaac3738af42bde9f6bd0afb04 -->
# Mise à niveau

[English](UPGRADE.md)

Ce qui change d'une version mineure de `phil/translation-bundle` à la suivante, et ce qu'une application en fait. Le
[journal des modifications](CHANGELOG.fr.md) liste chaque changement.

## De la 0.3 à la 0.4

`phil_translation_segment` a une nouvelle colonne, `proposed`, qui garde le fait que personne n'a accepté une cible dont
la source a changé. Générez la migration avec `doctrine:migrations:diff`, et exécutez-la avant que la nouvelle version
réponde aux requêtes.

La colonne est vraie par défaut : les segments périmés déjà enregistrés redeviennent `suggested`, et non traduits, quand
leur source retrouve son premier texte, et un traducteur les accepte de nouveau. Une proposition publiée avant la mise à
jour reste traduite ; les lignes où `machine` est vrai, `state` vaut `translated` et `reviewed_by` est vide sont les
premières à relire.

## De la 0.2 à la 0.3

Aucune table ne change : il n'y a pas de migration. `phil/translation-memory` 0.2 est exigé.

### Review et Still right n'approuvent que ce qui a été lu

Les deux boutons comparent le texte du champ, la cible et la source affichées avec ce qui est enregistré, et répondent
`409` quand l'un d'eux diffère. Une application qui remplace `@PhilTranslation/translate.html.twig` ajoute deux champs au
formulaire de chaque segment, à côté de `key` ; sans eux, les deux boutons répondent toujours `409` :

```twig
<input type="hidden" name="shown_source" value="{{ row.shown.source }}">
<input type="hidden" name="shown_target" value="{{ row.shown.target }}">
```

Elle montre aussi le texte qu'un refus rend, dans `refused`, comme le fait le gabarit du bundle. Un script qui envoie ces
deux actions envoie les mêmes champs, et `target`. Le code qui appelle `Translations::review()` ou `confirm()` n'a rien à
changer ; il passe un `ShownSegment` pour obtenir le même contrôle.

### Une importation peut laisser des conflits

`Translations::import()` ne remplace plus une cible changée depuis l'exportation : l'unité est dans les `conflicts` du
`MergeResult`, et la version du site reste. L'écran demande quelle version garder ; un gabarit remplacé montre
`report.conflicts` et envoie les choix à `urls.resolve`. Le code qui importe lit `conflicts` et les règle par `pending()`
et `resolve()`, comme le montre [Traduire des documents](doc/fr/translations.md#conflits).

### Les fichiers exportés par la 0.2

Ils ne disent pas de quelle cible ils sont partis. Chaque unité qui apporte un autre texte que celui du site est un
conflit, même là où personne n'a touché au segment. Exportez de nouveau depuis la 0.3 avant que les traducteurs
commencent, ou réglez les conflits une fois.
