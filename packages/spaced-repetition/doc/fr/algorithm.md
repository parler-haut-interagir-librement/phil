<!-- phil-dev source-sha256=551d3aa91079bd02a120dd0e2dab9287888656c96fe61377e58a64343fb50426 -->
# L'algorithme

Le paquet implémente FSRS-6, la sixième version du Free Spaced Repetition Scheduler, à partir de sa description
publiée. `Fsrs` contient les formules ; `Scheduler` les appelle. Les deux sont des fonctions pures des poids.

## Le modèle de mémoire

Une carte qui a été révisée a deux chiffres :

- sa **stabilité** S, en jours : le temps après lequel la probabilité de rappel tombe à 90 %. Elle va de 0,001 à
  36 500 jours ;
- sa **difficulté** D, de 1 à 10 : à quel point la carte est difficile pour cet apprenant. Une difficulté plus haute
  fait croître la stabilité plus lentement.

La probabilité de rappel, ou **rétrievabilité**, après `t` jours est

```text
R(t, S) = (1 + factor · t / S) ^ decay
decay   = −w20
factor  = 0.9 ^ (1 / decay) − 1
```

`factor` est choisi pour que R(S, S) = 90 %. L'intervalle auquel le rappel tombe à la rétention visée `r` est

```text
I(r, S) = S / factor · (r ^ (1 / decay) − 1)
```

de sorte que, à une rétention de 90 %, l'intervalle est la stabilité elle-même.

## Les quatre réponses

| Réponse | Valeur | Sens |
|---|---|---|
| `Again` | 1 | Oubliée |
| `Hard` | 2 | Rappelée avec une grande difficulté |
| `Good` | 3 | Rappelée |
| `Easy` | 4 | Rappelée sans effort |

`G` ci-dessous est la valeur de la réponse.

## La première révision

```text
S0(G) = w[G − 1]                         (w0 to w3)
D0(G) = w4 − e^(w5 · (G − 1)) + 1        clamped from 1 to 10
```

## Une révision suivante

La difficulté bouge avec la réponse, amortie à l'approche de 10, puis revient légèrement vers la difficulté initiale
d'une première réponse Easy :

```text
D′  = D − w6 · (G − 3) · (10 − D) / 9
D″  = w7 · D0(Easy) + (1 − w7) · D′      clamped from 1 to 10
```

La stabilité utilise la difficulté **d'avant** la révision et la probabilité de rappel R au moment de la révision :

- **après un rappel** (Hard, Good ou Easy) :

  ```text
  S′ = S · (1 + e^w8 · (11 − D) · S^−w9 · (e^(w10 · (1 − R)) − 1) · hard · easy)
  ```

  avec `hard = w15` pour Hard et `easy = w16` pour Easy, 1 sinon. Une révision au moment de la précédente (R = 1)
  laisse la stabilité inchangée ; une carte presque oubliée gagne le plus.

- **après un oubli** (Again) :

  ```text
  S′ = min(w11 · D^−w12 · ((S + 1)^w13 − 1) · e^(w14 · (1 − R)),  S / e^(w17 · w18))
  ```

- **le jour de la révision précédente** (révision du même jour, quand `enableShortTerm` est activé) :

  ```text
  S′ = S · e^(w17 · (G − 3 + w18)) · S^−w19        never below S for Good or Easy
  ```

Chaque stabilité est gardée entre 0,001 et 36 500 jours.

## Les poids

`Parameters::DEFAULT_WEIGHTS` contient les valeurs par défaut publiées de FSRS-6. Elles conviennent à un apprenant dont
personne n'a de données ; un optimiseur entraîné sur les journaux de révision d'un apprenant — FSRS en publie un —
donne des poids plus proches de cet apprenant. Le paquet vérifie que chaque poids reste dans `Parameters::WEIGHT_BOUNDS`,
la plage dans laquelle chaque formule reste finie :

| Poids | Bornes |
|---|---|
| w0 à w3 | 0,001 à 100 |
| w4 | 1 à 10 |
| w5, w6 | 0,001 à 4 |
| w7 | 0,001 à 0,75 |
| w8 | 0 à 4,5 |
| w9 | 0 à 0,8 |
| w10 | 0,001 à 3,5 |
| w11 | 0,001 à 5 |
| w12 | 0,001 à 0,25 |
| w13 | 0,001 à 0,9 |
| w14 | 0 à 4 |
| w15 | 0 à 1 |
| w16 | 1 à 6 |
| w17, w18 | 0 à 2 |
| w19 | 0 à 0,8 |
| w20 | 0,1 à 0,8 |

Un vecteur FSRS-5 à dix-neuf poids est accepté et lu avec w19 = 0 et w20 = 0,5 : la courbe d'oubli de FSRS-5, sous les
règles de FSRS-6 pour les révisions du même jour et les oublis.

## Les jours

Le planificateur compte des jours entiers de 86 400 secondes depuis la dernière révision, comme les poids ont été
entraînés : 47 heures comptent pour un jour, 23 heures pour aucun, quel que soit le fuseau horaire.
`Scheduler::retrievability()`, pour l'affichage et pour la file, utilise plutôt des jours fractionnaires.
