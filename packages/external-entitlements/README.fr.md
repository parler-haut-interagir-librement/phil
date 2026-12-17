<!-- phil-dev source-sha256=e2a3b36c3b54124d026c38499185783ff5ce702b49258f59a08c5c1d5432f3fb -->
# phil/external-entitlements

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/external-entitlements/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/external-entitlements)

**Des droits datés venus des plateformes de soutien, gardés localement et relus auprès de la plateforme ; un soutien
qui annule garde la période payée. Adaptateurs Patreon, Ko-fi, GitHub Sponsors et Open Collective.**

phil/external-entitlements est une bibliothèque PHP.

Un créateur qui a des soutiens sur Patreon, Ko-fi, GitHub Sponsors ou Open Collective veut qu'ils trouvent, sur son
propre site, ce que leur palier promet : un accès anticipé, une mention au générique, un rôle. La bibliothèque
transforme ce que la plateforme dit de chaque soutien en droits : une fonction détenue d'un moment à un autre, ou sans
fin tant que la plateforme la renouvelle.

L'application garde les droits et les vérifie localement, jamais en interrogeant la plateforme à chaque requête, ce
qui serait lent et fragile. Ils arrivent de deux façons : un webhook pour chaque changement, vérifié d'après sa
signature, et une relecture complète de la plateforme de temps à autre, puisqu'un webhook peut se perdre. La relecture
met aussi fin aux droits ouverts des soutiens que la plateforme ne liste plus.

Un soutien qui annule, ou dont le renouvellement échoue, garde chaque fonction jusqu'à la fin de la période qu'il a
payée ; un remboursement ou un paiement marqué comme fraude met fin à tout sur-le-champ. Les fonctions sont accordées
par niveau (les paliers de Patreon) ou à tout soutien qui paie, jamais d'après un montant minimal, qui échoue pour une
campagne facturée dans une autre devise.

Chaque plateforme a son adaptateur, qui lit ses documents en une `Membership` : Patreon par son API v2, Ko-fi par son
webhook de paiement, GitHub Sponsors par son webhook et son API GraphQL, Open Collective par son API GraphQL. La
bibliothèque ne garde aucun état et ne lit aucune horloge : l'application lui donne le magasin et le moment.

## État

| Partie | État |
|---|---|
| `Entitlement` : une fonction détenue d'un début à une fin, ou sans fin | Implémenté |
| `Membership` et `MembershipStatus` : ce qu'un adaptateur a lu d'un soutien | Implémenté |
| `FeatureMap` : les fonctions de chaque niveau, et de tout soutien qui paie | Implémenté |
| `Ledger` : la période payée honorée, la relecture d'une source, la vérification d'une fonction | Implémenté |
| `Contract\EntitlementStore`, et `InMemoryEntitlementStore` pour les tests | Implémenté |
| `Patreon\PatreonWebhook` : la signature vérifiée, l'événement de membre lu | Implémenté |
| `Patreon\PatreonMembers` : chaque membre d'une campagne, page après page, par l'API v2 | Implémenté |
| `Kofi\KofiWebhook` et `Kofi\KofiPayment` : le jeton vérifié, un paiement d'abonnement lu comme un mois payé | Implémenté |
| `Contract\EmailMembers` et `HashedEmailMembers` : le membre d'une adresse Ko-fi, par son adresse confirmée | Implémenté |
| `GitHubSponsors\GitHubSponsorsWebhook` et `GitHubSponsors\GitHubSponsorship` : la signature vérifiée, la commandite lue | Implémenté |
| `GitHubSponsors\GitHubSponsors` : chaque commanditaire actif, page après page, par l'API GraphQL | Implémenté |
| `OpenCollective\OpenCollectiveMembers` : chaque contributeur récurrent actif, par l'API GraphQL v2 | Implémenté |

## Documentation

| Document | Ce qu'il couvre |
|---|---|
| [Installation](doc/fr/installation.md) | Les exigences et l'installation. |
| [Utilisation](doc/fr/usage.md) | Associer les niveaux aux fonctions, recevoir un webhook, relire une campagne et vérifier l'accès. |
| [Patreon](doc/fr/patreon.md) | Comment l'adaptateur Patreon lit un membre, et les dates qu'il prend pour la période payée. |
| [Ko-fi](doc/fr/kofi.md) | Comment l'adaptateur Ko-fi lit un paiement, nomme le membre et le niveau, et vérifie le webhook. |
| [GitHub Sponsors](doc/fr/github-sponsors.md) | Comment l'adaptateur GitHub Sponsors lit chaque action d'une commandite, et liste les commanditaires. |
| [Open Collective](doc/fr/open-collective.md) | Pourquoi l'adaptateur Open Collective ne fait que relire, et comment il lit les contributions. |
| [Points d'extension](doc/fr/extension-points.md) | Ce qu'une application peut remplacer ou ajouter, et quand c'est stable. |
| [Tests](doc/fr/testing.md) | Les tests du paquet et ses cibles de fuzz. |
| [Référence](doc/fr/reference.md) | Chaque type public, avec son rôle. |

## Démarrage rapide

```sh
composer require phil/external-entitlements
```

```php
use Phil\ExternalEntitlements\FeatureMap;
use Phil\ExternalEntitlements\Ledger;
use Phil\ExternalEntitlements\Patreon\PatreonWebhook;

$ledger = new Ledger($store, FeatureMap::of('patreon', ['10223' => ['early-access']], ['supporters-chat']));

$membership = new PatreonWebhook($webhookSecret)->receive($body, $eventHeader, $signatureHeader);

if (null !== $membership) {
    $ledger->apply($membership, $now);
}

$ledger->has('patreon', $patreonMemberId, 'early-access', $now);
```

## Prérequis

PHP 8.5 ou une version plus récente. La relecture de Patreon, de GitHub Sponsors et d'Open Collective exige une
implémentation de `symfony/http-client-contracts`, comme `symfony/http-client`.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).
