<!-- phil-dev source-sha256=f0389afe875da810cd45696327e933ad799b188adcda2a8de05f27499dc79f07 -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, s'exécute sans noyau, sans base de données et sans réseau : les listes de
Patreon, de GitHub Sponsors et d'Open Collective sont lues de `MockHttpClient`. Elle vérifie chaque état et chaque
période payée par le registre, la relecture qui échoue à mi-chemin, la correspondance de chaque état et de chaque
paiement de Patreon, de chaque type de paiement de Ko-fi et de chaque action de commandite de GitHub, chaque refus d'un
document de plateforme avec son endroit, les signatures, les jetons et les événements des webhooks, et les pages, les
réponses et les limites des listes.
Dans le monodépôt, Infection maintient le paquet à 100 % des mutants couverts.

Les cibles de fuzz, dans `tests/Fuzz`, lisent n'importe quels octets comme corps de webhook et vérifient qu'ils sont
refusés avec `InvalidPayload`, ou lus en une adhésion que le registre applique deux fois sans rien changer la seconde
fois : `patreon-member` et `github-sponsorship` vérifient aussi qu'elle n'accorde rien à un soutien qui n'a pas payé,
`kofi-payment` que rien ne tient au-delà du mois payé.

## Tester le code qui utilise les droits

Utilisez `InMemoryEntitlementStore`, construisez les adhésions avec `Membership::of()`, et passez chaque moment
explicitement : aucune méthode ne lit l'horloge. Pour tester un contrôleur de webhook, signez le corps avec
`hash_hmac('md5', $body, $webhookSecret)` pour Patreon, avec `'sha256='.hash_hmac('sha256', $body, $webhookSecret)`
pour GitHub Sponsors, et mettez le jeton de vérification dans le document de Ko-fi.
