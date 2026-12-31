<!-- phil-dev source-sha256=5bd7c0da8e70929021eb3ae9dd91d4e2c632536290405a7e4d5f657fbb5dc8c3 -->
# phil/abandoned-cart-bundle

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/abandoned-cart-bundle/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/abandoned-cart-bundle)

**Un seul rappel d'un panier laissé en plan, envoyé seulement au client qui l'a expressément demandé.**

phil/abandoned-cart-bundle surveille les paniers de `phil/commerce-bundle` dont le client a donné une adresse courriel
et accepté qu'on les lui rappelle, et envoie à chacun un seul rappel une fois le panier resté intact assez longtemps. Un
rappel de panier est un message électronique commercial au sens de la Loi canadienne anti-pourriel (LCAP) : le bundle
est fait pour qu'aucun ne parte sans le consentement que la Loi exige.

- **Consentement exprès seulement.** Une adresse n'est relancée qu'après que le client a consenti par son propre geste
  — une case qu'il a cochée au passage en caisse, jamais cochée pour lui — et chaque changement de consentement est
  gardé avec son libellé, comme preuve. Le consentement tacite d'une relation d'affaires n'est jamais présumé ; rien
  n'est gardé d'une adresse qui n'a pas consenti.
- **Un rappel par panier**, après un délai qui repart à chaque changement du panier, dix heures par défaut. Un panier
  laissé plus longtemps que la fenêtre, sept jours par défaut, n'est jamais rappelé. Pas de deuxième rappel, pas de
  rabais.
- **Relu avant de partir** : un panier acheté, annulé, vidé ou passé, ou une adresse qui a retiré son consentement entre
  temps, ne reçoit pas de rappel. `OrderEndListener` arrête la surveillance dès que la commande est payée.
- **Deux liens par rappel**, dont seul le SHA-256 est gardé : l'un rouvre le panier sans connexion, 48 heures par
  défaut ; l'autre retire le consentement sur-le-champ, et fonctionne aussi longtemps que le panier rappelé est gardé,
  au moins les 60 jours que la Loi exige.
- **L'expéditeur est nommé** : chaque rappel porte le nom du commerce, son adresse postale et un moyen de le joindre.
- **Dans la langue du client** : la langue qu'il a choisie est gardée avec le panier, et le rappel est écrit dans cette
  langue, comme le demande la Charte de la langue française (Loi 96).
- **Désabonnement en un clic** : avec `phil/notifications-bundle`, un lien de désabonnement en HTTPS va dans
  `List-Unsubscribe` et `List-Unsubscribe-Post` (RFC 8058).
- **Un balayage à la fois** : le balayage prend son propre verrou, pour que deux ne rappellent jamais le même panier.

- **Loi 25** : avec `phil/privacy-bundle`, les consentements et les paniers surveillés d'une personne sont dans
  l'exportation de ses données ; son effacement supprime les paniers et retire le consentement, dont l'historique
  survit comme la preuve que la LCAP exige de l'expéditeur (art. 13), pendant les trois ans de la prescription.

C'est un bundle Symfony sur `phil/commerce-bundle` et Doctrine. Le rappel part par le canal courriel de
`phil/notifications-bundle`, ou par un `ReminderSender` de l'application ; l'application planifie les deux commandes du
balayage et de la purge, et route les deux liens.

## État

| Partie | État |
|---|---|
| `ReminderConsents` : consentement exprès donné et retiré, gardé comme preuve avec son libellé | Implémenté et testé |
| `AbandonedCarts::watch()` : paniers des adresses qui consentent seulement, délai repris à chaque changement | Implémenté et testé |
| `AbandonedCarts::sweep()` : un rappel par panier, commande et consentement relus, fenêtre, limite, sous son propre verrou | Implémenté et testé |
| La langue du client gardée avec le panier et donnée à l'expéditeur | Implémenté et testé |
| Le lien de retour au panier et le lien de désabonnement, hachés, chacun avec son échéance | Implémenté et testé |
| `OrderEndListener` sur `OrderPurchased` et `OrderCancelled` | Implémenté et testé |
| `purge()` : paniers terminés sans rappel, et ceux rappelés au-delà de la conservation | Implémenté et testé |
| `purgeConsents()` : historiques de consentement retirés depuis plus longtemps que la prescription | Implémenté et testé |
| Magasins en mémoire et par Doctrine DBAL, avec leurs tables ajoutées au schéma de l'ORM | Implémenté et testé |
| Un enregistrement en un seul upsert, sûr sur PostgreSQL, MySQL, MariaDB et SQLite, qui ne reprend jamais un rappel ni une fin | Implémenté et testé, aussi sur PostgreSQL 17 et MySQL 8.4 |
| `NotificationsReminderSender` : le rappel par le canal courriel de `phil/notifications-bundle`, en anglais et en français, avec `List-Unsubscribe` | Implémenté et testé |
| `AbandonedCartPrivacy` : l'exportation et l'effacement de `phil/privacy-bundle`, l'historique des consentements survivant | Implémenté et testé |
| Le bundle : configuration, services, écouteur, commandes `phil:abandoned-cart:sweep` et `purge` | Implémenté et testé |
| Une cible de fuzz sur les adresses, les langues et les jetons des liens, et un banc | Implémenté et testé |

## Documentation

| Document | Contenu |
|---|---|
| [Installation](doc/fr/installation.md) | Les prérequis, la configuration, l'expéditeur, l'horaire et les tables. |
| [Rappels](doc/fr/reminders.md) | Demander le consentement, surveiller un panier, le balayage, les délais par défaut, les deux liens, la purge, et ce que la LCAP exige. |
| [Envoi](doc/fr/sending.md) | Le rappel par le canal courriel de `phil/notifications-bundle`, ou par un expéditeur de l'application. |
| [Demandes sur les renseignements personnels](doc/fr/privacy.md) | L'exportation et l'effacement des données d'une personne, avec `phil/privacy-bundle`. |
| [Points d'extension](doc/fr/extension-points.md) | Ce qu'une application peut remplacer ou ajouter, et quand c'est stable. |
| [Tests](doc/fr/testing.md) | Les tests du paquet, et tester du code qui envoie des rappels. |
| [Référence](doc/fr/reference.md) | Chaque type public, avec son rôle. |

## Démarrage rapide

```sh
composer require phil/abandoned-cart-bundle
```

```yaml
phil_abandoned_cart:
    sender:
        name: Dice Shop
        mailing_address: 1 Main Street, Montréal QC H2X 1Y4
        contact: https://shop.example/contact
```

```php
use Phil\AbandonedCartBundle\Application\AbandonedCarts;
use Phil\AbandonedCartBundle\Application\ReminderConsents;
use Phil\AbandonedCartBundle\Domain\Consent\ConsentSource;
use Phil\AbandonedCartBundle\Domain\EmailAddress;

// The customer ticked the box at checkout:
$consents->give(EmailAddress::fromString($email), ConsentSource::Checkout, $wordingShown, $now);

// After each change of their cart, with the language they chose:
$carts->watch($cart, $email, $now, $request->getLocale());
```

Activez ensuite `notifications` avec les routes des deux liens, ou faites pointer
`Phil\AbandonedCartBundle\Application\Port\ReminderSender` vers votre expéditeur, et planifiez
`phil:abandoned-cart:sweep` et `phil:abandoned-cart:purge`.

## Prérequis

PHP 8.5 ou plus avec `ext-filter` et `ext-mbstring`, Symfony 8.2.2 avec `symfony/lock`, `phil/commerce-bundle`,
Doctrine DBAL et ORM.

Le bundle exige aussi `phil/ddd-bundle` 0.5, 0.6 ou 0.7, le vocabulaire commun des bundles qui ont une couche Domain,
qui amène `phil/ddd`.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir
[LICENSE](LICENSE).
