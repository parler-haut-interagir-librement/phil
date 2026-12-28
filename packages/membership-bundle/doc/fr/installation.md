<!-- phil-dev source-sha256=cb9882a727d1cdc86a2d82f13a2976691ac9f24f097832b90e34e7e9140d80ce -->
# Installation

```sh
composer require phil/membership-bundle
```

Enregistrez ensuite le bundle dans `config/bundles.php`, après DoctrineBundle :

```php
Phil\MembershipBundle\PhilMembershipBundle::class => ['all' => true],
```

Le paquet exige PHP 8.5 ou plus récent, Symfony 8.2 ou plus récent et Doctrine ORM 3.8 ou plus récent. Sans
DoctrineBundle, le bundle n'enregistre aucun service : une application qui stocke les adhésions autrement les déclare
elle-même, avec son propre `MembershipRepository`.

## Les tables

Avec DoctrineBundle, le bundle mappe ses modèles du Domain — `phil_membership`, `phil_membership_attached` et
`phil_membership_use` — et Doctrine Migrations les génère avec celles de l'application :

```sh
bin/console doctrine:migrations:diff
```

### Collation des clés

Sur MySQL et MariaDB, dont les collations par défaut ignorent la casse et les accents, les membres, les bénéficiaires,
la référence d'une source et celle d'un usage prennent `utf8mb4_bin`, que `BinaryKeysListener` pose sur le mappage :
`ann` ne détient jamais l'adhésion d'`Ann`, et la commande `a-1` n'est pas la commande `A-1`. PostgreSQL et SQLite
comparent déjà ces identifiants octet par octet.

### Mise à niveau depuis 0.1

Jusqu'à la 0.2, ces colonnes gardaient sur MySQL et MariaDB la collation par défaut de la connexion.
`doctrine:migrations:diff` écrit la migration qui les amène à `utf8mb4_bin` ; exécutez-la avec
`doctrine:migrations:migrate`. Elle a été essayée sur MySQL 8.4 et MariaDB 11.8. Le serveur réécrit les tables et
retient les écritures pendant ce temps : choisissez un moment calme si l'une est grande. Chaque ligne est gardée. Sur
PostgreSQL et SQLite, le diff n'a rien à écrire.

**Ce que la collation avait déjà confondu reste à réparer.** Quand `Ann` détenait une adhésion, `ann` était en règle
grâce à elle, et l'export de l'une donnait les adhésions de l'autre. Un renouvellement ou une annulation pour la
commande `a-1` touchait aussi les adhésions de `A-1` : vérifiez les adhésions dont les références diffèrent par la
casse. La liste des membres en règle ne donnait que l'une des deux.

`utf8mb4_bin` ignore les espaces qui terminent un texte. Le bundle compare les membres et les références des sources
avec leur longueur : `ann` suivi d'une espace n'a jamais ce qui est à `ann` ; une adhésion ne rattache que l'un des
deux, et ne compte qu'un de deux usages dont les références diffèrent ainsi. Si les tables portent déjà les deux, la
migration s'arrête sur `Duplicate entry` sans perdre de ligne ; trouvez-les avant, supprimez celles qui ont les espaces,
puis relancez-la :

```sql
SELECT membership_id, RTRIM(member) FROM phil_membership_attached
GROUP BY membership_id, BINARY RTRIM(member), RTRIM(member) HAVING COUNT(*) > 1;
SELECT membership_id, RTRIM(usage_ref) FROM phil_membership_use
GROUP BY membership_id, BINARY RTRIM(usage_ref), RTRIM(usage_ref) HAVING COUNT(*) > 1;
```

## L'adresse de la carte de membre

L'adresse qu'ouvre le code QR d'une carte de membre s'importe sous le préfixe que choisit l'application :

```yaml
# config/routes/phil_membership.yaml
phil_membership:
    resource: '@PhilMembershipBundle/config/routes.php'
    prefix: /membership
```

L'application dessine elle-même le code QR, avec phil/qr-code-bundle par exemple :

```twig
{{ qr_code(url('phil_membership_card', {code: membership.cardCode})) }}
```

## Paquets facultatifs

| Paquet | Ce qu'il ajoute |
|---|---|
| phil/commerce-subscription-bundle | Requis : ses événements accordent et prolongent les adhésions que paient ses offres. |
| symfony/console | La commande `phil:membership:remind-renewals`. |
| phil/privacy-bundle | Les adhésions dans la demande d'accès d'un membre. |
