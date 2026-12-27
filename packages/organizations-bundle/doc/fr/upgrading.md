<!-- phil-dev source-sha256=cb461aacb4df149c139245d2c892fa078a08104cae99c212a9104552cc52775d -->
# Mise à niveau

## De la 0.5 à la 0.6

Une personne qu'un membre retire ne revient plus d'elle-même, par aucune invitation ni par le domaine vérifié : voir
[Une personne qui revient](members-and-roles.md#une-personne-qui-revient).

- **Une table.** `phil_organization_removal` garde les retraits. Créez-la avant que la nouvelle version tourne : sans
  elle, retirer un membre, accepter une invitation, adhérer par le domaine et effacer un membre échouent.
  `doctrine:migrations:diff` écrit la migration avec l'ORM ; sans lui, une migration appelle
  `OrganizationTables::upgrade()`, qui n'ajoute que cette table à une base de données de la 0.5 : voir
  [Installation](installation.md#les-tables). Le retour en arrière est `DROP TABLE phil_organization_removal`.
- **Les retraits d'avant.** Ils n'ont pas laissé de trace : ces personnes peuvent encore revenir, sauf si les
  invitations ouvertes sont révoquées.
- **Une raison et un refus de plus.** `InvitationNotUsable::$reason` peut valoir `removed`, et `DomainJoinRefused` est
  levée pour une personne retirée.
- **Inviter une personne retirée.** Une nouvelle invitation ne la laisse plus revenir : quelqu'un qui détient
  `members.manage` appelle d'abord `Members::liftRemoval()`, ou l'ajoute par `Members::add()`. Offrez-le là où
  l'application retire des membres.
- **Effacer des données personnelles** supprime aussi la trace du retrait : fermez le compte, ou tenez le refus dans
  l'application.
- **Un stockage de l'application** ajoute `removal()`, `removals()`, `removalsOf()`, `saveRemoval()` et
  `deleteRemoval()` à son `OrganizationStore`.

## De la 0.4 à la 0.5

Un stockage de l'application ajoute deux méthodes :

- **`OrganizationStore::addOrganization()`** insère une nouvelle organisation et n'en écrase jamais une :
  `OrganizationExists` quand son identifiant est pris, `SlugTaken` quand son *slug* l'est. La transaction où elle
  s'exécute reste utilisable après l'un ou l'autre.
- **`UnitStore::activeChildNamed()`**, que `Units::findOrCreate()` appelle une fois l'organisation verrouillée : la
  première unité active, par chemin, qui porte exactement le nom directement sous le parent.

Quelques réponses changent :

- `Organizations::create()` lève `OrganizationExists` quand l'identifiant donné est déjà celui d'une organisation ; elle
  l'écrasait et faisait de l'appelant son propriétaire.
- `Teams::permissions()` n'en donne aucune dans une organisation archivée, ni à quelqu'un qui n'en est plus membre.
- `MemberErasure::erase()` ouvre une transaction par organisation, puis une pour les invitations, au lieu d'une seule. Un
  effacement interrompu se relance.
- Quand un écouteur lève une exception, les autres événements du changement partent quand même, puis la première erreur
  est levée.

Avec `phil/access-bundle` enregistré et `access.enabled` laissé à `null`, les organisations, les équipes et les unités
rejoignent maintenant son modèle, et leurs adhésions et rôles s'écrivent comme tuples : avant, seul
`access.enabled: true` le faisait. Donc, sauf si l'option était déjà réglée :

- **Les tuples de ce qui est déjà là.** Ils s'écrivent au fil des changements ; les adhésions d'avant la mise à niveau
  n'en ont aucun. `bin/console phil:organizations:sync-access --all` les écrit ; avec les tuples partitionnés par
  locataire, nommez les organisations de chaque locataire : voir [Console](console.md#philorganizationssync-access). Tant
  qu'elle n'a pas tourné, les propriétaires et les administrateurs de ces organisations n'ont aucune relation sur elles.
- **Les genres.** Une application qui déclarait `organization`, `team` ou `unit` dans son propre contributeur de modèle
  les retire, ou nomme autrement ceux du bundle avec `access.organization_kind`, `access.team_kind` et
  `access.unit_kind` ; sinon, le conteneur s'arrête.
- **Pour ne rien changer**, réglez `access.enabled: false`.

Si l'option était déjà réglée, lancez aussi la commande : un retrait dont les tuples n'avaient pas pu être écrits
laissait les droits du membre en place, et rien ne les a retirés depuis. Les tuples s'écrivent maintenant dans la
transaction du changement, et non plus par des écouteurs de ses événements : un changement fait hors de tout locataire
est refusé en entier.

## De la 0.2 à la 0.3

La 0.3 publie les unités dans le modèle d'accès de `phil/access-bundle`, comme le sont les organisations et les
équipes. Rien ne change sans ce bundle. Avec lui :

- **Un genre.** `unit` rejoint `organization` et `team` dans le modèle. Une application dont le modèle contient déjà un
  genre nommé `unit` nomme autrement les unités avec `access.unit_kind`, ou les exclut avec `access.unit_kind: null` ;
  sinon, le conteneur s'arrête. Un rôle d'unité nommé `organization` ou `parent` l'arrête aussi.
- **Les tuples des unités déjà là.** Les tuples s'écrivent comme les unités et les adhésions aux unités changent ; les
  unités créées avant la mise à niveau n'en ont aucun. Un script ponctuel lit `UnitTree::units()` et
  `UnitTree::members()` de chaque organisation et écrit `unit:<id>#organization`, `unit:<id>#parent` et chaque rôle
  d'unité par le `RelationWriter` de `phil/access-bundle`, comme les liste
  [Intégrations](integrations.md#philaccess-bundle).
- **Un constructeur.** `OrganizationRelations` prend les rôles d'unité et le genre des unités après le genre des
  équipes ; sans rôles d'unité, les unités restent hors du modèle.

## De la 0.1 à la 0.2

La 0.2 ajoute les unités d'une organisation. Rien de ce qu'une application appelle ne change de sens, mais quelques
points changent :

- **Deux tables.** `phil_organization_unit` et `phil_organization_unit_member` s'ajoutent aux six tables de la 0.1. La
  recette de la 0.2 copie `migrations/Version20261120000000.php`, qui les crée ; sans la recette, une migration appelle
  `OrganizationTables::upgrade()`, ou `doctrine:migrations:diff` l'écrit avec l'ORM — voir
  [Installation](installation.md#les-tables). `down()` supprime les deux tables.
- **Une permission intégrée.** `units.manage` rejoint `Permission::BUILT_IN` : les propriétaires et les administrateurs
  la détiennent, et avec elle chaque permission d'unité dans chaque unité. Une application qui liste les permissions
  d'`admin`, ou qui garde une copie de `BUILT_IN`, en voit une de plus.
- **Un magasin propre à l'application.** Un service nommé dans `store` qui n'implémente que `OrganizationStore` continue
  de fonctionner, sans unités : les unités, `UnitTree`, `UnitAccess` et leurs pages sont laissés de côté. Pour conserver
  des unités, il implémente aussi `UnitStore`, sur les mêmes transactions, et son `deleteMembership()` supprime les
  adhésions du membre aux unités de cette organisation.
- **Les constructeurs.** `Members`, `MemberErasure` et `OrganizationsPrivacy` prennent un `UnitStore` facultatif en
  dernier, et `OrganizationVoter` un `UnitAccess` facultatif ; une application qui les construit à la main les leur
  passe pour annoncer et exporter les adhésions aux unités, et pour voter sur les unités.
- **Les routes des pages.** La recette de la 0.2 importe `config/routes/units.php` sous `/admin/organizations`. Une
  application qui dessine ses propres écrans supprime `config/routes/phil_organizations.yaml` ; les pages exigent aussi
  les recettes `Badge`, `Button`, `Input`, `Select`, `Table` et `Tree` du kit.
- **Le jeton CSRF.** Le bundle déclare `phil_organizations_units` parmi les identifiants de jetons sans état de
  FrameworkBundle.
