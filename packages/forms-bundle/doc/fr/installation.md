<!-- phil-dev source-sha256=c1070fc3e6a9f4e81f624118bed944582ceb7c67f62d2b89df28a47ce644dd57 -->
# Installation

| Prérequis | Version | Raison |
|---|---|---|
| PHP | 8.5 ou plus récent | Le plancher que déclare le bundle |
| `ext-filter`, `ext-mbstring` | toute | Les adresses courriel ; les longueurs en caractères |
| `doctrine/orm` | ^3.7 | Les formulaires et les entrées |
| `phil/spam-protection-bundle` | ^0.1 | La protection de chaque formulaire |
| `phil/standard-webhooks` | ^0.1 | La signature des webhooks |
| `phil/url` | ^0.1.6 | La lecture de l'URL du webhook |
| `symfony/form`, `symfony/http-foundation`, `symfony/http-kernel` | ^8.2 | La page d'un formulaire |
| `symfony/dependency-injection`, `symfony/config`, `symfony/uid` | ^8.2 | Le bundle ; les identifiants |
| `psr/clock` | ^1.0 | La réception et l'expiration d'une entrée, et l'horodatage du webhook ; le service `clock` du conteneur, que FrameworkBundle enregistre une fois `symfony/clock` installé |
| `twig/twig` | ^3.21 | La page et le courriel |
| `symfony/mailer`, `symfony/http-client`, `symfony/console` | facultatif | Le courriel ; le webhook ; `phil:forms:purge`, `phil:forms:reread-webhooks` et `phil:forms:rekey-addresses` |
| `symfony/routing` | facultatif | L'importation de `config/routes.php` |
| `phil/privacy-bundle` | facultatif | Les demandes d'accès et d'effacement trouvent les entrées qui concernent une personne |
| `symfony/security-core` | facultatif | La personne connectée est conservée avec ses entrées |
| `symfony/key-management` | pour les champs sensibles | Les valeurs des champs sensibles scellées sous une clé maîtresse d'un KMS |
| `phil/form-logic` | facultatif | Les conditions appliquées aussi dans le navigateur, et lues comme tout son sous-ensemble de JsonLogic |
| `phil/access-links` | facultatif | Un lien à elle pour chaque personne, qui répond sans se connecter |
| `symfony/asset-mapper` | facultatif | Servir le contrôleur qui compte les formulaires abandonnés |

```sh
composer require phil/forms-bundle
```

## La recette

La recette Flex du bundle l'enregistre dans `config/bundles.php`, écrit `config/packages/phil_forms.yaml` avec les
valeurs par défaut ci-dessous — pas de courriel, pas de webhook, champs sensibles refusés — et
`config/routes/phil_forms.yaml`, qui importe la page de chaque formulaire sous `/forms`. Flex enregistre
`PhilSpamProtectionBundle` avec son paquet. La recette se trouve dans le dépôt de recettes de PHIL, lu une fois que
l'application liste ce dépôt dans `extra.symfony.endpoint` ; sans cela, enregistrez les bundles et écrivez la
configuration à la main, comme ci-dessous.

## À la main

```php
// config/bundles.php
return [
    // ...
    Phil\SpamProtectionBundle\PhilSpamProtectionBundle::class => ['all' => true],
    Phil\FormsBundle\PhilFormsBundle::class => ['all' => true],
];
```

Sans `PhilSpamProtectionBundle`, le conteneur refuse de se construire.

```yaml
# config/packages/phil_forms.yaml
phil_forms:
    sender: site@example.com                    # null: no email
    subject_prefix: '[Site] '
    webhook_secret: '%env(FORMS_WEBHOOK_SECRET)%'  # whsec_…; null: no webhook
    template: '@PhilForms/form.html.twig'       # the page of a form
    digest_key: '%kernel.secret%'               # the key of the addresses' digests
    previous_digest_keys: []                    # the keys it replaced, newest first, seven at most
    allow_unsealed_sensitive: false             # true keeps sensitive values as sent when no sealer is configured
    sealing:
        key: null                               # a master key of the KMS; null: no sealer, sensitive fields refused
        kms: null                               # a client such as key_management.vault; null: the default client
    abandonment: false                          # true counts, by field, the forms left without being sent
    links:
        keys: []                                # the keys of the personal links; none: no personal links
```

```yaml
# config/routes/phil_forms.yaml
phil_forms:
    resource: '@PhilFormsBundle/config/routes.php'
    prefix: /forms
```

## Tables

Avec DoctrineBundle, le bundle mappe lui-même ses entités. Les migrations de l'application créent cinq tables :

| Table | Contenu |
|---|---|
| `phil_form` | Un formulaire : sa clé, son titre, ses champs (JSON), ses destinataires (JSON), ses autres notifications (`notifications`, JSON), son webhook, sa conservation, s'il est ouvert, le champ de courriel qui nomme la personne (`subject_field`) |
| `phil_form_entry` | Une entrée : son formulaire, ses valeurs (JSON), sa date d'arrivée et sa date de suppression, sa langue, l'identifiant de la personne (`subject`) et l'empreinte de son adresse (`email_digest`), chacun indexé, les champs dont les valeurs sont scellées (`sealed_fields`, JSON), et l'empreinte à clé de la page envoyée (`sent_key`), unique |
| `phil_form_choice_count` | Les places occupées dans un choix : son formulaire, son champ (`field_name`) et son choix, la clé, et le décompte (`taken`) |
| `phil_form_attachment` | Un fichier joint à une entrée : sa référence, unique, et son entrée, nulle une fois l'entrée partie et le fichier encore à supprimer |
| `phil_form_abandonment` | Les fois où un formulaire a été quitté après un champ : son formulaire et son champ (`field_name`), la clé, et le décompte (`abandoned`) |

Avec `links.keys`, les deux tables de `phil/access-links` rejoignent le schéma de la connexion par défaut, et la
migration les crée aussi.

### Collation des clés

**Les clés se comparent octet par octet**, comme PHP les compare. Un formulaire se trouve par sa clé, une entrée par
l'identifiant de sa personne, un compte de places par son choix, chacun tel qu'il a été écrit : le formulaire `Contact`
n'est jamais trouvé pour `contact`, les entrées de `Ann` ne sont jamais listées ni effacées pour `ann`, et les places
du choix `Yes` ne sont jamais comptées pour `yes`.
`BinaryKeysListener` donne à ces champs la collation binaire quand l'ORM charge leurs métadonnées sur MySQL ou
MariaDB ; l'association elle-même reste la même sur toutes les plateformes.

| Table | Colonnes en `utf8mb4_bin` sur MySQL et MariaDB |
|---|---|
| `phil_form` | `id`, `form_key` |
| `phil_form_entry` | `id`, `form`, `locale`, `subject`, `email_digest`, `sent_key` |
| `phil_form_choice_count` | `form`, `field_name`, `choice` |
| `phil_form_attachment` | `id`, `entry`, `reference` |
| `phil_form_abandonment` | `form`, `field_name` |

Sur MySQL et MariaDB, ces colonnes prennent le jeu de caractères `utf8mb4` et la collation `utf8mb4_bin`, selon la
plateforme de la connexion : la collation par défaut de MySQL 8, `utf8mb4_0900_ai_ci`, ne distingue ni la casse ni les
accents. Les collations par défaut de PostgreSQL sont déterministes, égales seulement quand les octets le sont, et
SQLite compare les octets : leurs colonnes gardent la valeur par défaut.

#### Mise à niveau depuis 0.5

`doctrine:migrations:diff` écrit la migration qui ajoute `sent_key` à `phil_form_entry`. Exécutez-la avec le
déploiement : toute lecture d'une entrée la lit. Voir les [notes de mise à niveau](../../UPGRADE.fr.md).

#### Mise à jour depuis la 0.4

`doctrine:migrations:diff` écrit la migration qui crée `phil_form_attachment` et `phil_form_abandonment`. Exécutez-la
avec le déploiement : le retrait d'un formulaire ou d'une entrée, et `phil:forms:purge`, les lisent quelle que soit la
configuration.

#### Mise à niveau depuis 0.1

Les tables d'une installation 0.1 sur MySQL ou MariaDB gardaient la collation de la connexion.
`doctrine:migrations:diff` écrit la migration qui amène les colonnes ci-dessus à `utf8mb4_bin` ; exécutez-la avec
`doctrine:migrations:migrate`. Sur PostgreSQL et SQLite, le diff ne contient que le changement ci-dessous.

Le diff retire aussi la valeur par défaut `'[]'` de `phil_form.notifications` et de `phil_form_entry.sealed_fields`,
sur toutes les plateformes : MySQL refuse une valeur par défaut littérale sur une colonne JSON, et le bundle écrit les
deux colonnes sur chaque ligne qu'il crée.

Les colonnes de jointure `form` sont converties avec les identifiants qu'elles référencent, et MySQL refuse de
changer un côté d'une clé étrangère avant l'autre. Mettez `SET FOREIGN_KEY_CHECKS = 0` au début du `up()` de la
migration et `SET FOREIGN_KEY_CHECKS = 1` à sa fin ; les clés étrangères restent, et sont vérifiées de nouveau une fois
les deux côtés convertis :

```php
public function up(Schema $schema): void
{
    $this->addSql('SET FOREIGN_KEY_CHECKS = 0');
    // The statements doctrine:migrations:diff wrote.
    $this->addSql('SET FOREIGN_KEY_CHECKS = 1');
}
```

Le changement ne fait que distinguer davantage les valeurs : aucune ligne existante ne brise donc une clé unique.
Il sépare ce que la collation insensible à la casse réunissait : les lignes dont les clés ne diffèrent que par la
casse, qu'une recherche par l'une ou l'autre graphie retournait ensemble, se trouvent chacune par leur propre graphie
dès la migration, et une clé que l'application cherche dans une autre casse que celle où elle l'a écrite cesse de
correspondre. Avant de migrer, listez les clés écrites en plus d'une casse :

```sql
SELECT subject, COUNT(*) AS row_count FROM phil_form_entry
GROUP BY subject HAVING COUNT(DISTINCT CAST(subject AS BINARY)) > 1;
```

Chaque ligne est une clé sous plusieurs graphies. Gardez-les distinctes, ou ramenez les lignes à la graphie
qu'utilise l'application avec un `UPDATE` avant la migration. Une clé unique ne peut contenir deux telles graphies sous
l'ancienne collation, donc les colonnes d'une clé unique n'ont pas besoin de vérification.

## Configuration

| Clé | Valeur par défaut | Rôle |
|---|---|---|
| `sender` | `null` | L'adresse depuis laquelle les entrées sont envoyées par courriel ; null n'envoie aucun courriel |
| `subject_prefix` | `''` | Placé avant le titre du formulaire dans le sujet |
| `webhook_secret` | `null` | Le secret de Standard Webhooks, `whsec_…` ; null ne poste à aucun webhook |
| `template` | `@PhilForms/form.html.twig` | La page d'un formulaire |
| `digest_key` | `%kernel.secret%` | La clé des empreintes d'adresses qui nomment la personne que concerne une entrée |
| `previous_digest_keys` | `[]` | Les clés que `digest_key` a remplacées, la plus récente d'abord, sept au plus ; voir [Changer la clé](entries.md#changer-la-clé-des-adresses) |
| `allow_unsealed_sensitive` | `false` | Conserve les valeurs sensibles telles qu'envoyées quand aucun scelleur n'est configuré, au lieu de refuser un formulaire qui a un champ sensible ; voir l'avertissement dans [Entrées et conservation](entries.md#conserver-les-valeurs-sensibles-telles-quenvoyees) |
| `sealing.key` | `null` | La clé maîtresse du KMS qui scelle les valeurs sensibles ; null ne configure aucun scelleur |
| `sealing.kms` | `null` | Le service d'un client du composant KeyManagement ; null pour son client par défaut |
| `abandonment` | `false` | Compte, par champ, les fois où un formulaire est quitté sans être envoyé ; voir [Formulaires](forms.md#où-un-formulaire-est-abandonné) |
| `links.keys` | `[]` | Les clés de l'empreinte à clé des liens personnels, au plus huit de 32 octets ou plus ; vide : aucun lien personnel. Voir [Formulaires](forms.md#un-lien-personnel) |

## Protection contre le CSRF

Quand l'application protège ses formulaires contre le CSRF, le jeton de celui-ci est **sans état** : le bundle lui donne
un identifiant à lui, `phil_forms_entry`, et l'ajoute à `framework.csrf_protection.stateless_token_ids`. La page n'ouvre
aucune session et ne dépose aucun témoin. Le `token_id` que l'application fixe pour ses formulaires n'atteint pas les
types de formulaire d'un bundle : c'est pourquoi le bundle nomme le sien.

Gardez quand même la page hors de tout cache HTTP : elle porte le jeton de `phil/spam-protection-bundle`, accepté une
seule fois. Servie par un cache, elle donne à tout le monde le même jeton, et seule la première personne qui envoie le
formulaire passe. Symfony répond `Cache-Control: no-cache, private` tant que l'application ne règle rien d'autre.

Symfony accepte alors un envoi selon sa provenance : `Sec-Fetch-Site: same-origin`, sinon un `Origin` ou un `Referer` du
site ; le contrôleur Stimulus `csrf-protection` de sa recette ajoute un jeton aléatoire envoyé deux fois, pour les
navigateurs qui n'envoient aucun des trois. Ce qui fait refuser un formulaire légitime, ou perdre l'avantage :

| Piège | Ce qui arrive | Quoi faire |
|---|---|---|
| Un autre `csrf_token_id` donné au formulaire, absent de `stateless_token_ids` | Le jeton retourne dans la session : la page en ouvre une, et une page en cache porte le jeton de quelqu'un d'autre | Inscrire chaque identifiant qu'utilisent les formulaires de l'application |
| Un mandataire inverse qui ne dit pas le schéma ou l'hôte | Un navigateur sans `Sec-Fetch-Site` est refusé : son `Origin` est `https://…`, et l'application se croit en `http://…` | Envoyer les en-têtes `X-Forwarded-*` et régler `framework.trusted_proxies` |
| Un formulaire de `www.example.com` envoyé à `example.com` | `same-site` n'est pas `same-origin` : refusé, exprès, car un sous-domaine peut être en d'autres mains | Servir la page et son action depuis une seule origine |
| `Referrer-Policy: no-referrer` | Le navigateur envoie `Origin: null` ; sans `Sec-Fetch-Site`, il est refusé à moins que le contrôleur ne tourne | `same-origin` ou `strict-origin-when-cross-origin` |
| `check_header: true` | Le jeton doit aussi venir dans un en-tête, que seul JavaScript envoie une fois le contrôleur exécuté | Le laisser à `false` pour les formulaires envoyés sans JavaScript |
| Un formulaire écrit à la main, ou `render_rest: false` sans `form._token` | Aucun jeton : refusé | Produire le formulaire avec `_form.html.twig`, ou le terminer par `form_end` |
| Un test fonctionnel qui envoie sans avoir chargé la page | Aucune origine : refusé | Envoyer `HTTP_SEC_FETCH_SITE: same-origin` |

Dans une session où le jeton envoyé deux fois a déjà été accepté, Symfony refuse une requête ultérieure qui ne l'a pas :
un contrôleur chargé sur certaines pages seulement fait échouer les autres. Le refus est une erreur du formulaire
entier, à son sommet, et sa raison est dans le journal, jamais sur la page.

## Avec phil/form-logic

Avec `phil/form-logic` installé, la page écrit le contrôleur Stimulus de la bibliothèque sur un formulaire dont des
champs ont des conditions, et le navigateur les affiche et les masque à mesure que le formulaire se remplit ; le
contrôleur est servi par AssetMapper et StimulusBundle, comme la bibliothèque le décrit dans son `doc/installation.md`,
et la page de l'application charge l'import map — voir [Formulaires](forms.md#dans-le-navigateur). Un alias du port
`ConditionEvaluator` vers son `JsonLogicConditions` lit en outre les conditions comme tout le sous-ensemble de
JsonLogic de la bibliothèque ; voir [Formulaires](forms.md#conditions-plus-riches-avec-philform-logic).

## Champs sensibles

Un formulaire qui a un champ sensible a besoin d'un scelleur : installez `symfony/key-management`, enregistrez son
`KeyManagementBundle` avec un client, et nommez une clé maîtresse de ce client dans `sealing.key`, comme le montre
[Entrées et conservation](entries.md#valeurs-sensibles). Sans scelleur, un tel formulaire est refusé, sauf si
`allow_unsealed_sensitive` est vrai.
