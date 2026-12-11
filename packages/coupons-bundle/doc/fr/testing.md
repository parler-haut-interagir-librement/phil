<!-- phil-dev source-sha256=de533aa639558e27f1a269d52b352e827e824d372d424dfbc8476b06911ef588 -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, tourne sans noyau, sans serveur de base de données et sans réseau : le magasin
Doctrine est testé sur SQLite en mémoire, contre le même contrat que le magasin en mémoire, et un magasin qui perd
chaque réclamation tient lieu d'une commande passée entre la vérification et le compte. La suite fonctionnelle, sous
`tests/Functional`, démarre une petite application — FrameworkBundle avec une session et un traducteur,
DoctrineBundle sur SQLite et le bundle — et définit, vérifie, utilise et rend des codes, suit un lien jusqu'au
paiement, émet un coupon de prochaine commande et lance la commande. L'envoi par `phil/notifications-bundle` est testé
sur un bus qui garde ses messages, l'écouteur de `phil/commerce-bundle` avec l'événement seul, et l'import sur des
fichiers CSV que les tests écrivent. Dans le monodépôt, Infection tient le paquet à
100 % des mutants couverts.

## Cibles de fuzz

| Cible | Ce qu'elle vérifie |
|---|---|
| `coupons-code` | La lecture d'un code tapé n'échoue jamais, donne de 4 à 32 lettres majuscules et chiffres — le texte sans ses espaces, tabulations et traits d'union, en majuscules — et relit ses propres groupes |
| `coupons-import` | L'import d'un fichier CSV ne refuse un fichier que par `InvalidCoupon`, jamais par un autre échec, et les conditions de chaque code qu'il accepte se relisent comme elles ont été écrites |

Les graines sont dans `tests/Fuzz/corpus/<cible>`.

```sh
composer fuzz -- coupons-code coupons-import
```

## Tester du code qui utilise le bundle

Réglez `store: memory` : les offres, les codes et leurs usages restent en mémoire jusqu'à la fin du processus, et la
remise à zéro du noyau entre les requêtes les vide. Donnez à `Batches` un `Randomizer` sur un
`Random\Engine\Mt19937` à graine fixe pour obtenir les mêmes codes à chaque exécution.
