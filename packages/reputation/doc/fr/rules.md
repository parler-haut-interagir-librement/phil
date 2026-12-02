<!-- phil-dev source-sha256=29d64a8437b04bbc563f645ab77a0fe0d250f3bf9da5cb312d2834e4c5139bd4 -->
# Règles

`ReputationRules` dit comment la réputation se gagne.

| Règle | Valeur par défaut | Bornes |
|---|---|---|
| Types de reconnaissance, chacun avec ses points et s'ils comptent dans le plafond | voir plus bas | de 1 à 32 types, de 1 à 1000 points chacun |
| Points de départ, où chaque membre commence | 1 | de 0 à 1000 |
| Plancher, sous lequel aucun membre ne tombe | 1 | de 0 aux points de départ |
| Plafond quotidien des points plafonnés | 200 | de 1 à 100 000 |
| Seuil du vote en série : reconnaissances d'un même pair au même membre dans une journée | 5 | de 2 à 100 |
| Fuseau horaire dans lequel une journée commence | `UTC` | tout fuseau que PHP connaît |

Un type de reconnaissance fait gagner des points, jamais n'en enlève : il n'y a aucun vote négatif à configurer.

## Les règles par défaut

`ReputationRules::default()` convient à une communauté de questions et réponses :

| Type | Points | Plafonné |
|---|---|---|
| `helpful` | 10 | oui |
| `accepted` | 15 | non |
| `edit_approved` | 2 | oui |

Un membre qui reçoit vingt `helpful` dans une journée gagne 200 points ; le vingt et unième ne compte rien ce jour-là,
à moins qu'un des autres soit retiré. Une réponse acceptée compte au-delà du plafond : une seule personne l'a choisie,
et une seule fois par sujet.

## La configuration

`ReputationRules::fromArray()` lit une configuration YAML ou JSON strictement : une clé inconnue, une valeur du
mauvais type ou hors de ses bornes est refusée avec `InvalidReputationRules`, dont le message nomme la clé.

```yaml
starting_points: 1
floor: 1
daily_cap: 200
serial_threshold: 5
timezone: America/Toronto
kinds:
    helpful: 10                         # capped
    accepted: { points: 15, capped: false }
    thanked: { points: 2 }
```

Un type se nomme par 1 à 64 lettres minuscules, chiffres ou `_`, en commençant par une lettre. Ses points viennent
seuls, ou dans une table de `points` et de `capped`, qui vaut `true` quand on l'omet. Chaque clé sauf `kinds` a la
valeur par défaut du tableau ci-dessus.

Changer les règles change la façon dont tout le registre est lu : abaisser le plafond ou les points d'un type abaisse
d'un coup la réputation de chaque membre, puisque les points ne sont jamais stockés. Un type retiré des règles n'est
plus donné ; les reconnaissances déjà enregistrées gardent les points avec lesquels elles ont été données.

## Choisir les nombres

- **Le plancher** garde un membre visible après une correction, et empêche une réputation de devenir une dette : un
  membre au plancher regagne des points à partir de là.
- **Le plafond** limite ce qu'une journée populaire apporte, pour que la réputation mesure l'aide dans la durée, non un
  moment viral.
- **Le seuil** dit combien de reconnaissances d'un même pair au même membre dans une journée ressemblent à une faveur
  plutôt qu'à une lecture : cinq par défaut, moins dans une petite communauté où une personne peut tout lire de ce
  qu'une autre écrit.
- **Le fuseau horaire** fixe le moment où le plafond repart : celui de la communauté, ou `UTC` pour une communauté
  répartie dans le monde.
