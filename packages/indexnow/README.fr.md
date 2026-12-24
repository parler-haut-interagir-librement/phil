<!-- phil-dev source-sha256=068af0665bbd11981fcc437b9b437f886354cf2406042f2bf6cd23932ce9764d -->
# phil/indexnow

**Dit aux moteurs de recherche, par IndexNow, quelles pages sont passées en ligne, ont changé ou sont passées hors
ligne, pour qu'ils reviennent bientôt plutôt qu'à leur prochaine exploration.**

phil/indexnow écoute les événements `PagePublished` et `PageRetired` de `phil/publishing` et soumet l'adresse canonique
de chaque page à un point d'accès IndexNow, qui la partage avec chaque moteur participant : Bing, Yandex, Seznam, Naver
et les autres. Google ne lit pas IndexNow ; son plan du site lui suffit.

- Seule l'**adresse canonique** d'une page est annoncée, et seulement si la page **peut être indexée** : une page
  marquée `noindex` ne l'est jamais. Une page retirée est annoncée aussi, pour que les moteurs constatent son départ.
- Chaque **hôte** a sa propre **clé**, servie dans un fichier texte sur cet hôte ; un site sur deux hôtes compte pour
  deux sites, soumis à part. Un fichier de clé placé dans un dossier ne répond que des adresses de ce dossier.
- Les adresses sont **mises en file, chacune une fois**, puis soumises ensemble par `flush()` : une requête par hôte
  et par tranche de 10 000 adresses. Une rafale de modifications d'une même page donne une adresse dans une requête.
- Ce que le point d'accès n'a pas pu prendre pour l'instant — occupé, en échec, injoignable — reste en file pour le
  prochain envoi du même processus, et un envoi s'arrête devant un point d'accès occupé ou injoignable ; ce qu'il a refusé
  pour son contenu est abandonné. Chaque requête est **journalisée** avec son hôte, son nombre d'adresses et la réponse,
  jamais rien d'un visiteur.

C'est une librairie PHP pure sur `phil/publishing`, `phil/url`, `psr/log` et les contrats du client HTTP de Symfony.
Elle ne diffuse rien et ne stocke rien : la file vit dans la mémoire du processus, qui la vide une fois son travail
fini, la requête servie ou la commande passée. L'application sert le fichier de clé depuis sa propre route. Dans une application Symfony, `phil/indexnow-bundle` fait
l'un et l'autre : il sert le fichier de clé et vide la file une fois la réponse envoyée.

## État

| Partie | État |
|---|---|
| `Key` et `Site` : une clé par hôte, à la racine ou dans un dossier ; `Key::generate()` | Implémenté et testé |
| `IndexNow` : chaque adresse en file une fois, envoi par hôte en requêtes de 10 000 au plus, reprise de ce qui peut l'être | Implémenté et testé |
| `IndexNowListener` sur `PagePublished` et `PageRetired`, pages indexables seulement | Implémenté et testé |
| `HttpSubmissionSender` sur le client HTTP de Symfony, sans redirection, attente bornée | Implémenté et testé |
| `Outcome` lu des codes d'état du protocole ; un journal sans donnée de visiteur | Implémenté et testé |
| Le fichier de clé servi par `IndexNow::keyFile()` | Implémenté et testé |
| Une cible de fuzz sur les clés, les sites et les soumissions | Implémenté et testé |

## Documentation

| Document | Ce qu'il couvre |
|---|---|
| [Installation](doc/fr/installation.md) | Prérequis, installation et construction du service. |
| [Soumettre](doc/fr/submitting.md) | Ce qui est mis en file et quand, les requêtes, les réponses, les reprises et le journal. |
| [Points d'extension](doc/fr/extension-points.md) | Ce qu'une application peut remplacer ou ajouter, et quand c'est stable. |
| [Tests](doc/fr/testing.md) | Les tests du paquet, et tester du code qui soumet. |
| [Référence](doc/fr/reference.md) | Chaque type public, avec son rôle. |

## Démarrage rapide

```sh
composer require phil/indexnow symfony/http-client
```

```php
use Phil\Indexnow\HttpSubmissionSender;
use Phil\Indexnow\IndexNow;
use Phil\Indexnow\IndexNowListener;
use Phil\Indexnow\Key;
use Phil\Indexnow\Site;
use Phil\Publishing\PagePublished;
use Phil\Publishing\PageRetired;
use Symfony\Component\HttpClient\HttpClient;

$indexNow = new IndexNow(
    [new Site('example.org', new Key($key))],
    new HttpSubmissionSender(HttpClient::create()),
    $logger,
);

$dispatcher->addListener(PagePublished::class, $listener = new IndexNowListener($indexNow));
$dispatcher->addListener(PageRetired::class, $listener);

// Once the response is sent, in the process that queued:
$indexNow->flush();
```

## Prérequis

PHP 8.5 ou une version plus récente avec `ext-mbstring` et `ext-sodium`, `phil/publishing`, `phil/url`, `psr/log` et
`symfony/http-client-contracts` ; une implémentation des contrats, comme `symfony/http-client`, pour envoyer.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).
