<!-- phil-dev source-sha256=5b59eff9288629a38a622e75c219b0a0c50b2d95ad3e8f3a322a1f71c1f65f52 -->
# Groupes

`Phil\GroupsBundle\Application\Groups` crée, révise et supprime des groupes et change leurs adhésions.
`Phil\GroupsBundle\Application\GroupPages` lit ce que montre une page. Les membres sont des identifiants stables de
l'application — jamais des adresses courriel — de 1 à 191 octets d'UTF-8 imprimable.

## Un groupe

| Champ | Règle |
|---|---|
| Identifiant | Un ULID que le bundle donne. Il nomme aussi l'espace du groupe : `Groups::space($id)`, du genre `group`. |
| Slug | De 1 à 64 lettres minuscules, chiffres ou `-` intérieurs, unique. |
| Nom | De 1 à 120 caractères sur une seule ligne. |
| Description | Jusqu'à 10 000 octets ; sauts de ligne et tabulations gardés, `\r\n` lu comme `\n`. |
| Visibilité | `Visibility::Public`, `Unlisted`, `Private` ou `Secret`. |
| Façon d'adhérer | `JoinPolicy::Open`, `Request` ou `Invitation`. |

```php
$group = $groups->create($creator, 'chess-club', 'Chess club', 'Tuesday evenings.', Visibility::Private, JoinPolicy::Request);
$groups->revise($group->id(), $organizer, 'chess-club', 'Chess and go', '', Visibility::Public, JoinPolicy::Open);
$groups->delete($group->id(), $organizer);
```

`create()` interroge d'abord la politique de création ; un refus lance `ActionNotAllowed` avec la raison de la
politique. Le créateur devient le premier organisateur, et l'espace du groupe active les `default_modules`. Un slug déjà
utilisé lance `SlugTaken`. `delete()` retire les adhésions, les rencontres et leurs présences, et oublie l'espace.

Les deux se font en entier ou pas du tout. Un magasin des espaces sur une autre connexion ne suit pas : un échec peut y
laisser les modules d'un groupe qui n'existe pas, que rien ne montre.

## Visibilité

| Visibilité | Répertoire | Fiche pour un étranger au groupe | Contenu pour un étranger au groupe |
|---|---|---|---|
| Publique | Répertoriée | Montrée | Montré |
| Non répertoriée | Non répertoriée | Montrée | Montré |
| Privée | Répertoriée | Montrée | Membres seulement |
| Secrète | Non répertoriée | Introuvable | Membres seulement |

La fiche est le nom, la description et la façon d'adhérer. Une personne qui a fait une demande ou qui a été invitée voit
la fiche d'un groupe secret, jamais son contenu. Partout où un groupe secret est caché, il est signalé comme introuvable
(`GroupNotFound`) plutôt qu'interdit, afin que son existence ne fuie pas.

## Adhérer

| Façon d'adhérer | `join()` donne |
|---|---|
| Ouverte | Une adhésion active. |
| Sur demande | Une demande ; redemander donne la même demande. Un organisateur ou un coorganisateur appelle `approve()`. |
| Sur invitation | `MembershipRefused`, sauf si la personne a été invitée par `invite()` : alors une adhésion active. |

`invite()` sur une personne qui a fait une demande approuve la demande. `leave()` laisse une personne partir, retirer
sa demande ou refuser une invitation. `remove()` laisse un organisateur ou un coorganisateur retirer un membre, refuser
une demande ou retirer une invitation.

## Rôles

| Rôle | Peut |
|---|---|
| `organizer` | Tout ce qui suit, et réviser ou supprimer le groupe, donner des rôles, retirer un coorganisateur ou un autre organisateur. |
| `co_organizer` | Inviter, approuver, retirer des membres ; planifier des rencontres par défaut. |
| `member` | Participer, comme les modules de l'espace le permettent. |

`changeRole()` est réservé aux organisateurs, sur des membres actifs. Un groupe garde au moins un organisateur : le
dernier ne part pas, n'est pas retiré et ne se démet pas (`LastOrganizer`) ; faites d'abord d'un autre membre un
organisateur, ce qui est la façon dont le groupe change de mains.

Deux changements d'un même groupe se font l'un après l'autre : la règle tient donc quand deux organisateurs partent en
même temps. Appelez le service hors d'une transaction à vous : sur MySQL et MariaDB, une transaction qui a déjà lu garde
son ancienne vue.

`roleOf()` donne le rôle d'un membre actif et null pour toute autre personne. `allows($groupId, $member, $permission)`
demande à l'espace du groupe si le rôle du membre détient une permission d'un module actif ; une personne qui n'est pas
membre actif n'en détient aucune.

## Oublier une personne

`forgetMember($member)` retire chaque adhésion de la personne et chaque ligne de présence, et retourne les identifiants
des groupes restés sans organisateur. Chacun de ceux-ci diffuse aussi `GroupOrphaned`, pour que l'administration nomme
un nouvel organisateur. Les groupes et les rencontres que la personne a créés, les invitations qu'elle a envoyées et les
présences qu'elle a notées restent, et nomment `deleted-member` à sa place.

`export($member)` donne les adhésions d'une personne — groupe, rôle, statut, date du dernier changement et date
d'arrivée — et les présences notées pour elle, sans dire qui l'a invitée ni qui les a notées. Quand
phil/privacy-bundle est installé, `GroupsPrivacy` fait les deux
dans les demandes d'accès et d'effacement d'une personne, comme module `groups`, sans rien configurer.

## La page et le répertoire

```php
$page = $pages->page('chess-club', $viewer); // $viewer is null for a visitor signed out
$page->contentVisible; // whether to show the tabs and the content
$page->tabs;           // the tabs of the active modules, empty when the content is hidden
$page->memberCount;
$page->role();         // the viewer's role, when an active member
$page->canJoin();      // whether to offer "Join" or "Ask to join"
$page->managesMembers();

$pages->directory(50, 0);                 // public and private groups, by name
$pages->members($groupId, $viewer, 50, 0); // organizers first, for whoever sees the content
$pages->requests($groupId, $viewer);       // the requests, for organizers and co-organizers; empty for anyone else
```

Chaque liste retourne de 1 à 200 lignes.

## Événements

Chaque changement est diffusé comme un événement PSR-14 qui ne porte que des identifiants : `GroupCreated`,
`GroupDeleted`, `GroupOrphaned`, et `MembershipChanged` avec un `MembershipChange` — `joined`, `requested`, `invited`,
`approved`, `role_changed`, `left`, `removed` ou `forgotten` — et le membre qui a agi quand ce n'était pas la personne.
