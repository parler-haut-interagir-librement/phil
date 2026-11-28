<!-- phil-dev source-sha256=516362ca61d6b581469be37c965837d1ac8ee420e13428725fe035910b0ca463 -->
# Stockage

La bibliothèque ne stocke rien : l'application garde les cartes et les journaux là où elle garde ses données. Cette
page dit quoi garder et comment le paquet aide.

## Une carte en colonnes

| Colonne | Source | Remarques |
|---|---|---|
| identifiant de la carte | `Card::$id` | l'identifiant de l'application, de 1 à 255 octets ; souvent l'identifiant du contenu avec celui de l'apprenant |
| état | `Card::$state->value` | `new`, `learning`, `review` ou `relearning` |
| échéance | `Card::$due` | indexée avec l'apprenant : la file lit `due <= now` |
| stabilité | `Card::$stability` | nulle pour une carte nouvelle |
| difficulté | `Card::$difficulty` | nulle pour une carte nouvelle |
| dernière révision | `Card::$lastReview` | nulle pour une carte nouvelle |
| étape | `Card::$step` | nulle hors de l'apprentissage et du réapprentissage |
| révisions, oublis | `Card::$reps`, `Card::$lapses` | |

Le constructeur de `Card` vérifie chaque invariant — une carte nouvelle n'a pas de mémoire, une carte en apprentissage
a une étape, une stabilité reste dans ses bornes — et lève `InvalidInput` sinon, pour qu'une ligne modifiée à la main ne
puisse pas atteindre le planificateur à moitié valide.

## Le codec JSON

`JsonCodec` encode une carte ou un journal en un petit objet JSON, pour une colonne JSON, un cache, un client hors
ligne ou une exportation :

```json
{"v":1,"algorithm":"fsrs-6","id":"course-7/question-12","state":"review","due":1799830800,"stability":8.31,
 "difficulty":5.12,"last_review":1799139600,"step":null,"reps":4,"lapses":0}
```

Les instants sont en secondes Unix ; les instants décodés sont en UTC. Le décodage refuse, avec `InvalidEncoding` :

- une valeur plus grande que `maxBytes` (4 096 par défaut, de 256 à 1 048 576), qui n'est pas du JSON, ou qui n'est pas
  un objet plat ;
- une autre version ou un autre algorithme ;
- un champ manquant ou inconnu ;
- un champ du mauvais type, un instant avant 1970 ou après 9999, une carte ou un journal qui enfreint un invariant
  (l'`InvalidInput` est conservée comme exception précédente).

Un journal de révision s'encode de la même façon, avec les champs `card`, `rating`, `reviewed_at`, `state_before`,
`state_after`, `elapsed_days`, `due`, `stability`, `difficulty` et `duration_ms`.

## Les journaux de révision

Un `ReviewLog` ne contient que des identifiants et des chiffres : l'identifiant de la carte, la réponse, son instant,
les états avant et après, les jours entiers écoulés, la nouvelle date d'échéance, la stabilité et la difficulté, et le
temps que l'apprenant a pris quand l'application le mesure (jusqu'à une journée, en millisecondes). Il ne contient
jamais ce que la carte demande ni ce que l'apprenant a saisi.

Les journaux servent à trois choses :

- l'historique et la progression de l'apprenant ;
- les rejeux, quand les paramètres changent ([planification](scheduling.md#rejouer-les-journaux)) ;
- un optimiseur, qui lit les journaux d'un apprenant et donne des poids adaptés à cet apprenant. L'optimiseur de FSRS
  lit l'identifiant de la carte, la réponse, l'instant et, facultativement, la durée.

Les journaux sont des renseignements personnels de l'apprenant : une application les supprime avec le compte de
l'apprenant, et les exporte avec ses données.

## Les poids optimisés

Les poids entraînés pour un apprenant ou un cours sont une liste de 21 (ou 19) nombres. L'application les stocke à côté
de l'apprenant et construit `new Parameters($weights, ...)` avec eux ; le constructeur refuse une liste hors bornes,
pour qu'une ligne corrompue échoue bruyamment au lieu de planifier des intervalles absurdes.
