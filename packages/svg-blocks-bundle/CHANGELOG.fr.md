<!-- phil-dev source-sha256=0ba30985142c6a4bfa0f95121b38dc2c5883c8d19645dfe16d9c2e75abef1fd2 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/svg-blocks-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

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
