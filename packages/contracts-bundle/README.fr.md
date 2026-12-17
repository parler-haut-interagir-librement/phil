<!-- phil-dev source-sha256=a54cac30de2380b5289b0d2c5f9a25fd9918e67ac46df3567794b61ab5ed8d4e -->
# phil/contracts-bundle

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/contracts-bundle/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/contracts-bundle)

**Des contrats pour Symfony : gabarits versionnés, signataires l'un après l'autre ou tous à la fois, signatures liées
au SHA-256 du document, journal, rappels, échéance, résiliation, renouvellement et certificat d'achèvement.**

phil/contracts-bundle rédige un contrat à partir d'un gabarit — une entente de service, un bail, une entente de
bénévolat, une licence —, ses champs remplis avec les données de l'application et échappés selon le format du gabarit,
pour qu'une valeur n'ajoute jamais de balisage. Le document est fixé avec son SHA-256 dès sa rédaction, avec la version
du gabarit : un gabarit corrigé plus tard ne change jamais un contrat déjà rédigé.

Le contrat est envoyé à ses signataires par un lien chacun, l'un après l'autre dans l'ordre des rôles du gabarit, ou
tous à la fois. Un lien porte un jeton aléatoire de 256 bits dont seule l'empreinte est gardée ; il ouvre le document,
et le signe avec le nom tapé du signataire, l'empreinte du document que sa page a montré, et l'adresse et le navigateur
d'où il vient. Les signataires qui tardent reçoivent un nouveau lien à quelques jours d'intervalle, qui remplace le
précédent ; passé le délai, tous les liens se ferment. Un signataire peut refuser, ce qui ferme le contrat.

Chaque étape s'inscrit au journal du contrat, jamais modifié. Une fois que tous les signataires ont signé, le contrat
est en vigueur pour sa durée, renouvelé à partir de sa fin, ou résilié ; on l'avise une fois par échéance qu'il prend
fin bientôt. Son certificat d'achèvement réunit l'empreinte du document, chaque signature et le journal, à garder avec
le document.

Il consigne ce qui s'est passé sur le site qui le garde. Ce n'est ni une signature électronique qualifiée ni un avis
juridique : la valeur d'un contrat ainsi signé dépend du droit qui le régit.

C'est un bundle Symfony ; avec DoctrineBundle, les contrats, les signataires et les journaux sont mappés sur leurs
modèles du Domain et stockés.

## État

| Partie | État |
|---|---|
| Gabarits : code, version, titre, format, champs échappés pour le texte, Markdown ou HTML, rôles, ordre, délai, durée | Implémenté et testé |
| Brouillons rendus une fois, fixés avec leur SHA-256 et la version du gabarit | Implémenté et testé |
| Signature par lien, l'un après l'autre ou tous à la fois ; seule l'empreinte du jeton gardée ; un lien signe une fois | Implémenté et testé |
| Signatures liées à l'empreinte du document, avec le nom tapé, l'adresse IP et le navigateur | Implémenté et testé |
| Refus, rappels avec un nouveau lien, expiration au délai, retrait et résiliation | Implémenté et testé |
| Durée, renouvellement à partir de la fin, et une échéance annoncée une fois | Implémenté et testé |
| Journal de chaque étape, et certificat d'achèvement en données ou en texte | Implémenté et testé |
| Événements pour les courriels et les processus de l'application ; la commande quotidienne | Implémenté et testé |
| Les contrats et les signatures dans une demande d'accès de phil/privacy-bundle | Implémenté et testé |
| Stockage sur Doctrine | Implémenté et testé |

## Documentation

| Document | Contenu |
|---|---|
| [Installation](doc/fr/installation.md) | Les prérequis, l'installation, les tables, la commande quotidienne. |
| [Configuration](doc/fr/configuration.md) | Chaque option, avec un exemple. |
| [Contrats](doc/fr/contracts.md) | Gabarits, statuts, liens de signature, journal, rappels, renouvellement, certificat. |
| [Points d'extension](doc/fr/extension-points.md) | Les services à remplacer, les événements à écouter, et quand c'est stable. |
| [Tests](doc/fr/testing.md) | Les tests du bundle, et comment les lancer. |
| [Référence](doc/fr/reference.md) | Chaque classe et chaque service du bundle. |

## Démarrage rapide

```php
// config/bundles.php
Phil\ContractsBundle\PhilContractsBundle::class => ['all' => true],
```

```yaml
# config/packages/phil_contracts.yaml
phil_contracts:
    templates:
        service-agreement:
            version: 2
            title: Service agreement
            format: html
            signers: [client, provider]
            term_months: 12
            body: |
                <p>{{ client }} hires {{ provider }} for {{ fee }} a month.</p>
```

```php
$contract = $contracts->draft('service-agreement', 'customer-42', ['client' => 'Ada', 'provider' => 'Acme', 'fee' => '500 $'], [
    'client' => new SignerDetails('Ada Lovelace', 'ada@example.com', 'user-42'),
    'provider' => new SignerDetails('Bob Babbage', 'bob@acme.example'),
], $now);
$contracts->send($contract->id, $now);   // SignatureRequested carries the client's link
```

## Prérequis

PHP 8.5 ou plus récent et Symfony 8.2 ou plus récent ; Doctrine ORM 3.8 ou plus récent pour le stockage.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).
