<!-- phil-dev source-sha256=c72e5f6aedddf78f63059b8b8ebe9e657e092227506deb9fb136aabf67323c07 -->
# Groupes d'accès

Un groupe d'accès rassemble des membres qui obtiennent le même accès : les soutiens d'un projet, les participants
d'une cohorte, les nouveaux membres d'un site. Chacun est déclaré dans la configuration avec les points d'entrée qu'il
accepte et, quand ses adhésions se terminent d'elles-mêmes, leur durée :

```yaml
phil_access:
    groups:
        supporters: { entry_points: [purchase, invitation], duration: P1M }
        cohort-2027: { entry_points: [bulk, automation], duration: P6M }
        newcomers: { entry_points: [default] }
```

| Point d'entrée | Un membre arrive |
|---|---|
| `purchase` | en achetant un produit, une offre, un palier de don |
| `invitation` | par une invitation personnelle ou un lien d'invitation |
| `bulk` | ajouté par un administrateur, seul ou avec beaucoup d'autres |
| `automation` | par une règle du site : une automatisation, un flux de travail |
| `default` | comme nouveau membre, dès sa première visite |

`Application\AccessGroups` fait entrer et sortir les membres :

```php
$until = $groups->join('supporters', MemberId::of('01JABC'), EntryPoint::Purchase); // ?DateTimeImmutable
$groups->leave('supporters', MemberId::of('01JABC'));
$groups->joinDefaults(MemberId::of('01JNEW'));     // every group with the default entry point
$groups->groupsOf(MemberId::of('01JABC'));         // list<string>
$groups->members('supporters', limit: 100);        // list<Membership>
```

Un point d'entrée que le groupe n'accepte pas est refusé. Entrer de nouveau fait recommencer la durée : un achat
renouvelé prolonge l'accès. Entrer envoie `MemberJoinedGroup` et sortir `MemberLeftGroup`, avec des identifiants
seulement ; une adhésion qui se termine d'elle-même ne déclenche aucun événement.

Les mois et les années d'une durée se comptent au calendrier, dans le fuseau du service d'horloge : `P1M` à partir du
31 janvier 2027 finit le 28 février, le dernier jour d'un mois plus court, comme les périodes de facturation de
`phil/commerce-subscription-bundle`, et `P1Y` à partir du 29 février finit le 28 février. Les jours et les heures
s'ajoutent ensuite : `P1M1D` à partir du 31 janvier finit le 1er mars. Écrivez `P30D` pour des adhésions de même longueur
quel que soit le mois.

Chaque entrée compte à partir du moment où elle est faite. Une adhésion d'un mois renouvelée le 28 février finit le
28 mars, et non le 31 : un site qui vend des abonnements garde leur propre fin.

Un groupe est ensuite un bénéficiaire comme un membre : un élément partagé avec lui, un espace dont il est membre ou
administrateur.

## Retirer un groupe

Retirer un groupe de la configuration arrête les nouvelles entrées et les nouveaux partages, et ne ferme rien : ses
membres gardent ce qui a été partagé avec lui. `leave()`, `members()` et `unshare()` acceptent un groupe que le site ne
déclare plus, pour qu'on puisse le vider avant ou après ; un groupe à durée se vide aussi de lui-même.
