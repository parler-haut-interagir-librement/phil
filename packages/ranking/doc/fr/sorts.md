<!-- phil-dev source-sha256=fe7cc0e0998e0fcbea0e8e5367a2371aabb5fd1d561f8e804e99093c791a53d2 -->
# Tris

Chaque tri donne à une entrée une clé, un nombre à virgule flottante ; la clé la plus haute vient en premier. Les
égalités reviennent à la publication la plus récente, puis à l'identifiant comparé octet par octet, de sorte qu'une liste
ne se mélange jamais entre deux lectures.

Les formules ci-dessous disent tout : une application peut les publier pour ses membres, et `Ranker::explain()` donne la
valeur de chaque terme pour une entrée.

## Les termes

| Terme | Sens |
|---|---|
| score | Les votes pour moins les votes contre. |
| weight | `log10(max(1, score + 2))` : une nouvelle entrée sans vote pèse environ 0,30, dix points environ 1,08, cent environ 2,01 ; un score de −1 ou moins ne pèse rien. |
| decay | `0.5 ^ (hours / half-life)`, et 0 dès que les heures atteignent l'horizon. |
| bump | La dernière activité, jamais avant la publication, et jamais plus tard que la fenêtre de remontée après la publication. |

## Populaire

`weight × decay(hours since publication)`

Une entrée perd la moitié de son poids à chaque demi-vie, douze heures par défaut : une nouvelle entrée avec quelques
votes dépasse une vieille entrée qui en a beaucoup, et le haut de la liste se renouvelle au fil de la journée. Le
logarithme fait compter davantage les premiers votes : passer de 0 à 10 points pèse autant que passer de 10 à 100.

## Actif

`weight × decay(hours since the bump)`

Populaire, mesuré depuis la dernière activité — un commentaire, une réponse — plutôt que depuis la publication. Une
discussion animée reste près du haut tant qu'elle vit. Une activité ne remonte l'entrée que dans la fenêtre de remontée
après la publication, 48 heures par défaut, pour qu'un commentaire tardif ne ramène pas une vieille entrée en tête ; une
politique dont la fenêtre est `null` laisse n'importe quelle activité la remonter.

## Normalisé

`hot ÷ log10(10 + community members)`

Pour une liste qui mélange plusieurs communautés : une grande communauté rassemble plus de votes, donc sa clé Populaire
est divisée par le logarithme de sa taille. Le diviseur vaut 1 pour une communauté inconnue ou vide, 2 pour quatre-vingt-dix
membres, 4 pour environ dix mille. Dans une même communauté, Normalisé garde l'ordre de Populaire.

## Controversé

`votes ^ balance`, où `balance = min(for, against) ÷ max(for, against)`

Beaucoup de votes également partagés viennent en premier : trente pour et trente contre donnent 60, quarante pour et dix
contre donnent 50^0,25, soit environ 2,66. Une entrée que personne n'oppose, ou que personne n'appuie, a une clé de 0.

## Top

`score`

Les votes pour moins les votes contre, sans le temps. On le lit généralement sur une période : le top du jour, de la
semaine, de l'année.

## Meilleur

La borne inférieure de l'intervalle de score de Wilson de la part des votes pour, à la confiance de la politique :

`(p + z²/2n − z × √((p(1 − p) + z²/4n) / n)) ÷ (1 + z²/n)`

où `n` est le nombre de tous les votes, `p` la part des votes pour et `z` la confiance, 1,96 par défaut pour 95 %. Il
répond à « de quelle part de votes pour peut-on être confiant » : dix votes pour et aucun contre donnent environ 0,72, un
vote pour donne environ 0,21, quatre-vingt-dix pour et dix contre environ 0,83. Une entrée sans vote a une clé de 0. Il
convient aux réponses à une question, où quelques votes ne doivent pas l'emporter sur beaucoup.

## Nouveau et Nouveaux commentaires

Nouveau est l'instant de publication ; Nouveaux commentaires est l'instant de remontée, avec la même fenêtre de
remontée qu'Actif. Les deux clés sont des horodatages Unix.

## Périodes

`rank()` prend un `Period` — `Hour`, `Day`, `Week`, `Month` (trente jours), `Year` (365 jours) ou `All` — et garde les
entrées publiées dans sa durée, comptée à rebours depuis maintenant, début compris. Une période s'applique à n'importe
quel tri ; on la lit le plus souvent avec Top.

## La politique

`RankingPolicy` règle les tris. Chaque valeur est vérifiée quand la politique est construite.

| Paramètre | Défaut | Bornes | Effet |
|---|---|---|---|
| `halfLifeHours` | 12.0 | plus de 0, au plus 87 600 | Les heures après lesquelles une entrée populaire, active ou normalisée pèse moitié moins. |
| `bumpWindowHours` | 48.0 | plus de 0, au plus 87 600, ou `null` | Les heures après la publication pendant lesquelles une activité remonte l'entrée. |
| `horizonHours` | 168.0 | plus de 0, au plus 87 600 | Les heures après la publication, ou après la remontée, à partir desquelles une clé décroissante vaut 0. |
| `confidence` | 1.96 | plus de 0, au plus 10 | Le score z de Meilleur : plus il est haut, moins il se fie à peu de votes. |
| `maxEntries` | 100,000 | 1 à 10 000 000 | Le plus d'entrées qu'un appel à `rank()` lit. |

## Entrées

`Entry` refuse un identifiant vide ou de plus de 255 octets, et des nombres de votes ou de membres sous 0 ou au-dessus
de 1 000 000 000 000. Une publication dans le futur compte comme publiée maintenant.
