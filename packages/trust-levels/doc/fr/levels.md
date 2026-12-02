<!-- phil-dev source-sha256=975806d45af92b859bae03af4b7b43265a192e47450bf63afd4205000ffdda0a -->
# Niveaux

Une échelle liste des niveaux du niveau d'entrée vers le haut. Son ordre est le seul ordre qui existe : un niveau est
au-dessus de chaque niveau écrit avant lui. Aucun nombre n'est montré ni gardé, et un membre ne voit jamais de score —
seulement ce que son niveau lui permet de faire.

## L'échelle

```yaml
newcomer_period: P3D   # how long a member is shown as new
grace: P30D            # how long a level is kept once the activity no longer keeps it
levels:
  - name: newcomer
  - name: basic
    requires: { member_for: P1D, at_least: { approved_contributions: 1 } }
    keeps: {}
  - name: member
    requires:
      member_for: P14D
      at_least: { approved_contributions: 10 }
      at_most: { upheld_reports_90d: 0 }
    keeps: { at_most: { upheld_reports_90d: 2 } }
  - name: regular
    requires: { member_for: P60D, at_least: { contributions_90d: 20 }, at_most: { upheld_reports_90d: 0 } }
    keeps: { at_least: { contributions_90d: 15 }, at_most: { upheld_reports_90d: 1 } }
  - name: leader
    manual: true
privileges:
  post_links: basic
  post_images: basic
  create_group: member
  hide_content: regular
  pseudonym: regular
```

`TrustLadder::fromArray()` lit ce tableau, tel qu'un fichier YAML ou JSON le donne, et refuse avec
`InvalidTrustLadder` tout le reste : une clé inconnue, un nom qui n'est pas fait de 1 à 64 lettres minuscules, chiffres
ou `_`, une durée qui n'est pas ISO 8601 ou qui dépasse dix ans, un privilège ouvert à un niveau que l'échelle n'a pas.
Une échelle compte de 1 à 16 niveaux, 64 privilèges et, par niveau, 16 exigences pour l'atteindre et 16 pour le garder.
`TrustLadder::default()` est l'échelle ci-dessus.

Le **niveau d'entrée** est celui où chaque membre commence : il n'exige rien et n'est jamais accordé à la main.

## Exigences

Une exigence lit l'`Activity` que l'application donne :

| Clé | Remplie quand |
|---|---|
| `member_for: P7D` | Le membre s'est inscrit il y a au moins cette durée. |
| `at_least: { metric: n }` | Le compte de la métrique est de `n` ou plus. |
| `at_most: { metric: n }` | Le compte de la métrique est de `n` ou moins. |

Les métriques sont celles de l'application : des comptes d'actes qu'elle mesure, comme les contributions approuvées,
les signalements retenus contre le membre, ou les contributions des quatre-vingt-dix derniers jours. Une métrique que
l'activité ne donne pas compte zéro. La bibliothèque ne lit que les actes, jamais ce qu'un membre lit ni le temps qu'il
passe sur une page.

```php
use Phil\TrustLevels\Activity;

$activity = new Activity($member->joinedAt(), [
    'approved_contributions' => 42,
    'contributions_90d' => 18,
    'upheld_reports_90d' => 0,
]);
```

Une activité donne 64 métriques au plus, chacune un nombre entier à partir de zéro.

## Évaluation

`TrustLevels::evaluate($member, $activity)` décide du niveau du membre, l'enregistre, et donne un `TrustChange` quand le
niveau a bougé, ou `null` :

1. **Monter.** Le membre monte au niveau suivant tant que ses exigences sont remplies, de plusieurs niveaux en une
   évaluation. La montée s'arrête sous un niveau manuel et sous une restriction.
2. **Garder.** Quand l'activité ne remplit plus ce qui garde le niveau, le membre le garde pendant son délai de grâce —
   le `grace` propre au niveau, sinon celui de l'échelle. Le délai commence à la première évaluation qui trouve le
   niveau non gardé, et repart de zéro dès que l'activité le garde de nouveau.
3. **Descendre.** Quand le délai de grâce est écoulé, le membre descend au plus haut niveau que l'activité garde.

Ce qui garde un niveau est, par défaut, ce qui y mène. Des exigences plus basses pour le garder laissent une marge, afin
qu'un membre près d'un seuil ne perde pas et ne regagne pas le niveau d'une évaluation à l'autre. Un compte qui ne fait
que croître — les contributions depuis l'inscription — garde un niveau pour toujours ; un compte sur une fenêtre — les
contributions des quatre-vingt-dix derniers jours — le laisse aller quand le membre cesse.

L'application évalue quand l'activité change : après l'approbation d'une contribution, un signalement retenu, ou selon
un horaire quotidien pour les comptes sur une fenêtre. Une évaluation qui ne change rien n'écrit rien, sauf le début ou
la fin d'un délai de grâce.

## Nouveaux venus

`TrustLevels::isNewcomer($joinedAt)` dit si le membre s'est inscrit il y a moins que la `newcomer_period` de l'échelle,
pour que l'application marque ses premières contributions et que les autres soient patients avec lui.

## Niveaux fixés à la main

```php
$trust->grant('member-7', 'leader', 'moderator-2', 'Runs the study group');
$trust->restrict('member-9', 'basic', 'moderator-2', 'Links to spam in three courses');
$trust->release('member-9', 'Appeal accepted', $activity);
```

- **Un octroi** est un plancher : le membre se tient au moins à ce niveau, quelle que soit l'activité. Un niveau manuel
  n'est tenu que sous un octroi.
- **Une restriction** est un plafond, appliqué sur-le-champ : le membre se tient au plus à ce niveau, quelle que soit
  l'activité.
- **Une levée** retire l'épingle et laisse l'activité décider de nouveau, sur-le-champ ; un membre qui tenait un niveau
  manuel descend au plus haut niveau que l'activité garde.

Un membre tient une seule épingle au plus ; un nouvel octroi ou une nouvelle restriction la remplace. L'épingle garde qui
l'a posée, pourquoi et quand. Chaque changement à la main porte sa raison dans `TrustChange::$note`, pour l'explication
montrée au membre.

## Changements

Un `TrustChange` nomme le membre, le niveau avant et après, s'il a monté, la `ChangeReason` — promu, rétrogradé, accordé,
restreint ou levé —, les privilèges qu'il a ouverts (`unlocked`) et ceux qu'il a fermés (`lost`), dans l'ordre de la
configuration. Le répartiteur le reçoit dans un `TrustLevelChanged`, après l'enregistrement de l'état, pour que
l'application annonce « vous pouvez maintenant publier des liens » ou explique une perte.

## Changer l'échelle

Un membre consigné à un niveau que l'échelle n'a plus se tient au niveau d'entrée jusqu'à ce que la prochaine évaluation
le fasse remonter ; une épingle à un tel niveau est abandonnée.
