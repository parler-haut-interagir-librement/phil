<!-- phil-dev source-sha256=bded142d03f9e93afadff4ea7fc93a807cea46bc521e6fafe3869f9ed66801f9 -->
# Stockage

Les invitations vivent dans un `InvitationStoreInterface`. Chaque changement est une seule étape atomique du magasin,
conditionnée par l'état qu'elle change.

## En mémoire

`InMemoryInvitationStore` garde les invitations dans le processus : pour les tests et les scripts. Un seul processus
l'écrit, donc chaque changement est atomique par construction ; tout se perd à la fin du processus.

## Doctrine DBAL

`DbalInvitationStore` les garde dans deux tables d'une connexion Doctrine DBAL, sur PostgreSQL, MySQL, MariaDB ou
SQLite, les moments en horodatages Unix :

| Table | Contient |
|---|---|
| `phil_invitation` | Une rangée par invitation : son genre, sa portée et la personne qui invite, ses droits en JSON, sa création et son échéance, le condensé de son adresse ou ses domaines permis, ses usages et renvois, sa révocation et son refus, et le condensé de son lien courant, unique. |
| `phil_invitation_acceptance` | Une rangée par personne qui a accepté : l'invitation et le membre, uniques ensemble, et le moment. |

Les noms sont les deuxième et troisième arguments du constructeur. `configureSchema()` ajoute les deux tables à un
schéma qui ne les a pas : celui que bâtit une migration, ou celui que génère l'ORM, depuis un écouteur de son événement
`postGenerateSchema`. Les colonnes d'identifiants se comparent octet par octet : sur MySQL et MariaDB, elles prennent
`utf8mb4_bin`.

Les écritures :

- **Accepter** se fait dans une transaction : une acceptation existante du membre est trouvée et rendue ; sinon un seul
  `UPDATE` compte l'usage là où l'invitation n'est ni révoquée ni déclinée, n'a pas expiré et a un usage restant, et la
  rangée d'acceptation s'écrit. De deux personnes qui prennent la dernière place, une gagne ; la même personne qui
  accepte dans deux requêtes à la fois est inscrite une fois.
- **Décliner**, **révoquer** et **remplacer le lien** sont chacun un seul `UPDATE` conditionnel, qui ne change rien
  quand l'invitation n'est plus dans l'état qu'il lui faut.

## Purger

```php
$invitations->purge('P30D');
```

`purge()` supprime les invitations, et leurs acceptations, expirées, révoquées ou déclinées depuis plus longtemps que la
rétention, une durée ISO 8601 : trente jours par défaut. Une tâche planifiée la lance, pour qu'une invitation terminée
ne survive pas à ce que l'application garde.
