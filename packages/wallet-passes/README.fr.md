<!-- phil-dev source-sha256=58be6369f4625a9b3b9ecc57dae6ad9508da2fab7baa8aff497ee0647e98ef31 -->
# phil/wallet-passes

**Fabriquer, signer et mettre à jour des passes pour Apple Wallet et Google Wallet : billets, coupons, cartes, leurs
liens d'ajout et le service de mise à jour.**

phil/wallet-passes est une bibliothèque PHP. Elle fabrique un fichier `.pkpass` signé pour Apple Wallet et un lien signé
pour Google Wallet, puis met à jour ou annule ce qu'elle a remis. L'application garde ses tables, ses routes et ses
boutons.

- **Plusieurs langues dans un même passe** : le téléphone montre la sienne, ou celle par défaut.
- **Vérifié avant que le téléphone le voie** : certificat, clé, intermédiaire, images, contraste des couleurs.
- **Tout le service de mise à jour d'Apple** : inscriptions, passes changés, nouvelles versions, notifications.
- **Aucune donnée personnelle dans un lien Google** : il contient seulement des identifiants.
- **Le nom du titulaire reste chez vous** : Google le reçoit seulement si l'application le donne.
- **Les secrets restent secrets** : aucune clé, aucun jeton ni code-barres dans un message, un affichage ou un journal.

Elle ne décide pas si un billet est valide, n'admet personne, n'envoie aucun courriel et ne garde aucune donnée.

Ce projet n'est lié ni à Apple ni à Google. Le paquet ne livre aucun de leurs certificats, images ou boutons.

## État

Testé avec des certificats, des clés et des réponses fabriqués pour les tests : aucun passe n'a encore été ouvert sur un
téléphone, et ni Apple ni Google n'ont été appelés. Essayez les vôtres sur de vrais téléphones avant d'ouvrir une
vente : voir [Tests](doc/fr/testing.md#sur-de-vrais-téléphones).

| Partie | État |
|---|---|
| Apple : billets d'événement, coupons, cartes de magasin, passes génériques | Implémenté et testé |
| Apple : service de mise à jour et notifications | Implémenté et testé |
| Google : billets d'événement et passes génériques | Implémenté et testé |
| Google : liens d'ajout | Implémenté et testé |
| Apple : cartes d'embarquement, plusieurs passes dans un fichier, NFC | Pas pris en charge |
| Google : cartes de fidélité, offres, cartes-cadeaux, rappels | Pas pris en charge |

## Documentation

| Document | Contenu |
|---|---|
| [Installation](doc/fr/installation.md) | Les prérequis et l'installation. |
| [Certificats et comptes](doc/fr/accounts.md) | Ce qu'il faut demander à Apple et à Google, et où le garder. |
| [Apple Wallet](doc/fr/apple.md) | Fabriquer un passe, ses images, et le garder à jour. |
| [Google Wallet](doc/fr/google.md) | Classes, objets, liens, mises à jour et annulation. |
| [Dans une application Symfony](doc/fr/symfony.md) | Chaque réglage, les routes, et le passe tel qu'il est maintenant, prêts à copier. |
| [Un registre dans une base de données](doc/fr/registry.md) | Les tables et la classe qui gardent les passes et les appareils. |
| [Montrer les boutons](doc/fr/buttons.md) | Une page accessible autour des passes. |
| [Vie privée et limites](doc/fr/privacy.md) | Ce qui part chez qui, l'effacement, et ce qu'un passe ne peut pas faire. |
| [Points d'extension](doc/fr/extension-points.md) | Ce que l'application implémente, et quand c'est stable. |
| [Tests](doc/fr/testing.md) | Les tests du paquet, et ceux de votre registre. |
| [Référence](doc/fr/reference.md) | Chaque type public, avec son rôle. |

## Démarrage rapide

```sh
composer require phil/wallet-passes
```

```php
use Phil\WalletPasses\Apple\ApplePass;
use Phil\WalletPasses\Apple\Artwork;
use Phil\WalletPasses\Apple\Field;
use Phil\WalletPasses\Apple\Fields;
use Phil\WalletPasses\Apple\PassPackager;
use Phil\WalletPasses\Apple\PassStyle;
use Phil\WalletPasses\Apple\SigningIdentity;
use Phil\WalletPasses\Barcode;
use Phil\WalletPasses\BarcodeFormat;
use Phil\WalletPasses\LocalizedText;

$identity = SigningIdentity::fromPem($certificate, $privateKey, '/path/to/wwdr.pem', 'pass.org.example.ticket', 'TEAM123456', $clock);

$pass = new ApplePass(
    PassStyle::EventTicket,
    '0190f6a0-0000-7000-8000-000000000001',
    'Example Hall',
    LocalizedText::of('en', ['en' => 'Ticket for the Big Night', 'fr' => 'Billet de la Grande nuit']),
    [new Barcode(BarcodeFormat::Qr, $admissionCode, $admissionCode)],
    new Fields(primary: [
        Field::dateTime('starts', LocalizedText::of('en', ['en' => 'Starts', 'fr' => 'Début']), $startsAt),
    ]),
    Artwork::of(['icon.png' => $icon, 'icon@2x.png' => $icon2x]),
);

$file = new PassPackager($identity, $clock)->package($pass);
```

Envoyez `$file` avec le type de contenu `PassPackager::MEDIA_TYPE`.

## Prérequis

PHP 8.5 ou une version plus récente, avec les extensions curl, filter, mbstring, openssl et zip.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.fr.md) et
le [code de conduite](CODE_OF_CONDUCT.fr.md). Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.fr.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir
[LICENSE](LICENSE).
