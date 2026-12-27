<!-- phil-dev source-sha256=3b6ded7b9444cd27898d9c2791d8477caa54aa2e0dc29f2bd7ceae9849eff9a6 -->
# Événements

Chaque changement s'exécute dans une seule transaction du magasin, et ses événements sont émis par le répartiteur PSR-14
**une fois la transaction validée** : un écouteur n'entend jamais parler d'un changement annulé. Quand l'application
enveloppe un appel dans une transaction à elle sur la même connexion, les événements sont émis au retour de la partie du
bundle.

Les événements ne portent que des identifiants et des noms de rôle — jamais un nom, une adresse ou un jeton —, de sorte
qu'ils peuvent aller tels quels dans un journal, une piste d'audit ou un bus de messages. Un écouteur lit le reste dans
le magasin.

| Événement | Émis quand | Porte |
|---|---|---|
| `OrganizationCreated` | Une organisation est créée | organisation, premier propriétaire |
| `OrganizationRenamed` | Elle est renommée, son *slug* changé ou non | organisation, acteur |
| `OrganizationArchived`, `OrganizationRestored` | Elle est archivée, ou restaurée | organisation, acteur |
| `OrganizationDomainChanged` | Son domaine vérifié est consigné, changé ou retiré | organisation, acteur |
| `OrganizationLeftWithoutOwner` | L'effacement de son dernier propriétaire l'a laissée sans aucun | organisation |
| `MemberJoined` | Un membre adhère | organisation, membre, rôles, comment (`JoinMethod`), acteur quand quelqu'un l'a ajouté |
| `MemberRolesChanged` | Les rôles d'un membre changent | organisation, membre, rôles précédents, rôles, acteur |
| `MemberLeft` | Un membre part, est retiré ou effacé | organisation, membre, rôles détenus, pourquoi (`LeaveReason`), acteur quand quelqu'un l'a retiré |
| `RemovalLifted` | Une personne retirée peut de nouveau revenir d'elle-même | organisation, membre, acteur |
| `TeamCreated`, `TeamDeleted` | Une équipe est créée, ou supprimée | organisation, équipe, acteur |
| `TeamMemberAdded` | Un membre rejoint une équipe | organisation, équipe, membre, rôles d'équipe, acteur |
| `TeamMemberRolesChanged` | Les rôles d'équipe d'un membre changent | organisation, équipe, membre, rôles précédents, rôles, acteur |
| `TeamMemberRemoved` | Un membre quitte une équipe, ou quitte l'organisation | organisation, équipe, membre, rôles d'équipe détenus, acteur quand quelqu'un l'a retiré |
| `UnitCreated` | Une unité est créée | organisation, unité, parent ou `null`, acteur |
| `UnitRenamed` | Elle est renommée | organisation, unité, acteur |
| `UnitMoved` | Une unité se déplace, avec les unités qui sont en dessous | organisation, unité, parent précédent, parent, acteur |
| `UnitArchived`, `UnitRestored` | Une unité est archivée, ou restaurée, avec les unités en dessous | organisation, unité, chaque unité archivée ou restaurée avec elle, acteur |
| `UnitMemberAdded` | Un membre rejoint une unité | organisation, unité, membre, rôles d'unité, acteur |
| `UnitMemberRolesChanged` | Les rôles d'unité d'un membre changent | organisation, unité, membre, rôles précédents, rôles, acteur |
| `UnitMemberRemoved` | Un membre quitte une unité, ou quitte l'organisation | organisation, unité, membre, rôles d'unité détenus, acteur quand quelqu'un l'a retiré |
| `InvitationCreated` | Une invitation est créée | organisation, invitation, acteur |
| `InvitationAccepted` | Une invitation est utilisée | organisation, invitation, membre |
| `InvitationRevoked` | Une invitation est révoquée, ou son créateur est effacé | organisation, invitation, acteur quand quelqu'un l'a révoquée |
| `ActedOnBehalf` | Un membre a agi au nom de l'organisation | organisation, véritable auteur, action, instant |

Ils se trouvent dans `Phil\OrganizationsBundle\Domain\Event`. Avec le répartiteur d'événements de Symfony, un écouteur
est un écouteur ordinaire :

```php
#[AsEventListener]
public function __invoke(MemberJoined $event): void
{
    $this->welcome->send($event->memberId, $event->organizationId);
}
```
