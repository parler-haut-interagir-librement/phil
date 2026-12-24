<!-- phil-dev source-sha256=d331ba6d9552fffd1ba2acdb37c0f5a9cdd3635d21d9e96ef28d0ef0a45508c6 -->
# Mise à niveau

## De la 0.3 à la 0.4

La 0.4 ferme deux passages entre locataires dans les sessions limitées ([authentication.md](authentication.md)). Chaque
session ouverte sur un locataire avant la mise à niveau demande une nouvelle connexion.

### Les fournisseurs des locataires sont limités

Les fournisseurs que `authentication.tenant_user_providers` nomme sous `tenants` et `default` sont limités au locataire
où leurs comptes se sont connectés, sans être listés sous `user_providers`. Deux usages qui marchaient sont maintenant
refusés tant que l'application ne les déclare pas :

- un compte de `default` qui se connecte sur un hôte sans locataire, comme le personnel sur un hôte central, puis va sur
  l'hôte d'un locataire : réglez `shared_sessions: true`, ou donnez un `AccountSharing` ;
- deux locataires servis par un même fournisseur, dont les comptes passent de l'un à l'autre : listez les deux dans un
  groupe de `shared_tenants`.

### Un locataire mémorisé pour chaque pare-feu

La session garde le locataire d'une connexion sous `_phil_tenancy.signed_in_on.<contexte>`, le contexte du pare-feu, et
non plus sous `_phil_tenancy.signed_in_on` pour tous. Le code qui lisait `RememberSignInTenant::SESSION_KEY` lit
`RememberSignInTenant::SESSION_KEY_PREFIX` suivi du contexte ; la valeur est `false` pour une connexion hors de tout
locataire. `RememberSignInTenant` et `TenantScopedUserProvider` prennent de nouveaux arguments, pour une application qui
les construit elle-même.

La limitation exige maintenant `symfony/security-bundle` : avec `symfony/security-http` seul, rien n'est enregistré.

## De la 0.2 à la 0.3

### L'estampille d'un message

`TenantStampMiddleware` estampille désormais un message du locataire dans lequel il est réparti, avant
`dispatch_after_current_bus`; `TenantMiddleware` ne le fait plus. Les deux sont sur chaque bus par leur
`#[AsMessageMiddleware]`, et rien ne change pour une application qui les y laisse. Une application qui a redéfini
`TenantMiddleware` sans autoconfiguration, pour ne le lister que sur certains bus, fait de même pour
`TenantStampMiddleware` et le liste sur les mêmes bus, sinon leurs messages partent sans locataire
([integrations.md](integrations.md#messenger)).

## De la 0.1 à la 0.2

La 0.2 ferme deux chemins entre locataires dans une base partagée : la table d'identité de Doctrine, qui répondait à
`find()`, à `getReference()` et aux associations paresseuses avant le filtre, et un `flush` qui écrivait l'entité d'un
autre locataire. Rien ne change dans la configuration, mais le code qui change de locataire au sein d'une même unité de
travail se comporte autrement.

### Faire `flush()` avant de changer de locataire

Un changement de locataire — `TenantContext::enter()`, `leave()` ou `within()`, ou la requête, le message ou la
commande qui entre dans son locataire — détache les entités liées à un locataire de chaque gestionnaire d'entités dont
le filtre est actif. La modification d'une entité chargée n'est planifiée qu'au `flush` : si le locataire change
avant, l'entité est détachée et sa modification est perdue, sans erreur.

```php
// 0.1: the change was written by the flush that came later, under whatever tenant was active.
$order->ship();
$context->within($wholesale, $work);
$entityManager->flush();

// 0.2: flush the tenant's work before leaving it.
$order->ship();
$entityManager->flush();
$context->within($wholesale, $work);
```

Une entité planifiée pour insertion (`persist()` d'une nouvelle entité) ou pour suppression (`remove()`) n'est pas
détachée : son écriture attend le prochain `flush` fait pendant que son propre locataire est actif.

### Relire ses entités après `within()`

Une instance chargée avant `within()` n'est plus gérée une fois le travail revenu au locataire d'avant. Relisez-la par
son dépôt ou par `find()` : une modification de l'ancienne instance n'est pas suivie.

```php
$order = $entityManager->find(Order::class, 7);
$context->within($wholesale, $work);
$order = $entityManager->find(Order::class, 7);   // managed again, loaded under the tenant before
```

Il en va de même dans le travail : une entité du locataire extérieur n'est pas trouvée depuis le locataire intérieur,
et une entité chargée pendant le travail est détachée quand il se termine.

### `CrossTenantWrite`

`TenantWriteGuard` refuse un `flush` qui insérerait, modifierait ou supprimerait une entité liée à un autre locataire
que celui réglé sur le filtre, et lève `Phil\TenancyBundle\Infrastructure\Exception\CrossTenantWrite` ; rien n'est
écrit. L'exception révèle du code qui règle la référence du locataire d'une nouvelle entité ailleurs que depuis le
locataire résolu, ou qui écrit une insertion en attente après un changement de locataire.

- Réglez le locataire d'une nouvelle entité depuis le locataire actif, `TenantContext::require()` ou
  `#[CurrentTenant]`.
- Écrivez les modifications de chaque locataire pendant qu'il est actif, comme plus haut.
- Le travail qui écrit exprès entre locataires — une migration, une importation, une commande d'administration —
  tourne sans locataire, ou avec le filtre désactivé ou suspendu (voir
  [Choix de conception](doctrine-filter.md#choix-de-conception)) ; la garde le laisse écrire.

Une unité de travail sans locataire, comme une fixture ou une commande lancée sans `--tenant`, écrit comme avant.

### Activations de l'application

`TenantContext::enter()` désactive maintenant chaque activation quand l'une d'elles échoue, puis relance l'échec :
l'unité de travail reste sans locataire plutôt qu'à moitié dans le nouveau. Une activation propre à l'application doit
accepter `deactivate()` après un `activate()` qui a échoué, ou qui n'a jamais été appelé.
