<!-- phil-dev source-sha256=c8573eaf98873b533194952c3f8217d7277e59f9c7000e2914914fcfead06256 -->
# Le cycle de vie

Un compte passe par trois moments : il est actif, il est averti, il est effacé — et peut être désactivé en chemin.
Un compte actif n'a pas d'état ; un compte averti a un `LifecycleState` ; un compte effacé n'a ni l'un ni l'autre.

## La politique

`LifecyclePolicy` tient chaque durée, en `DateInterval` :

| Argument | Défaut | Rôle |
|---|---|---|
| `inactivity` | `P2Y` | L'inactivité avant l'avertissement. |
| `notice` | `P60D` | De l'avertissement parti à l'effacement. |
| `reminders` | `[P30D, P7D]` | Jusqu'à 8, avant l'effacement, du plus loin au plus proche, chacun plus proche que le précédent. |
| `deactivateBefore` | aucun | Désactive le compte ce temps-là avant l'effacement ; plus court que le préavis. |
| `eraseMode` | `EraseMode::Delete` | Ce qui est demandé à l'effaceur. |
| `relationNotice` | aucun | Un préavis au moins aussi long, après la fin d'une relation. |
| `warnWithoutVerifiedContact` | `false` | Avertit un compte dont le contact n'est pas vérifié. |

Les durées se comparent telles qu'elles tombent depuis un instant fixe : `P1M` et `P31D` se comparent de la même façon
à chaque exécution. Une politique dont les durées ne tiennent pas ensemble est refusée par `InvalidPolicy`.

## La décision

`Lifecycle::decide()` est pure : à partir d'un `AccountSnapshot`, de son `LifecycleState` ou de null, d'une exemption
qui s'applique ou non, et du moment, elle rend une `Decision` — une `Action`, l'état qui suit, le prochain moment où le
compte demande un regard et, pour un rappel, son rang dans la politique.

- **Inactivité** : elle compte depuis la dernière activité, ou depuis la fin de la dernière relation quand elle est
  venue après.
- **Avertissement** : l'inactivité écoulée, le compte est averti. L'avertissement garde sa seconde, sans fraction, et
  l'effacement tombe un préavis plus tard — depuis l'avertissement réel, jamais depuis le moment où il était dû.
- **Comptes silencieux** : sans contact vérifié, le compte suit son chemin sans avis — son état dit `silent` —, sauf
  si une relation a pris fin ou si la politique avertit les contacts non vérifiés.
- **Rappels** : chacun tombe sa durée avant l'effacement. Quand une tâche en a manqué plusieurs, seul le plus proche
  part.
- **Désactivation** : quand la politique la fixe, le compte est désactivé sa durée avant l'effacement.
- **Effacement** : à la date d'effacement.
- **Réactivation** : une activité postérieure à l'avertissement, la fin d'une relation après lui ou une exemption
  ramène le compte, même passé sa date d'effacement, tant que l'effacement n'a pas commencé.

Une action par décision : l'effacement d'abord, puis la désactivation, puis un rappel. Le reste attend le regard
suivant. Quand une politique modifiée déplace la prochaine vérification d'un état, la décision rend l'état avec sa
nouvelle échéance et l'action `None`, et l'exécuteur l'enregistre.

## L'exécuteur

`LifecycleRunner` exécute les décisions :

- `run($limit = 10_000)` regarde les états dus, puis les comptes inactifs, par pages de 100 sur leur identifiant,
  chaque compte une fois et `$limit` au plus. Il rend un `RunReport` : les comptes regardés, le compte de chaque
  action, les échecs par compte, et si la tâche a tout parcouru.
- `process($accountId)` regarde un compte tout de suite : après une connexion, il réactive aussitôt un compte averti.
- `keepAlive($token)` garde le compte que nomme un jeton de maintien ; voir plus bas.

Chaque action a lieu avant l'enregistrement de son état, à la révision lue — sinon `StaleLifecycleState`. Quand
l'avis, la désactivation ou l'effacement échoue, l'état reste tel quel et la tâche suivante répète l'action : une
action peut se répéter, elle ne se saute jamais. L'effaceur et le désactivateur acceptent donc un compte déjà effacé
ou déjà dans l'état demandé. Un compte en échec dans `run()` est rapporté dans `RunReport::$failures` et la tâche
continue avec les autres.

L'effacement se réserve d'abord : l'exécuteur enregistre l'état à l'étape `Erasing`, sur la révision que sa décision a
lue, puis relit le compte. Un lien de maintien ou une connexion qui a réactivé le compte entre-temps rend la réservation
périmée, et rien n'est effacé ; une activité consignée avant la réservation la libère, et le compte est réactivé. Une
fois réservé, rien ne ramène le compte — ni activité, ni exemption, ni lien de maintien —, et un effacement qui échoue
reprend au regard suivant.

Un état dont la source ne connaît plus le compte est retiré, sauf si son effacement a commencé : l'effaceur est alors
rappelé. Retirez la fiche du compte en dernier.

## Les comptes d'enfants

`AccountSnapshot::$guardians` nomme les comptes des adultes qui répondent du compte d'un enfant — ses parents, son
tuteur —, 8 au plus, et `AccountSnapshot::$wards` les comptes des enfants dont un adulte répond, 32 au plus ; jamais
le compte lui-même. La source remplit les deux côtés de chaque lien. La règle d'exemption `SharedGuardianActivity`
partage l'activité le long de ces liens : un répondant actif tient le compte de l'enfant hors de la purge, et un enfant
actif y tient ceux de ses répondants. Un compte lié est actif tant qu'il est toujours là et que son inactivité est plus
courte que celle de la politique, ou que la règle qu'on donne pour les comptes liés l'exempte — `new
ExemptTags('paying')` pour un parent qui paie, par exemple.

```php
use Phil\AccountLifecycle\ExemptTags;
use Phil\AccountLifecycle\SharedGuardianActivity;

$exemptions = [
    new ExemptTags('service', 'admin', 'paying'),
    new SharedGuardianActivity($accounts, $clock, $policy, linkedAccountRule: new ExemptTags('paying')),
];
```

L'exemption dure exactement autant que l'activité du compte lié, si bien qu'un compte gardé est averti comme si cette
activité était la sienne : quand le dernier compte lié est effacé, par le cycle de vie ou par une demande de
suppression, ou devient inactif à son tour, la tâche suivante l'avertit, et il est effacé un préavis entier plus tard,
jamais tout de suite. Un avertissement déjà parti d'un côté ou de l'autre ne décide rien : un enfant qui revient
réactive son parent averti à son regard suivant, et un parent qui revient réactive son enfant averti, avant tout autre
avis. Seule l'activité propre d'un compte compte, jamais celle qu'il emprunte — un enfant ne garde pas ses frères et
sœurs par leur parent —, si bien qu'un cycle de liens ne peut pas boucler ; chaque compte coûte un `find()` par lien.
Le lien lui-même — qui répond de qui, jusqu'à quand — appartient à l'application, `phil/delegated-accounts` par
exemple ; la source y met fin quand l'enfant n'a plus besoin de répondant.

## Le lien de maintien

Chaque avis porte un jeton de maintien : `KeepAliveTokens::issue()` signe le compte et la seconde de son
avertissement par HMAC-SHA-256, sous un contexte qui sépare les jetons d'une application de ceux d'une autre, en
base64url canonique de 395 caractères au plus. Les clés tournent : la première signe, toutes vérifient, toutes
calculées et comparées en temps constant.

Le lien mène à une page de l'application qui renvoie le jeton à `LifecycleRunner::keepAlive()` en POST — jamais sur un
GET, que suivent les analyseurs de courriel. L'exécuteur vérifie le jeton, trouve l'avertissement qu'il nomme — la même
seconde —, consigne l'activité par la source, réactive un compte désactivé et retire l'état. Un jeton qui n'est pas le
nôtre, qui nomme un avertissement plus ancien, ou qui arrive une fois le compte gardé ou son effacement commencé ne
garde rien : un lien suivi deux fois ne garde qu'une fois.

## Effacement et anonymisation

`EraseMode::Delete` est le défaut : l'effaceur supprime le compte. `EraseMode::Anonymize` demande à l'effaceur de
garder le contenu du compte sans la personne. Que le résultat soit anonymisé au sens de la loi — de façon
irréversible, par un processus consigné, réévalué avec le temps — dépend de l'application, pas de ce paquet : le
paquet ne dit jamais le compte anonymisé.

## Événements

Avec un répartiteur, l'exécuteur émet `AccountWarned`, `ReminderSent`, `AccountDeactivated`, `AccountErased` et
`AccountReactivated`, chacun avec l'identifiant du compte et des moments seulement.

Un événement part une seule fois, après l'action. Un écouteur en panne ne l'annule pas et n'est pas rappelé : mettez sur
une file ce qui ne doit pas se perdre. Le journal donné à l'exécuteur consigne le compte, l'événement et la classe de
l'erreur, jamais son message, et `RunReport::$undelivered` nomme les comptes d'une tâche. Hors d'une tâche et sans
journal, l'exception remonte à l'appelant, et l'action reste faite.
