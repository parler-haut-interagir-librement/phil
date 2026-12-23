<!-- phil-dev source-sha256=2d45898334607edadd19bb3204278b57e0e3cece848e5149cddf793c3e36079d -->
# Clés de données par locataire

Le KeyManagement de Symfony chiffre une colonne au repos avec `#[Encrypted]`. Avec son magasin de clés de données, les
lignes d'une colonne partagent une clé de données, conservée chiffrée dans une table de la base de données. Dans une
base partagée par plusieurs locataires, chaque locataire partage alors cette clé : les valeurs d'un locataire ne
peuvent être effacées sans les réécrire ligne par ligne.

Quand le magasin de clés de données est configuré, le bundle donne à chaque locataire ses propres clés de données. Les
colonnes chiffrées d'une entité `#[TenantScoped]` sont chiffrées sous une clé de données de leur locataire **et** de
leur colonne. Quand un locataire part, la destruction de ses clés de données rend ses valeurs chiffrées illisibles,
alors que les autres locataires continuent de lire les leurs.

```bash
composer require symfony/doctrine-orm-key-management
```

```yaml
# config/packages/key_management.yaml
key_management:
    clients:
        main: '%env(KMS_DSN)%'
    store:
        key_id: '%env(KMS_KEY_ID)%'
```

```php
#[ORM\Entity]
#[TenantScoped]
class Customer
{
    #[ORM\Column(length: 255)]
    #[Encrypted]                      // scope derived from the table and the column
    public string $phone;

    #[ORM\Column(type: 'text', nullable: true)]
    #[Encrypted(key: 'customer.note')] // scope named by the column
    public ?string $note = null;
}
```

Rien d'autre n'est nécessaire : `phil_tenancy.tenant_keys` est activé par défaut, et prend effet quand
`key_management.store` est configuré et que le pont Doctrine ORM de KeyManagement est installé. Désactivez-le avec
`tenant_keys: false`.

## La portée de chaque clé de données

Le magasin de clés de données de KeyManagement conserve une clé de données par **portée**. Une colonne marquée
`#[Encrypted]` a pour portée la clé qu'elle nomme ou, sans clé, une portée que Symfony dérive de son schéma, de sa table
et de sa colonne. Le bundle décore le chiffreur de Symfony adossé au magasin (`key_management.stored_envelope_encrypter`)
avec `TenantScopedEnvelopes` :

| Colonne | Portée de sa clé de données |
|---|---|
| Une colonne d'une entité `#[TenantScoped]` | `tenant:<SHA-256 of the tenant reference>:<scope of the column>` |
| Une colonne d'une entité que tous les locataires partagent | la portée de la colonne, inchangée |

- **Locataire × colonne.** Chaque locataire a une clé de données par colonne chiffrée, jamais une clé pour toutes ses
  colonnes : la portée d'une colonne sépare toujours ses valeurs de celles d'une autre colonne du même locataire.
- **Un préfixe fixe.** La référence du locataire est hachée, pour que chaque portée d'un locataire commence par le même
  préfixe de 72 octets, qu'aucune portée d'un autre locataire ne prolonge, et pour que la table des clés de données ne
  liste pas les locataires. Une portée de colonne qui ferait dépasser le tout les 191 octets de la colonne `scope` du
  magasin est remplacée par `#` et son propre SHA-256.
- **Lu dans le mappage.** `TenantEncryptedColumns` lit les colonnes chiffrées de chaque gestionnaire d'entités une seule
  fois, au premier chiffrement, et les conserve : le mappage est le même pour chaque requête et chaque message.
  Hors du mode debug, elles sont aussi gardées dans `cache.system` pour le processus suivant, sous une clé qui porte la
  compilation du conteneur ; `cache:clear` fait relire le mappage.
- **Une clé, un seul genre d'entité.** Une clé nommée par une colonne d'une entité limitée au locataire et par une
  colonne d'une entité que tous les locataires partagent arrête le premier chiffrement avec
  `MisconfiguredTenantScope` : donnez à chaque colonne une clé qui lui est propre.

## Écrire dans le bon locataire

Le chiffreur reçoit la valeur et la portée de sa colonne, jamais l'entité. Il chiffre donc sous la clé du locataire
**actif**, et deux refus gardent cette clé propre à l'entité :

- `TenantScopedEnvelopes` refuse, avec `TenantKeyRefused`, de chiffrer une valeur d'une entité limitée au locataire
  tant qu'aucun locataire n'est actif. Rien n'est écrit sous la clé de la seule colonne.
- `TenantKeyGuard`, un écouteur de chaque `flush`, refuse avec `TenantKeyRefused` un `flush` qui insère ou met à jour
  une valeur, autre que `null`, dans une colonne chiffrée d'une entité limitée au locataire dont le locataire n'est pas
  l'actif. Il s'applique même quand le filtre de Doctrine est désactivé pour un travail entre locataires, où
  `TenantWriteGuard` s'efface.

Un jeu de données d'essai, une migration ou une importation entre dans le locataire de chaque entité qu'il écrit :

```php
$tenants->within(TenantId::fromString($row['tenant']), function () use ($manager, $row): void {
    $manager->persist(new Customer($row['tenant'], $row['phone']));
    $manager->flush();
});
```

Une valeur est déchiffrée avec la clé de données à laquelle son enveloppe renvoie, quel que soit le locataire actif, ou
aucun : la lecture reste l'affaire du filtre et de la sécurité au niveau des lignes.

## Détruire les clés d'un locataire

```php
$destroyed = $tenantDataKeys->destroy(TenantId::fromString('retail'));
```

```bash
php bin/console phil:tenancy:keys:destroy retail
```

`TenantDataKeys::destroy()` supprime, dans la table du magasin, chaque clé de données dont la portée commence par le
préfixe du locataire, retourne le nombre de clés supprimées, et fait oublier au magasin du processus les clés qu'il
détient. La commande demande une confirmation ; `--force` saute la question, et sans lui, une exécution qui ne peut pas
demander ne détruit rien.

Ensuite, la lecture d'une valeur chiffrée du locataire lève la `DataKeyNotFoundException` de Symfony, dans ce processus
et dans tous les autres. Ses autres colonnes, et chaque valeur des autres locataires et des entités partagées, sont
intactes. Écrire de nouveau pour le locataire crée de nouvelles clés de données.

Ce que la destruction atteint, et ce qu'elle n'atteint pas :

| | Effet |
|---|---|
| La base de données en service | Les clés de données ont disparu : les valeurs chiffrées du locataire ne peuvent plus être déchiffrées |
| Un autre processus | Oublie les clés qu'il détenait à sa prochaine réinitialisation (`kernel.reset`), après la requête ou le message qu'il traite |
| Une sauvegarde faite avant | Détient toujours les clés de données, et avec elles les valeurs, jusqu'à son expiration |
| Un index aveugle (`#[BlindIndexed]`) | Intact : sa clé n'est pas celle du locataire ; supprimez les lignes, ou videz les colonnes indexées |
| Une colonne en clair | Intacte |

L'effet est donc une révocation de l'accès aux valeurs chiffrées dans la base de données en service, non une
anonymisation de chaque copie. Pour en faire un effacement, ne gardez les sauvegardes qui contiennent la table des clés
de données que pour le délai promis à un locataire qui part, puis supprimez ou videz aussi les lignes du locataire.

## Les valeurs écrites avant

Une valeur garde la clé de données avec laquelle elle a été écrite. Les valeurs chiffrées sous la clé de leur colonne,
avant l'activation des clés par locataire, restent lisibles, mais la destruction des clés de leur locataire ne les
atteint pas. Doctrine n'écrit que les valeurs qui ont changé : déplacez-les donc vers les clés de leur locataire en
écrivant chacune de nouveau par la connexion, avec le type de sa colonne, dans le locataire de sa ligne :

```php
$tenants->within($tenant, function () use ($manager, $customer): void {
    $metadata = $manager->getClassMetadata(Customer::class);
    $manager->getConnection()->update('customer', ['phone' => $customer->phone], ['id' => $customer->id], ['phone' => $metadata->getTypeOfField('phone')]);
});
```
