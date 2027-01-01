<!-- phil-dev source-sha256=fce9bb9543e81d7de056a24e08a50734bcdf5d450c0aacb50f7f7ec16473bb8b -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/email-preview` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.1.7-alpha.

### Sécurité

- Exige `phil/email-templates-bundle` 0.5.0-alpha, sa dernière version de sécurité ; les versions antérieures ne sont
  plus acceptées.
- Un rapport ne nomme plus le destinataire du courriel. L'adresse d'un pixel de suivi, d'un lien absent de la partie en
  texte ou de `List-Unsubscribe` est citée sans sa requête, sans sa boîte aux lettres et sans les segments de son chemin
  qui ne se lisent pas comme des mots, et `[recipient]` remplace chaque valeur du destinataire dans ce que cite une
  règle, celles de l'application comprises. Un rapport gardé dans un journal contenait l'adresse de la personne, ou le
  lien qui la désabonne.

### Modifié

- `text-part` signale un lien dont l'adresse est relative, comme `/compte` : il ne mène nulle part depuis un courriel,
  et la partie en texte brut l'omettait sans un mot.

### Corrigé

- `tracking-pixel` trouve une valeur du destinataire dont certains caractères seulement sont encodés, comme
  `ana%2Bclub@a.test`.

## 0.1.6-alpha - 2026-12-29

### Modifié

- Les dépendances de développement demandent `egulias/email-validator` 4.0.7 : jusqu'à la version 4.0.5, vérifier un long
  nom de domaine Unicode pouvait prendre beaucoup de temps de processeur (GHSA-8fc8-4g95-gg3h).

### Sécurité

- Exige `phil/email-templates-bundle` 0.4.1-alpha, sa dernière version de sécurité ; les versions plus anciennes ne sont
  plus acceptées.

## 0.1.5-alpha - 2026-12-26

### Modifié

- Les dépendances de développement nomment `phil/bench`, qui exécute les bancs d'essai.

### Sécurité

- Exige `phil/email-templates-bundle` 0.4.0-alpha, sa dernière version de sécurité ; les versions antérieures ne sont
  plus acceptées.

## 0.1.4-alpha - 2026-12-22

### Sécurité

- Exige `phil/email-templates-bundle` 0.3.0-alpha, son dernier correctif de sécurité ; les versions antérieures ne sont
  plus acceptées.

## 0.1.3-alpha - 2026-12-16

### Sécurité

- Exige `symfony/mime` en 8.2.2 : les versions de sécurité de Symfony du 2026-12-16 corrigent les avis sur les versions
  antérieures, qui ne sont plus acceptées. Les avis corrigés : `symfony/mime` `CVE-2026-149604` (élevé),
  `CVE-2026-149605` (élevé), `CVE-2026-149606` (élevé), `CVE-2026-149607` et `CVE-2026-149608`.
- Exige `phil/email-templates-bundle` 0.2.3-alpha, sa dernière version de sécurité ; les versions antérieures ne sont
  plus acceptées.

## 0.1.2-alpha - 2026-12-08

### Sécurité

- Exige `phil/email-templates-bundle` 0.2.1-alpha, qui n'accepte plus les versions de `phil/markup` antérieures à son
  correctif de sécurité ; les versions antérieures ne sont plus acceptées.

## 0.1.1-alpha - 2026-12-01

### Modifié

- Exige `phil/email-templates-bundle` 0.2, la version mineure publiée le 2026-12-01, et aucune plus ancienne.

## 0.1.0-alpha - 2026-11-27

### Ajouté

- `EmailChecker`, qui vérifie un courriel sans l'envoyer selon ses règles, `DefaultRules::all()` par défaut, et ne
  garde aucun état entre deux courriels.
- `CheckedEmail`, un courriel tel que les règles le lisent, son HTML analysé une seule fois par `Dom\HTMLDocument` ; lu
  d'un `RenderedEmail` de phil/email-templates-bundle ou d'un `Symfony\Component\Mime\Email`, et refusé avec
  `EmailTooLarge` au-delà de 2 Mio de HTML.
- `Sending`, ce que le rendu ne dit pas : un envoi en masse, ses en-têtes, et les valeurs qui identifient le
  destinataire.
- L'interface `Rule`, pour ajouter ou remplacer une vérification.
- La règle `text-part` : une partie en texte brut qui donne chaque adresse `http:`, `https:` et `mailto:` du HTML.
- La règle `one-click-unsubscribe` : sur un envoi en masse, `List-Unsubscribe` avec une adresse `https:` et
  `List-Unsubscribe-Post: List-Unsubscribe=One-Click`, comme les décrit la RFC 8058.
- La règle `tracking-pixel` : aucune image distante d'un pixel ou moins, et aucune adresse d'image qui porte une valeur
  du destinataire.
- La règle `no-style-element` : aucun élément `<style>` qui reste une fois les styles mis en ligne.
- La règle `max-width` : aucun élément plus large que 600 pixels par défaut, par attribut ou par style.
- La règle `subject-length` : un avertissement au-delà de 50 caractères par défaut, comptés en graphèmes.
- `Report` et `Finding`, avec des erreurs et des avertissements, écrits en texte, en fragment HTML échappé et en JSON.
- `PreviewChecks` et `CheckedPreview` : chaque aperçu d'un gabarit, rendu par le `PreviewRenderer` de
  phil/email-templates-bundle avec ses données d'exemple, et son rapport.
- Un banc d'essai de la vérification d'une infolettre de quelque 300 Ko.
- La documentation dans `doc/`, un fichier par sujet, indexé par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
