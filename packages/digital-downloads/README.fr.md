<!-- phil-dev source-sha256=a4c311e5f8f2244be9ba7b197bbef48c8b8520e458000f1e9b0bdadc38c71c8f -->
# phil/digital-downloads

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/digital-downloads/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/digital-downloads)

**Vendre des fichiers et les livrer : une page de téléchargement par acheteur sans compte, des liens signés de courte
durée, des droits fixés à l'achat, des PDF marqués.**

phil/digital-downloads accorde les fichiers d'un produit quand une commande est payée, et les livre. L'acheteur n'a pas
besoin de compte : son adresse reçoit une **page de téléchargement**, à une adresse secrète envoyée par courriel, qui
liste tous les achats faits avec cette adresse. De là, il obtient des **liens de téléchargement** signés pour quelques
minutes, aussi souvent qu'il le veut.

- **Des droits fixés à l'achat** : un `Entitlement` garde les fichiers que le produit vendait au paiement. Un fichier
  retiré plus tard reste à ceux qui l'ont acheté ; une nouvelle version remplace l'ancienne pour tous ; un fichier
  ajouté plus tard va aussi aux acheteurs précédents, sauf s'il est réservé aux acheteurs suivants. Un remboursement
  révoque les droits de la commande, et leurs liens cessent aussitôt.
- **Ni compte ni compteur** : le secret de la page fait 256 bits, dont seul le SHA-256 est gardé, et une nouvelle page
  met fin à la précédente. Les téléchargements ne sont ni comptés ni limités : rien ne verrouille un fichier payé.
- **Des liens signés** : l'`UriSigner` de Symfony signe chaque lien avec le secret de l'application et une échéance,
  15 minutes par défaut, de 1 minute à 1 jour ; l'achat est vérifié de nouveau au téléchargement.
- **Des fichiers gratuits contre une adresse, par double inscription** : un produit marqué `free` est donné par
  `Giveaways` à une adresse qui l'a demandé et a ouvert le lien envoyé là, une fois ; une demande répétée en moins
  d'une minute n'envoie rien, et une demande non confirmée est purgée après un jour par défaut.
- **Des PDF marqués selon le contexte** : les PDF d'un produit sont marqués par
  [phil/pdf-watermark](../pdf-watermark/README.fr.md) du nom du détenteur, ou de son adresse, et de la commande. Un
  produit gratuit est marqué par défaut, un produit vendu ne l'est pas ; chaque produit peut en décider autrement par
  `watermark`.
- **Servis par le serveur web** : le paquet dit quoi servir ; l'application sert un fichier sans marque directement
  depuis son stockage, par `BinaryFileResponse` et `X-Sendfile` avec FrankenPHP, et met en cache un PDF marqué.

C'est une bibliothèque PHP sur `symfony/http-foundation`, `psr/clock` et Doctrine DBAL. Les courriels, les routes et les
gabarits appartiennent à l'application, ou à phil/digital-downloads-bundle ; l'application appelle `grant()` et
`revokeOrder()` depuis ses propres événements de commande.

## État

| Partie | État |
|---|---|
| Les produits, les fichiers, les formats et les versions, et les droits fixés à l'achat | Implémenté et testé |
| L'octroi et le remboursement d'une commande, idempotents | Implémenté et testé |
| La page de téléchargement par adresse secrète, et les liens signés | Implémenté et testé |
| Les produits gratuits contre une adresse confirmée, par double inscription | Implémenté et testé |
| Les PDF marqués du nom du détenteur et de la commande, par défaut pour les produits gratuits seulement | Implémenté et testé |
| Les magasins en mémoire et Doctrine DBAL, avec leurs tables | Implémenté et testé |
| Les droits de la 0.1 déplacés vers l'adresse de leur commande, les clés que deux boîtes partagent refusées | Implémenté et testé |
| Les courriels, les routes et les gabarits | Hors de la bibliothèque : phil/digital-downloads-bundle les fournit |

## Documentation

| Document | Ce qu'il couvre |
|---|---|
| [Installation](doc/fr/installation.md) | Prérequis, installation, les services et les tables. |
| [Livraison](doc/fr/delivery.md) | L'octroi, le remboursement, les fichiers gratuits contre une adresse, la page de téléchargement, les liens, servir les fichiers, les nouvelles versions. |
| [Points d'extension](doc/fr/extension-points.md) | Le catalogue, le magasin, le stockage, et ce qui est stable. |
| [Tests](doc/fr/testing.md) | Les tests, tester du code qui vend et livre. |
| [Référence](doc/fr/reference.md) | Chaque type public, avec son rôle. |

## Démarrage rapide

```sh
composer require phil/digital-downloads
```

```php
use Phil\DigitalDownloads\Doctrine\DbalClaimStore;
use Phil\DigitalDownloads\Doctrine\DbalEntitlementStore;
use Phil\DigitalDownloads\Downloads;
use Phil\DigitalDownloads\Giveaways;
use Symfony\Component\HttpFoundation\UriSigner;

$downloads = new Downloads(new DbalEntitlementStore($connection), $catalog, new UriSigner($secret), $clock);

// The order is paid.
$downloads->grant($order->number, $order->email, 'field-guide', $order->buyerName);
$secret = $downloads->issuePage($order->email); // put it in the address of the page sent by email

// On the page, then at the download.
$shelf = $downloads->shelf($secret);
$link = $downloads->link($secret, $entitlementId, 'book', 'pdf', $urlOfTheDownloadRoute);
$delivery = $downloads->deliver($request);

// A free product, against a confirmed address.
$giveaways = new Giveaways($downloads, $catalog, new DbalClaimStore($connection), $clock);
$secret = $giveaways->request($email, 'sample-chapter'); // put it in the address of the confirmation link
$right = $giveaways->confirm($secret);                  // when the link is opened and confirmed
```

## Prérequis

PHP 8.5 ou une version plus récente avec les extensions `mbstring` et `sodium`, `doctrine/dbal` 4.6,
`symfony/http-foundation` 8.2, `psr/clock` et `phil/pdf-watermark`.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).
