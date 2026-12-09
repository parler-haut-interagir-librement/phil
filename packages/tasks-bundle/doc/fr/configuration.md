<!-- phil-dev source-sha256=17a4f2b739bd6f345f7cc57fa01ddeccc5040bd42e4058946447ee61d799472c -->
# Configuration

```yaml
# config/packages/phil_tasks.yaml
phil_tasks:
    enabled: true
    store: doctrine
    connection: default
    policy: App\Tasks\TeamPolicy
    target_types: [session, room, equipment, supplier]
    max_boards_per_team: 100
    max_tasks_per_board: 1000
```

| Option | Par défaut | Ce qu'elle fait |
|---|---|---|
| `enabled` | `true` | Inscrit les services du bundle. |
| `store` | `doctrine` | Où les tableaux et les tâches sont gardés : `doctrine`, ou `memory` pour les tests. |
| `connection` | `default` | La connexion Doctrine DBAL des tables. |
| `policy` | `null` | Le service, un `TeamPolicyInterface`, qui dit qui fait partie d'une équipe et qui la gère ; à null, chaque membre fait partie de chaque équipe et la gère. |
| `target_types` | `[]` | Les types de cibles auxquels les tâches se lient, chacun de 1 à 64 lettres ASCII minuscules, chiffres, `.`, `_` ou `-`, commençant par une lettre ; tous les types quand la liste est vide. |
| `max_boards_per_team` | `100` | Le plus de tableaux qu'une équipe garde, archivés compris, de 1 à 1 000. |
| `max_tasks_per_board` | `1000` | Le plus de tâches qu'un tableau contient, faites comprises, de 1 à 10 000. |

## Les bornes qui ne changent pas

| Borne | Valeur |
|---|---|
| Colonnes d'un tableau | 1 à 20, au moins une pas faite |
| Limite de travail en cours d'une colonne | 1 à 999, ou aucune ; aucune sur une colonne faite |
| Responsables d'une tâche | 20 |
| Liens d'une tâche | 20 |
| Éléments d'une liste de vérification | 50 |
| Lignes d'une liste | 1 à 200 |
| Nom de tableau, nom de colonne, titre, élément | 100, 50, 200 et 200 caractères |
| Description | 10 000 caractères, sauts de ligne permis |
