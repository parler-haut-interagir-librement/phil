<!-- phil-dev source-sha256=740dfdaa73816f28a3441744edbae67a9123bf306e802ca095e481842b459a63 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/svg-blocks-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.1.6-alpha.

### Sécurité

- **Reconstruisez l'image du service Mermaid** : elle prend maintenant KaTeX 0.18.2 au moins, qui corrige
  CVE-2026-103923 (GHSA-238p-pmpm-9mq7) ; Mermaid 11 en demandait une version antérieure. Une image construite avant
  garde la version vulnérable.

### Modifié

- La documentation dit que les [formules d'un diagramme Mermaid](doc/fr/diagrams.md#les-formules-dans-un-diagramme), entre
  `$$` et `$$`, ne s'affichent pas dans un document.
- Les dépendances de développement prennent `phil/block-editor-bundle` 0.2, la version mineure publiée avec lui, et
  aucune plus ancienne.

## 0.1.5-alpha - 2026-12-26

### Modifié

- Accepte `phil/ujo` 0.4, la version mineure qu'ouvre sa branche principale, ainsi que 0.3.

### Sécurité

- Exige `phil/svg-blocks` 0.1.5-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées. La clé d'un dessin ne vaut plus pour un balisage écrit par l'auteur d'un document. Les dessins conservés
  auparavant sont affichés avec le rendu propre de leurs blocs jusqu'à ce que chaque document soit enregistré ou
  dessiné de nouveau.
- **Reconstruisez l'image du service Mermaid** : une image construite avant dessine avec les versions de son jour. L'image
  prend maintenant Mermaid 11.16.1 au moins, qui corrige CVE-2026-71437, CVE-2026-50159, CVE-2026-41148 et
  CVE-2026-41159, depuis un fichier de verrouillage, sous Node.js 24.24.0, une version de sécurité, avec le Puppeteer 25
  fait pour le Chromium de Debian. Elle ne fixait aucun plancher à Mermaid et tournait sous Node.js 22.11.0.
- La raison d'un diagramme refusé ne nomme plus de fichiers du service quand mermaid-cli sert le code de Mermaid.

## 0.1.4-alpha - 2026-12-18

### Sécurité

- Ne lit le corps d'un aperçu que jusqu'à un octet après `preview.max_bytes`, et répond `413` à partir de là : le corps
  entier était lu en mémoire avant la vérification de la limite, si bien qu'une requête de toute taille admise en amont
  était tenue en entier.
- Dessine chaque diagramme Mermaid dans un contexte de navigateur qui lui est propre, et ne ferme que ce contexte quand
  le diagramme dépasse son délai : le navigateur entier était fermé, avec les pages des diagrammes que d'autres
  auteurs dessinaient à côté.

- Refuse `symfony/form`, `symfony/http-foundation` et `symfony/routing` avant la 8.2.2 quand ils sont installés : le
  paquet s'en sert à l'exécution quand l'application les a, et les versions de sécurité de Symfony du 2026-12-16
  corrigent les avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés : `symfony/form`
  `CVE-2026-151734` et `CVE-2026-149616` ; `symfony/http-foundation` `CVE-2026-149603` (élevé), `CVE-2026-149628`
  (élevé), `CVE-2026-151726` (élevé), `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`, `CVE-2026-151222` et
  `CVE-2026-150267` ; `symfony/routing` `CVE-2026-149619`, `CVE-2026-149620` et `CVE-2026-149621`.
- Exige `phil/svg-sanitizer` 0.2.0-alpha, son dernier correctif de sécurité ; les versions antérieures ne sont plus
  acceptées.
- Exige `phil/ujo` 0.3.0-alpha, son dernier correctif de sécurité ; les versions antérieures ne sont plus acceptées.

## 0.1.3-alpha - 2026-12-16

### Modifié

- Exige `phil/ujo` 0.2, la version mineure publiée le 2026-12-15, et aucune plus ancienne.

### Sécurité

- Exige `phil/qr-code` 0.1.3-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus acceptées.
- Exige `phil/svg-blocks` 0.1.3-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées.

## 0.1.2-alpha - 2026-12-08

### Sécurité

- Exige `phil/qr-code` 0.1.2-alpha, qui vérifie les adresses d'un contenu courriel avec `phil/email-address` ; les
  versions antérieures ne sont plus acceptées.
- Exige `phil/svg-blocks` 0.1.2-alpha, qui n'accepte plus les versions de `phil/qr-code` antérieures à son correctif de
  sécurité ; les versions antérieures ne sont plus acceptées.

## 0.1.1-alpha - 2026-12-01

### Sécurité

- Exige `phil/latex-mathml` 0.1.1-alpha, qui n'accepte plus les versions vulnérables de ses propres dépendances ; les
  versions antérieures ne sont plus acceptées.
- Exige `phil/svg-blocks` 0.1.1-alpha, qui signe un dessin sous une clé que HKDF dérive du secret, et non plus sous le
  secret lui-même ; les versions antérieures ne sont plus acceptées.

## 0.1.0-alpha - 2026-11-27

### Ajouté

- La configuration : le secret de signature, le niveau des codes QR, la taille des graphiques, les limites des
  formules et leur budget de macros, le service Mermaid (adresse, délai, en arrière-plan ou non, documents), et
  l'aperçu.
- Les formules dessinées avec chaque construction de `phil/latex-mathml` : les macros, les couleurs, les liens, les
  boîtes, les numéros d'équation, les filets et la notation chimique.
- `StoredMarkupTypeExtension` et `StoredMarkupTransformer` : les blocs des documents de `UjoType` et du champ de
  l'éditeur de blocs dessinés à la soumission, les dessins qu'a envoyés un client écartés ; `svg_blocks: false` le
  désactive.
- Le `HtmlRenderer` de `phil/ujo-bundle` décoré pour écrire les dessins de confiance.
- `PreviewController` et `PreviewRequest` : le point d'accès de l'aperçu derrière le jeton CSRF sans état
  `phil_svg_blocks`, sa route, et le conteneur arrêté quand la protection CSRF est désactivée.
- Le contrôleur Stimulus `preview`, chargé quand son élément apparaît, son chemin donné à AssetMapperBundle quand il est
  activé, avec ses modules purs testés sous Node.
- La passe en arrière-plan : `RenderDeferredMarkup`, qui ne porte que le sujet, son *handler*, `MarkupScheduler` et le
  port `MarkupDocuments` ; sans documents ou sans bus, le *handler* est retiré avant que la passe de compilation de
  `symfony/messenger` ne câble les *handlers*.
- Le service Mermaid dans `docker/mermaid` : sa revue de sécurité dans `doc/diagrams.md` ; un Dockerfile exécuté par un
  utilisateur non privilégié qui ne possède rien, sans scripts d'installation ; un serveur HTTP avec une limite de
  concurrence, une file bornée, des échéances qui ferment le navigateur, des limites sur le corps, le code et le SVG,
  un Mermaid strict dont les directives ne peuvent changer la sécurité, Chromium sans aucune issue ; et un fichier
  compose en lecture seule, sans capacités, sous le profil seccomp par défaut, avec des limites de mémoire, de
  processeur, de processus et de fichiers, sur un réseau sans sortie.
- Le `<style>` des diagrammes gardé par l'assainisseur SVG, ses règles réécrites par `phil/css-sanitizer`.
- Des tests unitaires, fonctionnels et Node.
- La documentation dans `doc/`, un fichier par sujet, indexé par le README ; `CONTRIBUTING.md`, `SECURITY.md` et
  `CODE_OF_CONDUCT.md`.
