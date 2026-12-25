<!-- phil-dev source-sha256=b90b00cad76f5bb269285b0733809cae0a4969d8ebe88d59fd33ca9fd36d2f43 -->
# Mise à niveau

## De la 0.4 à la 0.5

Un stockage de l'application qui implémente `UnitStore` ajoute `activeChildNamed()`, que `Units::findOrCreate()` appelle
une fois l'organisation verrouillée : la première unité active, par chemin, qui porte exactement le nom directement sous
le parent.

Avec `phil/access-bundle` enregistré et `access.enabled` laissé à `null`, les organisations, les équipes et les unités
rejoignent maintenant son modèle, et leurs adhésions et rôles s'écrivent comme tuples : avant, seul
`access.enabled: true` le faisait. Donc, sauf si l'option était déjà réglée :

- **Les tuples de ce qui est déjà là.** Ils s'écrivent au fil des changements ; les adhésions d'avant la mise à niveau
  n'en ont aucun. Un script ponctuel écrit, par le `RelationWriter` de `phil/access-bundle`, ceux que liste
  [Intégrations](integrations.md#philaccess-bundle) pour chaque organisation, équipe et unité. Tant qu'il n'a pas tourné,
  les propriétaires et les administrateurs de ces organisations n'ont aucune relation sur elles.
- **Les genres.** Une application qui déclarait `organization`, `team` ou `unit` dans son propre contributeur de modèle
  les retire, ou nomme autrement ceux du bundle avec `access.organization_kind`, `access.team_kind` et
  `access.unit_kind` ; sinon, le conteneur s'arrête.
- **Pour ne rien changer**, réglez `access.enabled: false`.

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
