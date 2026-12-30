<!-- phil-dev source-sha256=e3f8c12e7298a721aa687221012fd6c7195cc7472d49f360f3c860347d7c7a86 -->
# phil/webmention-bundle

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/webmention-bundle/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/webmention-bundle)

**Envoyez et recevez des Webmentions avec Symfony, à côté d'ActivityPub : chaque source vérifiée par phil/safe-http,
réponses et mentions j'aime lues dans les microformats2, modération et découverte des points de réception.**

phil/webmention-bundle est un bundle Symfony. Une [Webmention](https://www.w3.org/TR/webmention/) est la façon dont un
site dit à un autre qu'une page le lie : le site qui envoie poste deux adresses, la **source**, sa page, et la
**cible**, la page qu'elle lie, au **point de réception** que la cible nomme. Le bundle fait les deux côtés, écrit
d'après la recommandation du W3C, sans service hébergé entre les sites : un tel service verrait toutes les mentions.

La **réception** se fait en deux temps, comme la recommandation le demande. Le point de réception vérifie la requête —
une source publique, une cible parmi les hôtes du site, deux pages différentes — et garde la mention, **due** pour
vérification, en répondant `202` tout de suite : une requête ne fait jamais lire une page au site pendant que son
expéditeur attend. Ensuite `phil:webmention:verify`, lancé par un planificateur, lit chaque source par
`phil/safe-http` — adresses publiques seulement, temps, octets et redirections bornés — et vérifie qu'elle lie la cible.
Si oui, le **h-entry** de la page dit ce qu'est la mention — une réponse, une mention j'aime, un partage, un signet ou
une simple mention —, qui l'a écrite, un extrait et sa date. La **politique d'approbation** la montre alors tout de
suite, pour les domaines de confiance, ou la **retient** pour un modérateur, puisque n'importe qui peut envoyer une
mention. Renvoyer la même paire la rend due de nouveau : une page qui répond `410`, ou qui ne lie plus la cible, rend
sa mention **disparue**. La décision d'un modérateur est gardée par les vérifications suivantes.

L'**envoi** découvre le point de réception de chaque cible — l'en-tête `Link` d'abord, puis le premier élément `link`
ou `a` avec `rel="webmention"` — et y poste la source et la cible. `Sender::sendFor()` prend le contenu d'une page et
prévient chaque page d'un autre site qu'il lie et, à une mise à jour, celles que sa version précédente liait, pour que
leurs récepteurs puissent retirer une mention qui ne tient plus. Le bundle nomme son propre point de réception par un
en-tête `Link` sur les pages HTML de ses hôtes.

Rien du site de l'auteur n'est montré depuis ce site : sa photo n'est pas gardée, et le bundle ne montre aucun avatar,
pour qu'une vue de la page ne prévienne aucun autre site du lecteur.

## État

| Partie | État |
|---|---|
| `PhilWebmentionBundle` et sa configuration `phil_webmention` | Implémenté et testé |
| Le point de réception, `Receiver` et l'en-tête `Link` qui le nomme | Implémenté et testé |
| `Verifier` et `phil:webmention:verify` : la source lue, son lien vérifié, son h-entry lu (genre, auteur, extrait, date) | Implémenté, testé et fuzzé |
| `Mentions` : les mentions montrées à côté d'une page, seules ou en fils reconstruits quel que soit l'ordre d'arrivée des réponses, celles retenues, la décision d'un modérateur, l'effacement d'une mention | Implémenté et testé |
| `phil:webmention:purge` : les mentions rejetées et disparues effacées au-delà de `retention_days` (Loi 25) | Implémenté et testé |
| Les mentions retenues dans la file de `phil/moderation-bundle`, les réponses montrées comme commentaires de `phil/comments-bundle` | Implémenté et testé |
| Les mentions d'une personne dans l'export et l'effacement de `phil/privacy-bundle` | Implémenté et testé |
| `EndpointDiscovery` et `Sender` : le point de réception trouvé, les mentions d'un contenu envoyées | Implémenté, testé et fuzzé |
| Les mentions dans Doctrine DBAL (une table, ajoutée au schéma de l'ORM) ou en mémoire | Implémenté et testé |
| Un gabarit qui montre les mentions, l'envoi sur l'événement de publication partagé avec `phil/activitypub-bundle` et `phil/indexnow` | Pas écrit |

## Documentation

| Document | Contenu |
|---|---|
| [Installation](doc/fr/installation.md) | Les prérequis, l'installation, la route, la table et la vérification planifiée. |
| [Configuration](doc/fr/configuration.md) | Chaque option, avec un exemple. |
| [Réception](doc/fr/receiving.md) | Le point de réception, la vérification, ce qui est lu d'une source, la modération, les fils, la purge, les événements, et les liens avec la modération et les commentaires. |
| [Envoi](doc/fr/sending.md) | La découverte d'un point de réception, l'envoi, les cibles d'un contenu, les mises à jour et les suppressions. |
| [Demandes d'accès et d'effacement](doc/fr/privacy.md) | L'export et l'effacement des mentions d'une personne, avec `phil/privacy-bundle`. |
| [Points d'extension](doc/fr/extension-points.md) | Les services à remplacer, et quand c'est stable. |
| [Tests](doc/fr/testing.md) | Les tests du bundle et ses cibles de fuzz. |
| [Référence](doc/fr/reference.md) | Chaque classe et chaque service du bundle. |
| [Mise à niveau](UPGRADE.fr.md) | Ce qui change d'une version mineure à la suivante, et quoi faire. |

## Démarrage rapide

```php
// config/bundles.php
Phil\WebmentionBundle\PhilWebmentionBundle::class => ['all' => true],
```

```yaml
# config/packages/phil_webmention.yaml
phil_webmention:
    hosts: [example.com]
    trusted_sources: [friend.example]

# config/routes/phil_webmention.yaml
phil_webmention:
    resource: '@PhilWebmentionBundle/config/routes.php'
    prefix: /webmention
```

```sh
# every minute, from cron or Symfony Scheduler
bin/console phil:webmention:verify
# every day
bin/console phil:webmention:purge
```

```php
// beside the page: the mentions shown
foreach ($mentions->threadsFor('https://example.com/post') as $thread) {
    // $thread->mention->kind, ->author?->name, ->author?->url, ->content, ->source; $thread->replies, threads too
}

// once the page is published, or changed
$sender->sendFor(Url::fromString('https://example.com/post'), $html, $previousHtml);
```

## Prérequis

PHP 8.5 ou une version plus récente avec les extensions DOM, libxml, mbstring, sodium et URI, Symfony 8.2.2 ou une
version plus récente avec Doctrine DBAL 4, un service d'horloge PSR-20 (FrameworkBundle en inscrit un avec
`symfony/clock`), `phil/safe-http` et `phil/url`.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).
