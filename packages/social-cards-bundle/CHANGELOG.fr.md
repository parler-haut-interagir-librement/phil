<!-- phil-dev source-sha256=410017d6d5c457a4a98cd16ddf2541ccf63faf697eb8626ec4cfe64199e962a2 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/social-cards-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.1.10-alpha.

### Modifié

- Les dépendances de développement acceptent `phil/media-bundle` 0.9, la version mineure qu'ouvre sa branche principale,
  ainsi que 0.8.

### Sécurité

- Refuse `phil/http-cache-tags-bundle` avant la 0.3 quand il est installé : les versions antérieures pouvaient laisser
  dans un cache partagé une page qui montre un fragment à ne pas garder.

## 0.1.9-alpha - 2026-12-26

### Modifié

- Accepte `phil/safe-http` 0.6, la version mineure qu'ouvre sa branche principale, ainsi que 0.5.1.

### Sécurité

- Refuse `phil/media-bundle` avant la 0.8.0-alpha, sa dernière version de sécurité, quand il est installé ; les versions
  antérieures ne sont plus acceptées.
- Exige `phil/social-cards` 0.1.4-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées. L'aperçu d'un lien ne meurt plus sur une page de quelques Kio dont l'arbre prendrait des centaines de Mio.

## 0.1.8-alpha - 2026-12-22

### Modifié

- Les dépendances de développement prennent `phil/http-cache-tags-bundle` 0.2 et `phil/media-bundle` 0.7, les versions
  mineures publiées le 2026-12-18, et aucune plus ancienne.

### Sécurité

- Exige `twig/twig` 3.32.1 : la version de sécurité de Twig du 2026-12-21 corrige les avis sur les versions antérieures,
  qui ne sont plus acceptées. Les avis corrigés : `CVE-2026-156287` (élevé), `CVE-2026-156288`, `CVE-2026-156285` et
  `CVE-2026-156286`.

## 0.1.7-alpha - 2026-12-18

### Sécurité

- Refuse `symfony/security-core` avant la 8.2.2 quand il est installé : le paquet s'en sert à l'exécution quand
  l'application l'a, et les versions de sécurité de Symfony du 2026-12-16 corrigent les avis sur les versions
  antérieures, qui ne sont plus acceptées. Les avis corrigés : `symfony/security-core` `CVE-2026-149612`,
  `CVE-2026-151742` et `CVE-2026-149627`.

## 0.1.6-alpha - 2026-12-16

### Modifié

- Les dépendances de développement acceptent `phil/media-bundle` 0.6, la version mineure qu'ouvre sa branche
  principale, en plus de la 0.4 et de la 0.5.
- Exige `phil/safe-http` 0.5, la version mineure publiée le 2026-12-15, et aucune plus ancienne.

### Sécurité

- Exige `symfony/http-foundation`, `symfony/http-kernel` et `symfony/routing` en 8.2.2 : les versions de sécurité de
  Symfony du 2026-12-16 corrigent les avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés :
  `symfony/http-foundation` `CVE-2026-149603` (élevé), `CVE-2026-149628` (élevé), `CVE-2026-151726` (élevé),
  `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`, `CVE-2026-151222` et `CVE-2026-150267` ;
  `symfony/http-kernel` `CVE-2026-149617` (élevé), `CVE-2026-149618`, `CVE-2026-149623`, `CVE-2026-149630`,
  `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` et `CVE-2026-151743` ; `symfony/routing` `CVE-2026-149619`,
  `CVE-2026-149620` et `CVE-2026-149621`.
- Exige `phil/safe-http` 0.5.1-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus acceptées.

## 0.1.5-alpha - 2026-12-11

### Sécurité

- Exige Symfony UX 3.9 (`symfony/ux-twig-component`), pour son durcissement des requêtes auxquelles les composants
  répondent ; les versions antérieures ne sont plus acceptées.

### Modifié

- Exige `phil/safe-http` 0.3.0-alpha, publiée en même temps que cette version ; les versions antérieures ne sont plus
  acceptées.
- Accepte `phil/safe-http` 0.4, la version mineure qu'ouvre sa branche principale, en plus de la 0.3.
- Les dépendances de développement acceptent `phil/media-bundle` 0.5, la version mineure de sa branche principale, en
  plus de la 0.4.

## 0.1.4-alpha - 2026-12-01

### Modifié

- Les dépendances de développement acceptent `phil/media-bundle` 0.3, la version mineure de sa branche principale et
  aucune plus ancienne, pour que le paquet s'installe seul à côté de ce bundle.

### Sécurité

- Exige `phil/social-cards` 0.1.2-alpha, qui n'accepte plus les versions vulnérables de ses propres dépendances ; les
  versions antérieures ne sont plus acceptées.
- Exige `phil/safe-http` 0.2.5-alpha, qui refuse une redirection de HTTPS vers HTTP et garde les secrets d'une adresse
  hors de ses messages d'erreur, et n'accepte plus les versions vulnérables de ses propres dépendances ; les versions
  antérieures ne sont plus acceptées.

## 0.1.3-alpha - 2026-11-29

### Sécurité

- `LinkPreviewController` demande `preview.access` au vérificateur d'autorisation, `IS_AUTHENTICATED` par défaut, avant
  de lire l'adresse, et répond `403` sinon : le point de terminaison des liens collés, qui récupère des pages d'autres
  sites, ne sert plus un visiteur non connecté quand sa route est importée hors du pare-feu des membres. Sans
  `symfony/security-core` et son vérificateur d'autorisation, le point de terminaison est refusé à tous ; un
  `preview.access` nul l'ouvre à tous les visiteurs.

## 0.1.2-alpha - 2026-11-25

### Modifié

- Exige la dernière version mineure de chaque dépendance (`twig/twig` 3.31, `phil/safe-http` 0.2,
  `symfony/cache-contracts` 3.8, `symfony/service-contracts` 3.8) et de chaque dépendance de développement
  (`symfony/ux-twig-component` 3.8, `symfony/http-client-contracts` 3.8).

### Sécurité

- Exige `twig/twig` 3.31.1 ou plus récent, qui corrige les avis sur son bac à sable publiés le 2026-11-24.

## 0.1.1-alpha - 2026-11-20

Les cartes peuvent être dessinées par ImageMagick, un message garde l'aperçu de lien que son auteur
a choisi, et `phil/media-bundle` 0.2 et `phil/safe-http` 0.2 sont acceptés. Une version corrective et non mineure : la
configuration de la 0.1.0 garde son sens, et le plancher de `phil/social-cards` bouge à l'intérieur de la 0.1.

### Ajouté

- `cards.renderer` : `gd`, la valeur par défaut, ou `imagick`, les cartes dessinées par `ImagickCardRenderer` de
  phil/social-cards — le texte de l'arabe, de l'hébreu et des écritures de l'Inde façonné quand ImageMagick est compilé
  avec libraqm —, refusé quand le conteneur est construit sans l'extension imagick ; le service
  `Phil\SocialCards\Contract\CardRenderer`, un alias du moteur de rendu choisi, que reçoit `CardGenerator`.
  `ext-imagick` est suggérée.
- `LinkPreviews::forMessage()` : l'aperçu qu'un message garde de son texte et du lien que son auteur a choisi — le
  premier lien quand aucun choix n'est envoyé, aucun quand l'aperçu a été retiré, et seulement un lien que contient le
  texte.

### Modifié

- `phil/media-bundle` 0.2 et `phil/safe-http` 0.2 sont acceptés à côté de 0.1.
- Le contrôleur Stimulus `link-preview` active sa cible `field` à sa connexion : rendu `disabled`, le champ n'est
  envoyé qu'avec le script, pour qu'un formulaire envoyé sans lui garde l'aperçu du premier lien.
- Il exige `phil/social-cards` 0.1.1 ou plus récent, dont le moteur de rendu `imagick` utilise
  l'`ImagickCardRenderer`.

## 0.1.0-alpha - 2026-11-12

### Ajouté

- `PhilSocialCardsBundle` et la configuration `phil_social_cards` : `site_name`, `locale`, `twitter_site`,
  `fediverse_creator`, `default_image`, `cards` (`enabled`, `directory`, `cache_max_age`, `async`,
  `default_template`, `templates`) et `preview` (`enabled`, `timeout`, `max_duration`, `max_bytes`, `max_redirects`,
  `cache_ttl`, `user_agent` sur une ligne, `limiter`) ; les langues, les identifiants, l'image par défaut et la forme de
  chaque gabarit vérifiés à la construction du conteneur.
- `SharePage`, les valeurs que fixe la requête, réinitialisées entre les requêtes ; `ShareMetadataSource`,
  autoconfigurée, les valeurs des modèles de l'application ; `ShareMetadataFactory`, les quatre couches des
  métadonnées d'une page, son adresse et sa langue tirées de la requête, un média de phil/media-bundle comme image,
  sinon sa carte.
- `social_meta()` et `social_page()`, dans `SocialMetaExtension`.
- `CardTemplates`, lus une fois par processus ; `CardRequest` et `CardRequestStore`, ce à partir de quoi une carte est
  dessinée, gardé en JSON par `DirectoryCardRequestStore` ; `SocialCards`, l'empreinte de la carte d'une page, mise en
  file la première fois, dessinée par un *worker* ou par la première requête qui la demande.
- `SocialCardController` : `/social-cards/{fingerprint}.png`, dans `config/routes.php`, `public` et `immutable` pour
  `cache_max_age`, avec l'empreinte comme `ETag` et un `304` ; étiqueté `social-card` et `social-card:<fingerprint>`
  avec phil/http-cache-tags-bundle.
- `CardQueue`, `MessengerCardQueue`, `GenerateSocialCard` — l'empreinte seule — et `GenerateSocialCardHandler`, avec
  Messenger.
- `PageFetcher` et `GuardedPageFetcher` : l'en-tête d'une page par phil/safe-http — des adresses de noms d'hôtes
  seulement, `NoPrivateNetworkHttpClient` à la première requête et à chaque redirection, redirections, temps et octets
  bornés —, seulement une réponse `200` en HTML, lue jusqu'à la fin de son en-tête ; le client est le service
  `phil_social_cards.safe_http_client`. `LinkPreviews`, les aperçus gardés dans `cache.app`, un lien mort gardé comme
  rien ; `firstIn()`, l'aperçu du premier lien d'un texte.
- Le composant `PhilSocialCards:LinkPreview`, son image chargée à la demande et sans référent ; `snapshot`, un aperçu
  gardé avec un message, affiché sans récupération ; aucun lien pour une adresse qui ne peut pas être récupérée.
- `LinkPreviewController` : `/social-cards/link-preview`, dans `config/link_preview_routes.php`, l'aperçu d'un lien
  collé en JSON, `204`, `400` ou `429` derrière le limiteur de débit de `preview.limiter`, `private`.
- Le contrôleur Stimulus `link-preview`, dans `assets/` : l'aperçu du premier lien d'un texte, construit à partir de
  nœuds de texte, son adresse dans un champ caché, que son auteur peut retirer.
- `phil:social-cards:check` : un chemin de l'application rendu, ou une adresse récupérée par le récupérateur gardé, ses
  balises listées et vérifiées, un échec sur une erreur.
- `RequiredServicesPass` : la file sans bus de messages, les images des médias sans leur extension, omises.
- La documentation dans `doc/`, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
