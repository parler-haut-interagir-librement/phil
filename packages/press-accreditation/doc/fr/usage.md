<!-- phil-dev source-sha256=a65c6d57b3267a24dc1c68709e59fb144416941380ea3e5716ffa3c957016ff0 -->
# Utilisation

Un `PressDesk` tient les accréditations d'un événement. Il est toujours valide : chaque changement rend un nouveau
bureau, ou lance `InvalidAccreditation` avec la place de la partie qui enfreint une règle, comme `requests[3]`. Une
décision que l'état d'une demande ne permet pas lance `RefusedTransition` ; une décision au sujet d'une personne sans
demande lance `UnknownApplicant`.

## La politique

`AccreditationPolicy` fixe ce que le bureau accrédite et demande : les rôles, tous par défaut ; combien de liens vers
des travaux publiés une personne montre, de 0 à 5, un par défaut ; le dernier jour pour demander, lu là où il a été
donné ; et les places d'un rôle, par sa valeur.

```php
$policy = new AccreditationPolicy([Role::Reporter, Role::Photographer], minProofs: 2, closesOn: new DateTimeImmutable('2027-05-31'), capacity: ['photographer' => 12]);
```

`withPolicy()` la change pour les demandes à venir ; les demandes déjà faites restent telles quelles.

## Demandes

```php
$desk = $desk->submit('u-104', 'Ana Silva', 'Le Devoir', Role::Photographer, [Medium::Online], ['https://www.ledevoir.com/culture/123', 'https://www.ledevoir.com/culture/124'], $now);
```

Une personne est nommée par l'identifiant opaque de l'application, et par le nom de son badge. Le média et le nom sont
des textes sur une ligne, de 150 et 100 caractères au plus. Chaque lien est lu par phil/url et gardé sous sa forme
normale : la même page donnée deux fois est refusée. Une personne a une demande ; une fois qu'elle l'annule, elle peut
demander de nouveau.

## Décisions

```php
$desk = $desk->approve('u-104', 'staff-7', $now);
$desk = $desk->refuse('u-205', 'staff-7', Reason::NoProofOfPublication, $now);
$desk = $desk->withdraw('u-104', 'staff-9', Reason::BadgeMisuse, $now);
$desk = $desk->cancel('u-306', $now);
```

Seule une demande en attente est approuvée ou refusée ; seule une demande approuvée est retirée ; la personne annule
une demande en attente ou une accréditation, et une annulation est définitive. Un refus ou un retrait donne son motif,
d'une liste fermée qu'on communique à la personne. Chaque changement ajoute une `Step` à la demande : le statut
atteint, quand, à la seconde avec son décalage, et quel réviseur l'a décidé ; une étape ne vient jamais avant celle
qu'elle suit.

Une approbation donne le numéro de badge suivant, jamais donné deux fois, même après l'effacement d'une demande. Un
rôle qui a des places est accrédité jusqu'à elles : une annulation ou un retrait libère une place.

## Recours

```php
$desk = $desk->appeal('u-205', ['https://example.com/portfolio'], $now);
```

Un refus ou un retrait se conteste une fois, même après le dernier jour pour demander, avec autant de liens que la
politique en demande. La demande est de nouveau en attente, et se décide par un autre réviseur que celui qui est
contesté. Une accréditation retirée puis approuvée en recours retrouve son badge.

## Lire le bureau

| Méthode | Ce qu'elle donne |
|---|---|
| `reviewQueue()` | Les demandes en attente, avec leurs liens, celle qui attend depuis le plus longtemps d'abord. |
| `badges()` | Un `Badge` par personne accréditée, par numéro : nom, média, rôle. |
| `hasAccess()` | Si une personne est accréditée en ce moment : ce qui ouvre la trousse de presse et les zones de presse. |
| `counts()` | Combien de demandes se trouvent à chaque statut. |
| `request()` | La demande d'une personne et sa piste. |

## Retombées

```php
$desk = $desk->withCoverage('u-104', 'https://www.ledevoir.com/culture/456', Medium::Online);
```

Une personne accréditée ajoute ce que son média a publié ; la retombée nomme le média, jamais la personne. Le même
lien de nouveau la remplace ; `withoutCoverage()` en retire une. Un bureau tient au plus 2 000 demandes et 2 000
retombées.

## Rangement

`PressDeskJson::encode()` écrit le bureau en JSON, pour une colonne ; `decode()` le relit strictement, en refusant une
clé inconnue, un mauvais type ou une règle enfreinte avec sa place. Un bureau rangé fait au plus 32 Mio, refusé avant
d'être lu.
