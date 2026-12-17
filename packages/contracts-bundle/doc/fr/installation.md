<!-- phil-dev source-sha256=0a0d7f4fa3f22bcdb033e2e186530051561d1e0c5bc487dc11196e6d615507de -->
# Installation

```sh
composer require phil/contracts-bundle
```

Enregistrez ensuite le bundle dans `config/bundles.php`, après DoctrineBundle :

```php
Phil\ContractsBundle\PhilContractsBundle::class => ['all' => true],
```

Le paquet exige PHP 8.5 ou plus récent, Symfony 8.2 ou plus récent et Doctrine ORM 3.8 ou plus récent. Sans
DoctrineBundle, le bundle n'enregistre aucun service : une application qui stocke ses contrats autrement les déclare
elle-même, avec son propre `ContractRepository`.

## Les tables

Avec DoctrineBundle, le bundle mappe ses modèles du Domain — `phil_contract`, `phil_contract_signer` et
`phil_contract_journal` — et Doctrine Migrations les génère avec ceux de l'application :

```sh
bin/console doctrine:migrations:diff
```

## La commande quotidienne

Les rappels, les expirations et les échéances passent une fois par jour, par cron ou Symfony Scheduler :

```sh
bin/console phil:contracts:follow-up
```

## L'envoi des liens

Le bundle n'envoie aucun courriel : l'application écoute `SignatureRequested` et envoie au signataire un lien vers sa
propre page de signature, construit avec le jeton de l'événement. La page appelle `Contracts::open()`, montre le
document, puis appelle `Contracts::sign()` ou `Contracts::decline()` ; voir [Contrats](contracts.md).

## Paquets facultatifs

| Paquet | Ce qu'il ajoute |
|---|---|
| symfony/console | La commande `phil:contracts:follow-up`. |
| phil/privacy-bundle | Les contrats et les signatures dans la demande d'accès d'une personne. |
