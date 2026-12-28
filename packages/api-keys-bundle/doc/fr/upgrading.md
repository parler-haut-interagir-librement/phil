<!-- phil-dev source-sha256=3940a6a6a9a675d3e0713c3c9ce592e5f7c3861f612812e6e08a1dccf30fc691 -->
# Mise à niveau

## De 0.4 à 0.5

**La migration de MySQL et MariaDB.** Jusqu'à la 0.5, la colonne gardait sur MySQL et MariaDB la collation par défaut de
la connexion. `doctrine:migrations:diff` écrit la migration qui l'amène à `utf8mb4_bin` ; exécutez-la avec
`doctrine:migrations:migrate`. Elle a été essayée sur MySQL 8.4 et MariaDB 11.8. Le serveur réécrit la table et retient
les écritures pendant ce temps : choisissez un moment calme si elle est grande. Chaque ligne est gardée. Sur PostgreSQL
et SQLite, le diff n'a rien à écrire.

**Ce que la collation avait déjà confondu.** La liste des jetons d'`ann` donnait aussi ceux d'`Ann` : leurs noms, leurs
portées et leur dernier usage, jamais leurs secrets. Chaque jeton a gardé son propriétaire : il n'y a rien à réparer
dans la table.

**Un gabarit à vous** qui n'inclut pas `@PhilApiKeys/_tokens.html.twig` reçoit `unavailable`, vrai quand le site n'a pas
pu créer le jeton demandé : `api_keys.form.unavailable` est son message. Sans lui, la page revient sans explication.

## De 0.3 à 0.4

**Des membres nommés par une adresse courriel ou par un nom qu'ils peuvent changer.** `ApiTokens::create()` et
`rotate()` refusent un membre dont l'identifiant contient `@`. Les jetons déjà émis fonctionnent encore, et se laissent
encore énumérer et révoquer. Pour passer à un identifiant stable :

1. Nommez dans `current_member` un service `CurrentMember` qui retourne l'identifiant stable du compte : voir
   [Points d'extension](extension-points.md#le-membre-actuel).
2. Renommez les propriétaires dans la table, dans le même déploiement. Le propriétaire ne fait pas partie du condensat :
   les jetons continuent de fonctionner.

   ```sql
   UPDATE phil_api_token SET owner = (SELECT m.id FROM member m WHERE m.email = phil_api_token.owner)
   WHERE owner_type = 'user' AND owner IN (SELECT m.email FROM member m);
   ```

   Une adresse déjà passée à quelqu'un d'autre lui donnerait le jeton de son ancien titulaire : révoquez, au lieu de les
   renommer, les jetons créés avant le compte qui a l'adresse aujourd'hui.
3. Donnez au pare-feu de l'API un fournisseur qui charge par cet identifiant.
4. Révoquez ce qui reste sous une adresse : `phil:api-keys:revoke --owner=<adresse>`.

**Un stockage à vous** implémente `ApiTokenRepository::active()` : les jetons d'un propriétaire ni révoqués ni expirés à
un instant, dans l'ordre de `find()`, les autres écartés avant d'appliquer la limite.

**La page des membres** refuse une requête authentifiée par un jeton d'accès. Un gabarit à vous reçoit `partial`, vrai
quand des jetons révoqués ou expirés manquent à la liste : `api_keys.list.partial` est son message.

**Renouveler** un jeton dont la configuration ne déclare plus une portée, ou ne la permet plus à son type de
propriétaire, lève `InvalidTokenValue`.

`ApiTokens::REVOKE_ALL_LIMIT` n'existe plus : `revokeAll()` n'a pas de limite.
