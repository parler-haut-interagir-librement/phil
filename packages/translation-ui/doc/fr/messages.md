<!-- phil-dev source-sha256=f63aef7729ff0e861e2e8a28edbe8af480964875f392b1c1b9f589c972ba3464 -->
# Messages

Les messages du site — ses boutons, ses titres et ses erreurs — se traduisent sur les mêmes pages, un document par
domaine : `messages:messages` pour le domaine `messages`.

Le site lit toujours les fichiers de ses catalogues. Une traduction faite sur les pages rejoint le public une fois
écrite dans ces fichiers, relue comme du code et déployée : rien ne contourne la gestion de versions.

## Lire les fichiers, puis les écrire

```sh
bin/console phil:translation-ui:import-messages messages fr
bin/console phil:translation-ui:export-messages messages fr --format=yaml --dry-run
bin/console phil:translation-ui:export-messages messages fr --format=yaml
```

L'importation lit les traductions que les fichiers ont déjà. Un message qu'une personne a déjà traduit autrement sur les
pages reste tel quel et est nommé.

L'exportation réécrit le fichier du domaine, dans le format que vous nommez. Nommez celui qu'il a déjà : avec un
autre, le domaine aurait deux fichiers. Les commentaires sont perdus, et les clés imbriquées deviennent plates. Un
message sans traduction, ou dont la source a changé, garde ce que dit le fichier. `--only-reviewed` laisse de côté les
traductions que personne n'a approuvées.

Nommez dans `phil_translation_ui.domains` les domaines de votre application seulement. Un domaine que remplit aussi une
bibliothèque, comme `validators`, verrait les messages de cette bibliothèque copiés dans vos fichiers.

La langue source doit avoir son propre fichier : un message dont l'identifiant est le texte anglais, sans fichier
anglais, n'est pas trouvé.

## Pluriels

La page d'un message montre ce qu'il donne pour 0, 1, 1,0, 1,5, 2, 3, 5, 11, 21, 100 et un million, avec la forme que
la langue emploie pour chacun. 1,0 y est exprès : l'anglais dit « 1 star », mais « 1.0 stars ». Un message
de rangs, comme « 1er », n'est montré que pour des nombres entiers. Un nombre sans forme est signalé.

Les deux formats sont lus : ICU, dans les fichiers nommés `messages+intl-icu`, et celui de Symfony, dont les formes
sont séparées par `|` autour de `%count%`.
