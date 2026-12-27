<!-- phil-dev source-sha256=a4517c96c6da75a93b3b5f4edbaf25ff2b78d4570eefc9335cdd3b7bc6fe0a2a -->
# Mise à niveau

[English](UPGRADE.md)

Ce qui change d'une version de `phil/curated-lists-bundle` à la suivante, et ce qu'une application en fait. Le
[journal des modifications](CHANGELOG.fr.md) donne tous les changements.

## De la 0.1 à la 0.2

Un collaborateur donne son accord : le propriétaire d'une liste invite un membre, qui la tient une fois qu'il accepte.

### Lancer une migration

La table des collaborateurs, `phil_curated_list_collaborator` sauf si `table` en nomme une autre, gagne une colonne qui
peut être nulle, `invited_at`. Avec `doctrine/orm`, une migration générée après la montée de version l'ajoute :

```sh
bin/console doctrine:migrations:diff
bin/console doctrine:migrations:migrate
```

Sans l'ORM, écrivez une migration qui appelle `DbalCuratedListsStore::configureSchema()`, ou ajoutez vous-même la
colonne :

| Base | Requête |
|---|---|
| MySQL | `ALTER TABLE phil_curated_list_collaborator ADD invited_at DATETIME DEFAULT NULL` |
| PostgreSQL | `ALTER TABLE phil_curated_list_collaborator ADD invited_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL` |

Lancez-la avant que le nouveau code ne serve des requêtes : chaque page d'une liste lit la colonne.

Les membres qui tiennent une liste aujourd'hui gardent une `invited_at` nulle : ils restent collaborateurs, on ne leur
redemande rien, et ils peuvent quitter la liste depuis sa page.

### Prévenir les membres invités

`CollaboratorAdded` est maintenant déclenché quand le membre accepte. Un écouteur qui prévenait un membre de son ajout
écoute plutôt `CollaboratorInvited`, et l'envoie à la page de ses listes, `phil_curated_lists_index`, où il répond.

### Vos propres gabarits

- `index.html.twig` reçoit `invitations` et `declined` : une copie de l'ancien ne montre aucune invitation, et personne
  ne peut donc accepter.
- `show.html.twig` reçoit `invitations`, les membres sans réponse encore, et `joined`.

### Votre propre code

`CuratedLists::addCollaborator()` disparaît, et un magasin à vous a de nouvelles méthodes : voir le journal des
modifications de `phil/curated-lists`.
