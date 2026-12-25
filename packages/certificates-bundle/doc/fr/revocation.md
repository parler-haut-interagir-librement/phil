<!-- phil-dev source-sha256=332328e13be979427fd632c1ca4077d335b06620fe11f36afd4ad0bbc0440432 -->
# Révocation

```php
$revocation->revoke('7KQ2-M9XA-04TZ', 'The assessment was taken by someone else.');
```

`Phil\CertificatesBundle\Application\Revocation` révoque un certificat par son code, tel qu'imprimé ou tel que tapé,
avec un motif de 1 à 500 caractères. Un certificat est révoqué une seule fois : le révoquer de nouveau, ou donner un
code inconnu, lève `CertificateRefused`. La révocation est définitive; une personne apprenante qui obtient de nouveau
le certificat en reçoit un nouveau.

Une fois révoqué, la page du certificat l'indique avec le motif, son PDF et son attestation répondent `410 Gone`, et
son bit est activé dans la liste d'état que publie l'émetteur. Un certificat expiré n'est pas révoqué : son bit reste
inactif, et sa page et ses fichiers sont toujours servis ([Expiration et recertification](recertification.md)). Un
certificat révoqué n'est pas renouvelé.

## Les certificats qui le renouvellent

Un certificat qui en renouvelle un révoqué reste valide : une erreur dans l'un ne touche pas forcément l'autre.
`standingRenewals()` donne ceux qui ne sont ni révoqués ni expirés, tout au long de la chaîne, et
`phil:certificates:revoke` les nomme. `revokeWithRenewals()`, ou l'option `--with-renewals`, les révoque aussi, avec le
même motif et un événement pour chacun :

```php
$revocation->revokeWithRenewals('7KQ2-M9XA-04TZ', 'The assessment was taken by someone else.');
```

Le dernier renouvellement est révoqué en premier, pour que le même appel puisse être refait si le stockage échoue en
chemin. Une fois le certificat lui-même révoqué, `revokeWithRenewals()` le refuse : révoquez un par un les
renouvellements que la commande a nommés.

## Les listes d'état

Chaque certificat prend le prochain indice d'état au moment de son attribution. `StatusListLayout` scinde les indices
en listes de `status_lists.size` : l'indice `i` est le bit `i mod size` de la liste `<prefix>-<i div size>`, et le
registre ne manque donc jamais d'indices. Le `credentialStatus` de l'attestation pointe vers cette liste, servie par
`phil/open-badges-bundle` à `/status/<list>` sous son préfixe.

`CertificateStatusLists` implémente le port `StatusLists` de `phil/open-badges-bundle` : pour une liste de la
disposition, il lit les indices des certificats révoqués dans son intervalle avec
`CertificateRepository::revokedIndexes()`. Une liste d'un autre nom est demandée au service `status_lists.others`,
quand l'application a ses propres listes; sinon, elle est inconnue.

La taille est celle de `phil_open_badges.status_lists.size`, ou moins : une liste contient autant de bits. La valeur
par défaut, 131 072, est la plus petite que permet la spécification, ce qui cache quel certificat un vérificateur
vérifie parmi beaucoup d'autres.
