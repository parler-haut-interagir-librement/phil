<!-- phil-dev source-sha256=744419110d26f547a00e9346aa87d5f097c7c7d4fd7a97fde453a68463fe9635 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/svg-blocks` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.1.5-alpha.

### Modifié

- Accepte `phil/ujo` 0.4, la version mineure qu'ouvre sa branche principale, ainsi que 0.3.
- Les dépendances de développement nomment `phil/bench`, qui exécute les bancs d'essai.

### Sécurité

- `Signer` fait le HMAC d'un dessin sur le type du bloc, sa source et le balisage, chacun précédé de sa longueur et non
  plus séparés par des octets NUL, et ses clés commencent par `v3.` : une source qui contenait un octet NUL permettait à
  la clé d'un dessin de valoir pour un balisage écrit par l'auteur du document, script compris, que les pages des
  lecteurs exécutaient ensuite. Un dessin conservé avec une clé `v2.` n'est pas digne de confiance : son bloc est
  affiché avec son rendu propre jusqu'à ce que le document soit enregistré ou dessiné de nouveau. Les
  [notes de mise à niveau](UPGRADE.fr.md) donnent les étapes.
- `BlockMarkup` ne dessine aucun bloc dont la source contient un caractère NUL : le bloc est listé dans `failures`, et
  `preview()` lève `RenderingFailed`.

## 0.1.4-alpha - 2026-12-22

### Modifié

- Exige `phil/svg-sanitizer` 0.2 et `phil/ujo` 0.3, les versions mineures publiées le 2026-12-18, et aucune plus
  ancienne.

## 0.1.3-alpha - 2026-12-16

### Modifié

- Exige `phil/ujo` 0.2, la version mineure publiée le 2026-12-15, et aucune plus ancienne.

### Sécurité

- Exige `phil/qr-code` 0.1.3-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus acceptées.

## 0.1.2-alpha - 2026-12-08

### Sécurité

- Exige `phil/qr-code` 0.1.2-alpha, qui vérifie les adresses d'un contenu courriel avec `phil/email-address` ; les
  versions antérieures ne sont plus acceptées.

## 0.1.1-alpha - 2026-12-01

### Sécurité

- Exige `phil/latex-mathml` 0.1.1-alpha, qui n'accepte plus les versions vulnérables de ses propres dépendances ; les
  versions antérieures ne sont plus acceptées.
- `Signer` fait le HMAC d'un dessin sous une clé que HKDF-SHA256 dérive du secret avec l'étiquette
  `Signer::KEY_USAGE` (`phil_svg_blocks.drawing_key`), et non plus sous le secret lui-même, et ses clés commencent par
  `v2.` : un condensé fait pour un autre usage du secret de l'application ne passe jamais pour la clé d'un dessin. Un
  dessin conservé avec une clé `v1.` n'est pas digne de confiance : son bloc est affiché avec son rendu propre jusqu'à
  ce que le document soit enregistré de nouveau ou dessiné de nouveau.

### Modifié

- Les prérequis de développement demandent la dernière mineure de chaque dépendance (`symfony/http-client-contracts`
  3.8).

## 0.1.0-alpha - 2026-11-13

### Ajouté

- `BlockMarkup` : les blocs `math`, `mermaid`, `chart` et `qrCode` d'un document UJO dessinés à son enregistrement,
  blocs imbriqués compris, chaque dessin gardé sous `rendered` avec sa clé ; les dessins à jour gardés, ceux périmés ou
  forgés retirés et redessinés, les types différés listés comme en attente, les échecs listés avec leur raison, les
  dessins bornés à 1 Mio ; `preview()` et `draws()`.
- `Rendered`, le résultat d'une passe.
- `Signer` : des clés HMAC-SHA256 versionnées du type, de la source et du balisage, un secret de 32 octets ou plus,
  vérifiées en temps constant ; `trusts()` est la fermeture de `HtmlRenderer::withStoredMarkup()`.
- `Source` : ce à partir de quoi chaque type est dessiné.
- `QrCodeRenderer`, `ChartRenderer` et `MathRenderer` par-dessus `phil/qr-code`, `phil/svg-chart` et
  `phil/latex-mathml`.
- Le port `MermaidService`, `HttpMermaidService` avec une échéance, sans redirection et avec une limite de taille, et
  `MermaidRenderer`, dont la réponse passe par `phil/svg-sanitizer` avec les éléments `<style>` gardés, chaque règle du
  thème de Mermaid placée sous la racine du diagramme, nommée d'après son contenu pour que deux diagrammes d'une même
  page ne partagent jamais une règle.
- `RenderingFailed` et `InvalidConfiguration`, sous l'interface `SvgBlocksException`.
- Des tests unitaires, un test d'intégration contre le service Mermaid à `PHIL_MERMAID_URL`, et un banc d'essai de la
  lecture.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README ; `CONTRIBUTING.md`, `SECURITY.md` et
  `CODE_OF_CONDUCT.md`.
