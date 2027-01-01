<!-- phil-dev source-sha256=5e609e8b99c9ebd039036b07679ce0aba313c1c081b1b77c5f404795934c3995 -->
# Protéger des pages

## Gestes et sujets

`Gesture` nomme ce que garde une protection : `Edit`, `Move`, `Delete` et `Create`. Une page a au plus une protection
par geste ; la protéger de nouveau change cette protection. Le sujet est l'identifiant de page de l'application, de 1 à
255 octets sans caractère de contrôle. Un titre gardé de la création a pour sujet `Subject::title('main-page')`, soit
`title:main-page`, et pour geste `Create`.

## Niveaux

Un `Level` est un nom — un identifiant en minuscules d'au plus 64 caractères — et une règle de `phil/rules`.
`Level::of()` construit la règle sur les types de conditions de `phil/content-access` (`access.member`, `access.role`,
`access.feature`, `access.institution`) ajoutés aux comparaisons intégrées, ou à un registre que l'application donne :

| Protection | Règle |
|---|---|
| Semi-protection | `new Leaf('access.feature', ['feature' => 'trust:2'])`, un niveau de confiance tenu comme fonctionnalité |
| Protection complète | `new Leaf('access.role', ['roles' => ['admin']])` |
| Gardée aux soutiens | `new Leaf('access.feature', ['feature' => 'membership'])` |

`Levels` tient de 1 à 32 niveaux, du moins strict au plus strict : leur ordre seul les classe. Un niveau retiré du
catalogue se classe au-dessus de tous les autres.

## Décider

```php
$decision = $decider->decide('page:42', Gesture::Edit, Viewer::member('member-2'), ['team' => 'editors']);
```

Les règles lisent la personne, ses droits et l'instant, comme `phil/content-access` les nomme, et les faits propres à
l'application, donnés en dernier. Les droits ne sont lus que lorsqu'une règle les demande, et une fois par décision.

Chaque protection qui tient à l'instant de l'horloge est passée, la plus stricte d'abord, et chaque niveau est évalué
une fois. `ProtectionDecision::$allowed` dit si la personne peut agir ; `$protection` est la protection qui l'arrête, ou
la plus stricte quand elle passe, pour que la page puisse dire « protégée, mais vous pouvez modifier » ; `$explanation`
tient les feuilles décisives de la règle échouée. Une page sans protection donne `allowed` et aucune protection.

Une protection à un niveau retiré du catalogue refuse tout le monde, avec une explication vide.

## Protéger, changer, lever

```php
$protections->protect('page:42', Gesture::Edit, 'autoconfirmed', 'Edit war', $actor, new DateTimeImmutable('+7 days'), cascade: true);
$protections->lift('page:42', Gesture::Edit, 'Calm again', $actor);
```

La raison est rognée et tient de 1 à 500 caractères. La fin, quand elle est donnée, vient après maintenant. Seule une
protection de la modification cascade.

Personne n'écarte les autres de ce qu'il ne peut pas faire lui-même. Protéger demande au membre connecté de passer :

- le niveau des personnes qui protègent : le plus strict du catalogue, ou le niveau nommé en dernier argument de
  `Protections` ;
- le niveau posé ;
- le niveau de la protection en place, s'il y en a une, ou le niveau le plus strict quand celui-là a quitté le
  catalogue.

Lever demande le premier et le dernier. Un refus lance `ProtectionRefused`, dont `$level` nomme le niveau non passé,
avant que rien ne change.

## La cascade

Une protection de la modification posée avec `cascade: true` atteint les pages que sa page inclut. Pour décider sur une
page, le décideur demande à `InclusionsInterface` quelles pages l'incluent, puis lesquelles incluent celles-là, jusqu'à
8 niveaux et 256 pages en tout, chaque page une fois même en boucle ; puis il lit les protections de la page et de
toutes ces pages en un seul appel à `ProtectionStoreInterface::ofSubjects()`. Des pages qui incluent, seules comptent
les protections posées pour cascader. Déplacer, supprimer et créer ne suivent jamais les inclusions.

## Le journal et les événements

Chaque changement écrit une `JournalEntry` : `Protected`, `Changed`, `Lifted` ou `Expired`, avec l'instant, la raison,
le membre, le niveau, la fin et la cascade. `Protections::journalOf()` lit les lignes d'un sujet, la plus ancienne
d'abord.

Quand un répartiteur PSR-14 est donné, `PageProtected`, `ProtectionLifted` et `ProtectionExpired` ne portent que des
identifiants ; la raison reste au journal.

## La purge et l'effacement

`purgeExpired()` retire jusqu'à 500 protections échues, 1 000 au plus, les fins les plus anciennes d'abord, chacune avec
sa ligne `Expired` ; lancez-la depuis un planificateur jusqu'à ce qu'elle rende 0. Une protection échue ne tient plus,
même avant la purge.

`forgetMember('member-1', 'erased-1')` donne ce qu'une personne a posé et fait à un identifiant de remplacement, dans le
magasin et le journal : les protections restent.

Les raisons restent telles qu'elles ont été écrites, dans les protections et au journal : un nom écrit dans une raison
survit à l'effacement du membre. Demandez aux personnes qui protègent de n'y nommer personne ; une application qui doit
effacer un tel nom le fait dans son propre magasin et son propre journal.
