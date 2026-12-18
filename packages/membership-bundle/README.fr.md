<!-- phil-dev source-sha256=bc41d7f1d73dbc22a23c196c1b3548758f93fd25992622c387f557d37694f159 -->
# phil/membership-bundle

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/membership-bundle/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/membership-bundle)

**Adhésions payantes d'un organisme par le commerce : niveaux, statuts calculés, ancienneté, membres de la famille,
usages comptés, quotas, cartes de membre et rappels de renouvellement.**

phil/membership-bundle tient les membres d'un organisme : un club, une association, le passe de saison d'une
convention. Un niveau dit combien de temps dure une adhésion — à l'anniversaire de l'adhésion, selon le calendrier de
l'organisme, ou à vie —, combien de jours de grâce suivent sa fin, combien d'usages elle sert et si deux peuvent se
chevaucher, qui d'autre elle sert, combien de membres elle rattache, les quotas qu'elle accorde et les produits
qu'elle ouvre. La cotisation est payée par un abonnement de phil/commerce-subscription-bundle, période après période,
ou l'adhésion est accordée à la main, achetée une fois ou importée.

Les statuts sont calculés à partir des dates — en attente, nouvelle, en règle, en grâce, échue, annulée —, jamais
saisis. Chaque adhésion garde le jour où son membre a adhéré pour la première fois et le début de sa suite sans
interruption : un renouvellement pendant la période de grâce garde l'ancienneté du membre, un renouvellement après elle
commence une nouvelle suite. Un membre peut détenir plusieurs adhésions côte à côte, une par provenance : quand un
abonnement prend fin, seule l'adhésion qu'il payait prend fin avec lui.

Il sert toute application Symfony qui vend ou tient des adhésions : la liste des membres à une date donne son quorum
à une assemblée, le quota de billets d'invités est annoncé au membre avec le niveau d'où il vient, et le code QR d'une
carte de membre ouvre une adresse qui dit si la carte est en règle, et rien de son détenteur.

C'est un bundle Symfony ; avec DoctrineBundle, les adhésions sont mappées sur leurs modèles du Domain et stockées.

## État

| Partie | État |
|---|---|
| Niveaux : durée à l'anniversaire, fixe ou à vie, période de grâce, usages, usage en parallèle, transfert, membres rattachés, quotas, produits, offres | Implémenté et testé |
| Adhésions : octroi, renouvellement, prolongation, annulation ; statuts calculés ; ancienneté gardée d'un renouvellement et d'une provenance à l'autre | Implémenté et testé |
| Plusieurs provenances par membre ; la fin d'un abonnement n'annule que sa propre adhésion | Implémenté et testé |
| Cotisations payées par phil/commerce-subscription-bundle, période après période | Implémenté et testé |
| Membres rattachés — une famille, le personnel d'un organisme —, et les organisations de phil/commerce-subscription-bundle | Implémenté et testé |
| Usages comptés, refusés au-delà de la limite, hors du détenteur, ou sur le temps d'un autre usage | Implémenté et testé |
| Quotas avec leur provenance ; produits qu'ouvre un niveau | Implémenté et testé |
| Liste et nombre des membres en règle à une date | Implémenté et testé |
| Carte de membre : un code aléatoire et l'adresse JSON qu'ouvre son code QR | Implémenté et testé |
| Rappels de renouvellement, une fois par échéance, par un événement et une commande | Implémenté et testé |
| Les adhésions dans une demande d'accès de phil/privacy-bundle | Implémenté et testé |
| Stockage sur Doctrine | Implémenté et testé |

## Documentation

| Document | Contenu |
|---|---|
| [Installation](doc/fr/installation.md) | Les prérequis, l'installation, l'import de la route. |
| [Configuration](doc/fr/configuration.md) | Chaque option, avec un exemple. |
| [Adhésions](doc/fr/memberships.md) | Niveaux, durées, statuts, ancienneté, provenances, usages, quotas, cartes, rappels, liste des membres. |
| [Points d'extension](doc/fr/extension-points.md) | Les services à remplacer, les événements à écouter, et quand c'est stable. |
| [Tests](doc/fr/testing.md) | Les tests du bundle, et comment les lancer. |
| [Référence](doc/fr/reference.md) | Chaque classe et chaque service du bundle. |

## Démarrage rapide

```php
// config/bundles.php
Phil\MembershipBundle\PhilMembershipBundle::class => ['all' => true],
```

```yaml
# config/packages/phil_membership.yaml
phil_membership:
    timezone: America/Toronto
    levels:
        individual:
            term: anniversary
            grace_days: 30
            offers: [individual-yearly]
        family:
            term: fixed
            attached_members: 4
            quotas: { guest-tickets: 2 }
            offers: [family-yearly]
```

```php
$membership = $memberships->grant('member-42', 'individual', Source::manual('board'), $now);
$standing->isMember('member-42', $now);                    // true
$standing->quota('member-42', 'guest-tickets', $now);     // 0, from no level
```

## Prérequis

PHP 8.5 ou plus récent et Symfony 8.2 ou plus récent ; Doctrine ORM 3.8 ou plus récent pour le stockage.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).
