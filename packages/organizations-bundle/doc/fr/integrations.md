<!-- phil-dev source-sha256=7683e14983a7d2d757da4f85394c0f528385272d7fcd5bc45a9db4dcae1b22de -->
# Intégrations

## Le voter

Avec `symfony/security-core`, `OrganizationVoter` vote sur les permissions et les rôles qu'un membre détient dans une
organisation, donnée comme `Organization`, comme `OrganizationId` ou comme texte de son identifiant :

```php
$this->denyAccessUnlessGranted('organization:members.invite', $organization);
$this->denyAccessUnlessGranted('organization_role:owner', $organizationId);
```

```twig
{% if is_granted('organization:billing.pay', organization) %}…{% endif %}
```

Une permission suit les rôles du catalogue et la règle de lecture seule d'une organisation archivée. Quiconque n'est pas
connecté, n'est pas membre, ou dont l'utilisateur n'est pas un membre, se voit refuser l'accès, et le vote en donne la
raison.

Le même *voter* répond à `unit:<permission>` et à `unit_role:<role>` sur une `Unit`, son `UnitId` ou le texte de son
identifiant, les rôles d'unité détenus au-dessus de l'unité compris, comme l'explique
[Héritage des rôles](role-inheritance.md#le-voter).

Le *voter* demande à `MemberOfUser` quel membre est un utilisateur connecté. Par défaut, l'identifiant de l'utilisateur
est le membre quand c'est un identifiant stable ; une application dont les utilisateurs se connectent par adresse
courriel nomme le sien :

```php
final readonly class AccountMember implements MemberOfUser
{
    public function memberId(UserInterface $user): ?MemberId
    {
        return $user instanceof Account ? MemberId::fromString($user->subject) : null;
    }
}
```

```yaml
phil_organizations:
    member_of_user: App\Security\AccountMember
```

## L'organisation active

Un membre de plusieurs organisations choisit celle dans laquelle il agit, et peut choisir un de ses rôles pour elle :
une personne à la fois trésorière et responsable de table travaille comme trésorière seulement. Avec
`symfony/http-foundation`, `ActiveOrganization` garde ce choix dans la session :

```php
#[Route('/organizations/{id}/enter', methods: ['POST'])]
public function enter(string $id, Request $request, ActiveOrganization $active, MemberOfUser $members): Response
{
    $member = $members->memberId($this->getUser()) ?? throw $this->createAccessDeniedException();

    try {
        $active->choose(OrganizationId::fromString($id), $member, $request->request->get('role') ?: null);
    } catch (OrganizationsException) {
        throw $this->createNotFoundException();
    }

    return $this->redirectToRoute('dashboard');
}
```

`current($member)` donne l'`ActiveContext` : l'organisation, le rôle choisi, puis les rôles et les permissions qui
s'appliquent. Sans sujet, le *voter* porte sur elle :

```twig
{% if is_granted('organization:billing.pay') %}…{% endif %}
```

La session ne garde que le choix, jamais les droits :

- un rôle accordé ou retiré par quelqu'un d'autre s'applique dès la requête suivante du membre ;
- dès que le membre est parti, a été retiré ou effacé, ou a perdu le rôle choisi, `current()` oublie le choix et donne
  `null` ; l'application lui demande de choisir de nouveau, et garde ce qu'il était en train d'écrire ;
- un choix fait par un autre membre dans la même session est oublié ;
- une organisation archivée reste active, en lecture seule.

Le rôle choisi ne limite que ce qui est demandé sur l'organisation active. Une vérification qui nomme une organisation,
comme `is_granted('organization:billing.pay', organization)`, compte toujours chaque rôle que le membre y détient.

Derrière un pare-feu sans état, il n'y a pas de session : `current()` donne `null`, et `choose()` lève
`SessionNotFoundException`. Une application qui garde le choix ailleurs fait pointer l'alias `ActiveChoiceStore` vers son
propre service.

## `phil/privacy-bundle`

Quand `phil/privacy-bundle` est installé, `OrganizationsPrivacy` en est l'exportateur et l'effaceur pour le module
`organizations`, la personne concernée étant l'identifiant de membre :

- l'exportation liste les adhésions du membre — organisation, nom, rôles, comment et quand il a adhéré —, ses
  retraits, ses adhésions à des équipes et les invitations qu'il a créées, avec leurs utilisations et le moment où
  chacune a été révoquée ;
- l'effacement retire ses adhésions et ses adhésions à des équipes, révoque les invitations qu'il a créées et qui
  pouvaient encore servir, et l'oublie comme créateur des autres ; le rapport dit `deleted` pour les adhésions, les
  rôles, les retraits et les adhésions à des équipes, `pseudonymised` pour les invitations. Effacer deux fois ne
  change rien de plus.

Un droit de la personne n'est jamais refusé au nom de l'organisation : le dernier propriétaire est effacé lui aussi, et
`OrganizationLeftWithoutOwner` est émis pour qu'un opérateur nomme un nouveau propriétaire ;
`phil:organizations:check-owners` échoue tant qu'aucun n'est nommé. Le même effacement est `MemberErasure::erase()`.

## `phil/access-bundle`

Quand `phil/access-bundle` est enregistré — ou avec `access.enabled: true` —, le bundle ajoute les organisations à son
modèle d'accès et publie les adhésions et les rôles comme tuples de `phil/resource-permissions`, dans la transaction de
chaque changement :

```text
organization: owner, admin, member, billing, … = [member]
team:         organization = [organization]; maintainer, member, reviewer, … = [member]
unit:         organization = [organization]; parent = [unit]; manager, member, instructor, … = [member] or <role> from parent
```

| Changement | Tuples |
|---|---|
| Un membre adhère avec des rôles | `organization:<id>#<role>@member:<id>` pour chaque rôle |
| Les rôles d'un membre changent | les rôles retirés supprimés, les rôles accordés écrits |
| Un membre part | les tuples de ses rôles supprimés |
| Une équipe est créée | `team:<id>#organization@organization:<id>` |
| Un membre rejoint une équipe, change de rôles, la quitte | `team:<id>#<role>@member:<id>`, de la même façon |
| Une équipe est supprimée | chaque tuple de l'équipe |
| Une unité est créée | `unit:<id>#organization@organization:<id>`, et `unit:<id>#parent@unit:<id>` sous un parent |
| Une unité se déplace | son tuple `parent` réécrit : l'ancien supprimé, le nouveau écrit, aucun pour une racine |
| Un membre rejoint une unité, change de rôles d'unité, la quitte | `unit:<id>#<role>@member:<id>`, de la même façon |

Les tuples passent par le magasin de `phil/access-bundle`, dans la partition de sa portée : avec `partition: tenant`, ils
sont écrits dans le locataire actif. Ils sont écrits avant que le changement soit validé : un changement dont les tuples
ne peuvent pas être écrits — fait hors de tout locataire, par exemple — est refusé en entier, et un retrait ne laisse
jamais de droits derrière lui. Avec les deux bundles sur la même `connection`, le défaut, le changement et ses tuples
sont validés ensemble. Sur deux connexions, un échec de la validation elle-même peut laisser les tuples en avance sur les
adhésions ; `phil:organizations:sync-access` les ramène.

Un effacement n'a besoin d'aucun locataire : avec les tuples dans une table, il retire les rôles du membre dans chaque
partition, même ceux qu'aucune adhésion n'explique plus. Avec un autre magasin de tuples, l'application fait pointer
l'alias `Phil\AccessBundle\Application\Contract\SubjectErasure` vers son propre service ; sans lui, l'effacement suit les
règles de tout autre changement.

[`phil:organizations:sync-access`](console.md#philorganizationssync-access) compare les tuples d'une organisation à ses
adhésions, écrit ceux qui manquent et supprime ceux que rien n'explique. Une application s'appuie sur eux dans son propre contributeur de modèle :

```php
$types['page'] = $types['page']->with([
    'organization' => Rewrite::direct('organization'),
    'editor' => Rewrite::fromRelated('organization', 'admin'),
]);
```

### Les unités dans le modèle d'accès

Un rôle d'unité vaut dans son unité et dans chaque unité en dessous, comme l'explique [Héritage des
rôles](role-inheritance.md), et le modèle d'accès dit la même chose : chaque rôle d'unité est une relation donnée aux
membres directement **ou** détenue par `parent`, de sorte qu'un gestionnaire de Sales est `manager` de East et de chaque
unité en dessous, et qu'un déplacement de East sous Support la sort de leur portée dans la même écriture. Les relations
d'une unité suivent les rôles de `unit_roles` ; un rôle d'unité nommé `organization` ou `parent` arrête le conteneur.
Une relation propre à l'application s'appuie sur elles :

```php
$types['course'] = $types['course']->with([
    'unit' => Rewrite::direct('unit'),
    'assign' => Rewrite::fromRelated('unit', 'instructor'),    // instructors of the unit and of the units above it
]);
```

Un arbre compte seize niveaux de profondeur au plus, dans les 32 relations suivies l'une dans l'autre du `Budget` par
défaut de `phil/resource-permissions`. Les rôles d'organisation qui accordent `units.manage` ne sont pas réécrits dans
les relations d'unité : une relation de l'application qui doit les atteindre nomme `fromRelated('organization',
'admin')` à côté de celle de l'unité. Une unité archivée garde ses tuples, comme le fait une organisation archivée ;
`UnitAccess` et le *voter* la refusent, et une vérification par le modèle d'accès lit elle-même si l'unité est archivée.

Les unités restent hors du modèle d'accès avec `access.unit_kind: null`, ou quand le magasin ne garde aucune unité.

### Les noms des genres

Les genres s'appellent `organization`, `team` et `unit`, à moins que `access.organization_kind`, `access.team_kind` et
`access.unit_kind` n'en disent autrement ; un genre déjà présent dans le modèle arrête le conteneur. Les identifiants de
membre suivent la règle du `MemberId` de `phil/access-bundle`.

## `phil/reporting-bundle`

Quand `phil/reporting-bundle` est installé, `ReportingUnitDirectory` est le `UnitDirectory` que lisent ses rapports de
formation : le chemin d'une unité depuis sa racine, par `UnitTree::unit()` et `UnitTree::ancestors()`, chaque unité étant
nommée par son identifiant et son nom. Le rapport des heures et des coûts de formation place alors chaque unité sous son
parent, additionne les unités en dessous d'elle et garde une unité archivée à sa place. Un texte qui n'est pas un
identifiant d'unité, ou une unité que l'arbre ne connaît pas, n'a pas de chemin : le rapport la montre seule, nommée par
son identifiant.

Une application qui fait de `Phil\ReportingBundle\Application\Contract\UnitDirectory` un alias vers un service à elle le
conserve. Avec un entrepôt qui ne garde aucune unité, l'adaptateur est omis et les rapports nomment chaque unité seule.
Quel apprenant appartient à quelle unité, c'est au système d'apprentissage de le dire : phil/courses-bundle y répond à
partir du même arbre.

## `phil/audit-bundle`

`ActedOnBehalf` et chaque autre événement portent les identifiants qu'enregistre une piste d'audit : un écouteur les
ajoute à la piste de `phil/audit-bundle`, le véritable auteur à côté de l'organisation.
