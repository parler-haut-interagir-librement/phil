<!-- phil-dev source-sha256=6de6085ba16af3da2d9eca7bbe7bb60df35f8cb4a87f397d29680c9179ecb29a -->
# Mise à niveau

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
