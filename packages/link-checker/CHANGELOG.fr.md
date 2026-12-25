<!-- phil-dev source-sha256=3e0718b366362594ad4496c07305967d770d643744cb723360a35aa6222db8d4 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/link-checker` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.2.1-alpha.

### Modifié

- Accepte `phil/safe-http` 0.6, la version mineure qu'ouvre sa branche principale, ainsi que 0.5.1.

### Sécurité

- Les mots d'une image étaient relus pour chaque candidat de son `srcset`, et ceux de liens imbriqués pour chaque lien
  autour d'eux : une page de 500 Ko prenait 12 secondes, une de 4 Mo plus de 30. Ils sont lus une fois par élément, et
  dans la limite de deux fois `maxBytes` par contenu, comptés par nœud et par octet ; au-delà, l'extraction s'arrête et
  dit qu'elle est tronquée (audit P-96).

## 0.2.0-alpha - 2026-12-22

### Ajouté

- Un 429 ou un 503 qui dit quand revenir par `Retry-After`, en secondes ou en date, reporte la demande suivante à son
  hôte : `HostThrottle` gagne `postpone()`, qu’`IntervalThrottle` respecte pendant `MAX_POSTPONEMENT` secondes au plus,
  et la raison du résultat à revoir donne le délai. La sonde prend une horloge pour les dates.
- Une variante de `srcset` que le navigateur écarte, ses descripteurs invalides (`0w`, `2x 640w`, un mot), est signalée
  invalide avec cette raison au lieu d’être demandée.
- `ContentLinks` et `LinkReport` portent le plan du site qui a listé la page, `$sitemap`, écrit dans les rapports texte
  et JSON.
- Le statut `Skipped`, pour une adresse non demandée par choix : une règle du robots.txt de son hôte l’exclut, par le
  nouveau port `RobotsPolicy` et son `Robots\RobotsTxtPolicy` (RFC 9309, `Robots\RobotsRules`), la raison citant la
  règle ; ou son hôte a déjà donné les `$samplePerHost` adresses de son échantillon dans le lot. `LinkReport` les liste
  par `skipped()` et les compte dans son résumé.

## 0.1.4-alpha - 2026-12-18

### Modifié

- Accepte `phil/url` 0.3, la version mineure qu'ouvre sa branche principale, ainsi que 0.2.

## 0.1.3-alpha - 2026-12-16

### Modifié

- Exige `phil/safe-http` 0.5 et `phil/url` 0.2, les versions mineures publiées le 2026-12-15, et aucune plus ancienne.

### Sécurité

- Exige `symfony/http-client` en 8.2.2 : les versions de sécurité de Symfony du 2026-12-16 corrigent les avis sur les
  versions antérieures, qui ne sont plus acceptées. Les avis corrigés : `symfony/http-client` `CVE-2026-151740` (élevé),
  `CVE-2026-149624`, `CVE-2026-149625`, `CVE-2026-149634`, `CVE-2026-149651`, `CVE-2026-149652`, `CVE-2026-151737`,
  `CVE-2026-151741` et `CVE-2026-149626`.
- Exige `phil/safe-http` 0.5.1-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus acceptées.

## 0.1.2-alpha - 2026-12-11

### Modifié

- Exige `phil/safe-http` 0.3.0-alpha et `phil/url` 0.1.6-alpha, publiées en même temps que cette version ; les versions
  antérieures ne sont plus acceptées.
- Accepte `phil/safe-http` 0.4, la version mineure qu'ouvre sa branche principale, en plus de la 0.3.

## 0.1.1-alpha - 2026-12-01

### Sécurité

- Exige `phil/safe-http` 0.2.5-alpha, qui refuse une redirection de HTTPS vers HTTP et garde les secrets d'une adresse
  hors de ses messages d'erreur, et n'accepte plus les versions vulnérables de ses propres dépendances ; les versions
  antérieures ne sont plus acceptées.
- Exige `phil/url` 0.1.2-alpha, qui lit un chemin comme l'ouvre un navigateur, pour que `..` et ses encodages ne passent
  plus un préfixe permis ; les versions antérieures ne sont plus acceptées.

## 0.1.0-alpha - 2026-11-24

### Ajouté

- `LinkExtractor` : les liens d'un contenu HTML — `a[href]`, `img[src]` et `srcset`, `link[href]`, `iframe[src]`,
  `source` — lus par `Dom\HTMLDocument` dans l'ordre du document, résolus d'après la page ou son premier `<base href>`
  selon la norme URL du WHATWG et lus par phil/url ; les autres schémas, les liens vides et `preconnect` laissés de côté
  ; les adresses qui ne peuvent pas être analysées gardées comme invalides, celles qui ne sont pas publiques comme
  refusées ; les mots de chaque lien sur une ligne ; borné en octets et en liens, avec `ExtractedLinks::$truncated`.
- `UrlNormalizer` : la clé de dédoublonnage sans le fragment, la requête triée par nom seulement avec `sortQuery`.
- `HttpLinkProbe` par-dessus phil/safe-http : `HEAD`, puis un `GET` qui ne lit aucun corps après une 405 ou une 501, ou
  un `GET` qui lit le HTML d'une page interne ; les réseaux privés refusés ; les redirections suivies dans les limites,
  permanentes seulement quand chacune est une 301 ou une 308 ; les 404 et 410 et les hôtes inconnus morts ; tout le
  reste à revoir, avec une courte raison ; le `User-Agent` `PhilLinkChecker/0.1`, fixé par les limites.
- `HostThrottle` et `IntervalThrottle` : un rythme par hôte sur une horloge Symfony, borné en hôtes, remis à zéro sur
  demande.
- `LinkChecker` : chaque adresse vérifiée une fois par lot, les résultats gardés dans un cache Symfony par une clé
  xxh128, un résultat à revoir pour une durée plus courte ; les ancres du contenu lui-même et des pages du site
  cherchées par `id` et `a[name]`, par `InternalPages` sans requête ou par HTTP, jamais jugées sur une page lue en
  partie ; des lots par `check(iterable)`.
- `LinkReport` et `CheckedLink` : les liens d'un contenu avec leur place, leur statut, leur code, leur cible et leur
  raison, triés en brisés, à revoir, redirigés et refusés, rendus en texte et en JSON.
- Les ports `LinkProbe`, `InternalPages` et `DeadLinkFixer`, et `InvalidOption` sous `LinkCheckerException`.
- La cible de fuzzing `extract`, le banc d'essai `ExtractBench`, et la documentation dans `doc/` : installation,
  vérification, points d'extension, intégration continue avec lychee, tests et référence.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
