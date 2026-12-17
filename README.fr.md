<!-- phil-dev source-sha256=55809b5e1800406b9479f3d4fb37410adca6941c6d620688f3d188da8d35e1aa -->
# PHIL

**Parler Haut, Interagir Librement : des bibliothèques PHP et des bundles Symfony ouverts pour les sites qui publient,
font participer et protègent leurs visiteurs.**

PHIL est un ensemble de petits paquets `phil/*` qui font chacun une seule chose : une bibliothèque en PHP pur, le plus
souvent accompagnée d'un bundle Symfony qui la branche aux formulaires, à la validation, à Twig, à Doctrine et à la
configuration. Ils sont typés pour PHPStan à son niveau maximal et testés jusqu'à la mutation de chaque
ligne de leur domaine.

Ce dépôt est le **monodépôt** où tous les paquets sont développés, testés et documentés ensemble. Chaque paquet est
ensuite copié dans son propre dépôt, en **lecture seule**, d'où Composer l'installe par Packagist.

## Principes

Douze principes valent pour chaque paquet ; le [guide de contribution](CONTRIBUTING.fr.md#principes) traduit chacun en
règles que suit un changement.

1. **Sûr par défaut.** Les réglages prudents sont ceux qu'on obtient sans rien faire, et toute entrée est hostile tant
   qu'elle n'a pas été vérifiée.
2. **Ouvert, en entier.** Chaque paquet est sous MIT, développé à découvert, sans accord de contributeur à signer.
3. **Natif à Symfony.** Si vous connaissez Symfony, vous savez où regarder : Composer, une recette Flex, un bundle
   standard, vos fichiers de configuration habituels.
4. **Bilingue, toutes les langues.** Documenté en anglais et en français, tenus ensemble ; bâti pour toutes les
   langues, pas seulement les nôtres.
5. **La vie privée dès la conception.** Pensé pour la Loi 25 et le RGPD : rien ne part chez un tiers sans que le site
   le décide.
6. **Rapide, mesuré, sûr en mode worker.** La vitesse est mesurée par des bancs sur les chemins chauds, pas supposée,
   et chaque paquet est sûr dans un worker qui dure.
7. **Accessible d'office.** Le HTML sémantique d'abord, utilisable au clavier et au lecteur d'écran, et jamais une
   information portée par la seule couleur.
8. **Un vrai besoin.** Un paquet existe parce qu'un vrai site en a besoin ; une idée sans usager reste en incubation.
9. **Peu à configurer.** Il marche sans configuration ; les options n'existent que pour de vrais choix.
10. **Utile seul, meilleur ensemble.** Chaque paquet sert seul ; ensemble, ils partagent noms, configuration et points
    d'extension.
11. **Prévisible et extensible.** Des points d'extension documentés laissent les add-ons se brancher sans correctif, et
    rien n'arrive par magie cachée.
12. **Une qualité prouvée.** PHPStan au maximum, chaque mutant tué, chaque requis à sa dernière mineure publiée, le PHP
    et le Symfony suivants testés dès leur première version candidate.

## Paquets

### Énumérations

| Paquet | Description |
|---|---|
| [`phil/enums`](https://github.com/parler-haut-interagir-librement/enums) | Des traits et des attributs qui rendent les enums PHP plus faciles à énumérer, à comparer, à décrire et à regrouper en ensembles. |
| [`phil/enums-bundle`](https://github.com/parler-haut-interagir-librement/enums-bundle) | Vos enums PHP dans les formulaires, les traductions, Twig, la validation, Doctrine et les contrats d'API de Symfony. |

### Architecture

| Paquet | Description |
|---|---|
| [`phil/resource`](https://github.com/parler-haut-interagir-librement/resource) | Désignez n'importe quel enregistrement de votre application par son genre et son identifiant, comme `page:42`. |
| [`phil/ddd`](https://github.com/parler-haut-interagir-librement/ddd) | Les quelques types que partagent tous les contextes délimités, sans cadre d'application : identifiants, événements du domaine, erreurs, contrats des bus de commandes et de requêtes. |
| [`phil/ddd-bundle`](https://github.com/parler-haut-interagir-librement/ddd-bundle) | phil/ddd dans Symfony : bus de commandes et de requêtes sur Messenger, attributs de *handlers*, types Doctrine des identifiants et commandes `make:ddd:*`. |
| [`phil/references-bundle`](https://github.com/parler-haut-interagir-librement/references-bundle) | Sachez où chaque ressource est utilisée, et refusez d'en supprimer une dont quelque chose a encore besoin. |
| [`phil/trash-bundle`](https://github.com/parler-haut-interagir-librement/trash-bundle) | Une corbeille pour les pages et les autres ressources supprimées : restaurez-les, ou purgez-les après un délai fixé. |
| [`phil/tenancy-bundle`](https://github.com/parler-haut-interagir-librement/tenancy-bundle) | Le locataire actif d'une application multilocataire : résolu par le compte ou l'hôte, gardé par un filtre Doctrine fermé par défaut, porté par Messenger, les sessions, le courriel et les caches. |
| [`phil/tenancy-database-bundle`](https://github.com/parler-haut-interagir-librement/tenancy-database-bundle) | Une base par locataire, ou la base commune : la connexion suit le locataire, les migrations passent base par base, et un locataire change de base, vérifié et réversible. |
| [`phil/settings-bundle`](https://github.com/parler-haut-interagir-librement/settings-bundle) | Des réglages que chacun change lui-même : déclarés par les paquets, lus typés avec leur défaut, un centre de préférences, des réglages du site et des préférences d'affichage appliquées à la page. |
| [`phil/outbox`](https://github.com/parler-haut-interagir-librement/outbox) | Une boîte d'envoi transactionnelle : des événements enregistrés avec l'écriture qu'ils décrivent, relayés au moins une fois, dans l'ordre de leur clé, avec nouveaux essais et enregistrements morts. |
| [`phil/outbox-bundle`](https://github.com/parler-haut-interagir-librement/outbox-bundle) | La boîte d'envoi dans Symfony : une table de la connexion Doctrine DBAL, une commande de relais sûre en mode worker, un déclencheur planifié et un pont facultatif vers Messenger. |
| [`phil/rules`](https://github.com/parler-haut-interagir-librement/rules) | Décidez des prix, des promotions, des accès ou des publics par des règles enregistrées : conditions all/any/not typées, coût borné, trace du pourquoi, JSON versionné, aucun eval. |
| [`phil/rules-bundle`](https://github.com/parler-haut-interagir-librement/rules-bundle) | Conservez des règles d'affaires nommées et vérifiez-les partout dans Symfony : des conditions en services étiquetés, évaluées avec les faits de la requête ou de l'utilisateur. |
| [`phil/bulk-actions`](https://github.com/parler-haut-interagir-librement/bulk-actions) | Modifiez des milliers d'enregistrements sans risque depuis une liste d'administration : sélection côté serveur, changements par champ, aperçu, voters et versions par élément, passes par lots, nouvelles tentatives. |

### Texte et documents

| Paquet | Description |
|---|---|
| [`phil/slug`](https://github.com/parler-haut-interagir-librement/slug) | Des slugs d'URL faits à partir de titres et de noms, sous forme d'un type qui n'accepte rien d'autre. |
| [`phil/slug-bundle`](https://github.com/parler-haut-interagir-librement/slug-bundle) | Des générateurs de slugs nommés, déclarés dans la configuration, autoconnectés par leur nom et utilisables dans Twig. |
| [`phil/ujo`](https://github.com/parler-haut-interagir-librement/ujo) | Des documents UJO (Universal JSON Output) comme des valeurs fiables : lus strictement, vérifiés bloc par bloc, rendus en HTML sûr. |
| [`phil/ujo-bundle`](https://github.com/parler-haut-interagir-librement/ujo-bundle) | Des documents UJO (Universal JSON Output) dans une application Symfony : un champ qui les vérifie, une contrainte, et du HTML sûr dans Twig. |
| [`phil/typography`](https://github.com/parler-haut-interagir-librement/typography) | De vrais guillemets, des tirets, les espaces du français et des traits d'union conditionnels dans votre HTML, dans toutes les langues, sans toucher au balisage. |
| [`phil/typography-bundle`](https://github.com/parler-haut-interagir-librement/typography-bundle) | Des guillemets typographiques, des tirets, des espaces françaises et des césures conditionnelles partout où une application Symfony affiche du texte. |
| [`phil/text-diff`](https://github.com/parler-haut-interagir-librement/text-diff) | Ce qui a changé entre deux textes, mot par mot, paragraphe par paragraphe ou bloc par bloc — affiché en HTML ou énuméré. |
| [`phil/highlight`](https://github.com/parler-haut-interagir-librement/highlight) | Du code en 24 langages coloré sur le serveur, en simples balises span HTML que n'importe quelle feuille de style peut habiller. |
| [`phil/highlight-bundle`](https://github.com/parler-haut-interagir-librement/highlight-bundle) | Du code coloré sur le serveur dans une application Symfony : dans les documents UJO, dans les gabarits, avec un thème prêt à lier. |
| [`phil/css-sanitizer`](https://github.com/parler-haut-interagir-librement/css-sanitizer) | Laissez les gens styliser leurs pages sans que leur CSS exécute du code, charge ce qu'il ne doit pas ou sorte de son cadre. |
| [`phil/qr-code`](https://github.com/parler-haut-interagir-librement/qr-code) | Des codes QR dessinés en SVG ou en PNG par PHP seul, sans service et sans bibliothèque d'images. |
| [`phil/markup`](https://github.com/parler-haut-interagir-librement/markup) | Du Markdown, du BBCode, du MediaWiki, du DokuWiki, du Creole, de l'UJO, du HTML ou du texte brut, changés en HTML qu'on peut afficher sans risque. |
| [`phil/markup-bundle`](https://github.com/parler-haut-interagir-librement/markup-bundle) | Le Markdown, le BBCode, les wikis, UJO et le HTML des utilisateurs rendus de façon sûre dans Twig, convertis en UJO, avec phil/markup sous forme de services Symfony. |
| [`phil/timed-text`](https://github.com/parler-haut-interagir-librement/timed-text) | Sous-titres, chapitres et transcriptions lus et écrits en WebVTT, en SRT et en Podcasting 2.0, en millisecondes entières, décalés, fusionnés et coupés. |
| [`phil/svg-sanitizer`](https://github.com/parler-haut-interagir-librement/svg-sanitizer) | Laissez les gens téléverser et coller des images SVG sans leur permettre d'exécuter du code, de charger ce qu'ils ne devraient pas ou d'intégrer un autre document. |
| [`phil/qr-code-bundle`](https://github.com/parler-haut-interagir-librement/qr-code-bundle) | Des codes QR dans une application Symfony : dans Twig, dans un composant accessible, à une adresse mise en cache, dans les documents UJO et dans les documents PDF. |
| [`phil/barcode`](https://github.com/parler-haut-interagir-librement/barcode) | Imprimez et lisez les codes-barres EAN, UPC, ISBN, Code 128 et GS1, y compris les étiquettes de rabais lues par un lecteur ; les codes QR ont leur propre paquet. |
| [`phil/barcode-bundle`](https://github.com/parler-haut-interagir-librement/barcode-bundle) | Des codes-barres dans Symfony : rendu dans Twig, contraintes de validation et saisie d'un lecteur, par-dessus phil/barcode. |
| [`phil/block-editor-bundle`](https://github.com/parler-haut-interagir-librement/block-editor-bundle) | Un éditeur par blocs pour les formulaires Symfony, en contrôleurs Stimulus, qui écrit des documents UJO (Universal JSON Output) vérifiés sur le serveur. |
| [`phil/edit-lock-bundle`](https://github.com/parler-haut-interagir-librement/edit-lock-bundle) | Un rédacteur par bloc : des baux d'édition, la présence et les enregistrements de blocs poussés par Mercure, pour les applications Symfony. |
| [`phil/footnotes-sidenotes`](https://github.com/parler-haut-interagir-librement/footnotes-sidenotes) | Des notes de bas de page et des notes en marge pour les documents UJO (Universal JSON Output), à l'écran et à l'impression. |
| [`phil/text-diff-bundle`](https://github.com/parler-haut-interagir-librement/text-diff-bundle) | Ce qui a changé entre deux versions, affiché dans un gabarit et parcouru changement par changement. |
| [`phil/svg-chart`](https://github.com/parler-haut-interagir-librement/svg-chart) | Des graphiques dessinés en SVG sur le serveur, à partir de la configuration qu'écrit déjà un éditeur de graphiques. |
| [`phil/content-warnings`](https://github.com/parler-haut-interagir-librement/content-warnings) | Des avertissements de contenu pour les jeux, les livres, les articles et les événements, et les thèmes que chaque lecteur replie ou masque. |
| [`phil/content-warnings-bundle`](https://github.com/parler-haut-interagir-librement/content-warnings-bundle) | Des avertissements de contenu dans les applications Symfony : un catalogue tiré de la configuration, des avertissements sur n'importe quelle entité, et du contenu replié ou masqué selon le choix de chaque lecteur. |
| [`phil/taxonomy-bundle`](https://github.com/parler-haut-interagir-librement/taxonomy-bundle) | Des étiquettes et un arbre de catégories traduit pour toute sorte de ressource, avec des types de formulaire pour les modifier. |
| [`phil/epub`](https://github.com/parler-haut-interagir-librement/epub) | Des livres EPUB 3 à partir de HTML purifié ou de documents UJO : navigation, métadonnées d'accessibilité, polices, superpositions média et mise en page fixe. |
| [`phil/document-import`](https://github.com/parler-haut-interagir-librement/document-import) | DOCX, ODT, RTF, texte de PDF, Markdown et HTML changés en documents UJO (Universal JSON Output), avec un rapport de ce qui a été laissé de côté ; UJO exporté en DOCX et en ODT. |
| [`phil/document-import-bundle`](https://github.com/parler-haut-interagir-librement/document-import-bundle) | Des fichiers Word, OpenDocument, RTF et PDF importés en documents UJO dans Symfony : analysés d'abord, limites et correspondance des styles configurées, images gardées dans la médiathèque. |
| [`phil/braille-export`](https://github.com/parler-haut-interagir-librement/braille-export) | Des documents exportés en braille : braille intégral français et anglais en PHP, braille abrégé par un traducteur, mise en page braille, et BRF, PEF et Unicode. |
| [`phil/braille-export-liblouis`](https://github.com/parler-haut-interagir-librement/braille-export-liblouis) | Le braille abrégé et intégral dans toutes les langues dont liblouis a les tables, par son programme lou_translate, comme traducteur de phil/braille-export. |
| [`phil/epub-bundle`](https://github.com/parler-haut-interagir-librement/epub-bundle) | Des livres bâtis par des sources déclarées par attribut, écrits tout de suite ou par un message Messenger, avec leurs polices et leurs images. |
| [`phil/latex-mathml`](https://github.com/parler-haut-interagir-librement/latex-mathml) | Des formules LaTeX converties en MathML Core, toute autre commande refusée avec sa position, longueur, profondeur et expansion bornées. |
| [`phil/svg-blocks`](https://github.com/parler-haut-interagir-librement/svg-blocks) | Les blocs math, mermaid, chart et code QR des documents UJO dessinés une fois à l'enregistrement, en SVG ou MathML signés. |
| [`phil/number-words`](https://github.com/parler-haut-interagir-librement/number-words) | Nombres en toutes lettres sur ICU : cardinaux, ordinaux, genre et montants d'argent, corrigés pour six langues. |
| [`phil/citations`](https://github.com/parler-haut-interagir-librement/citations) | Références gardées en CSL-JSON, import BibTeX et RIS, et styles auteur-date, notes et numérique en anglais et en français. |
| [`phil/slides-bundle`](https://github.com/parler-haut-interagir-librement/slides-bundle) | Des diapositives dans Symfony à partir d'un document UJO ou de Markdown : notes de l'orateur cachées au public, fragments, vue du présentateur derrière une route protégée facultative, et export PDF. |
| [`phil/profile-editorial`](https://github.com/parler-haut-interagir-librement/profile-editorial) | Un seul require pour les paquets qui publient du contenu éditorial : balisage sûr, citations, notes de bas de page et notes en marge, avertissements de contenu et données schema.org. |
| [`phil/spreadsheet`](https://github.com/parler-haut-interagir-librement/spreadsheet) | Lisez et écrivez du CSV, du XLSX et de l'ODS en mémoire constante, avec des types de cellules explicites, une garde contre l'injection de formules et des fichiers non fiables lus dans des limites. |
| [`phil/email-templates-bundle`](https://github.com/parler-haut-interagir-librement/email-templates-bundle) | Laissez les sites modifier leurs courriels sans risque : gabarits par site et par locale, avec versions, Twig en bac à sable, composants adaptés au courriel et aperçu. |
| [`phil/email-preview`](https://github.com/parler-haut-interagir-librement/email-preview) | Repérez ce qui brise un courriel avant son envoi : partie texte absente, aucun désabonnement en un clic, pixels de suivi, styles oubliés, trop large ou trop long. |
| [`phil/svg-blocks-bundle`](https://github.com/parler-haut-interagir-librement/svg-blocks-bundle) | Des blocs de mathématiques, Mermaid, graphiques et codes QR dans Symfony : dessinés une fois et signés, rendus dans les documents, avec un aperçu en direct et des diagrammes dessinés en arrière-plan. |
| [`phil/glossary-bundle`](https://github.com/parler-haut-interagir-librement/glossary-bundle) | Expliquez votre jargon là où vos lecteurs le croisent : un glossaire par langue dont les termes mènent à leur définition dans vos textes Symfony, et des graphies à corriger. |
| [`phil/easy-read`](https://github.com/parler-haut-interagir-librement/easy-read) | Des versions en langage clair et en facile à lire d'un contenu, écrites pour un public nommé, vérifiées par des règles mesurables, et validées par un réviseur et par leurs lecteurs. |
| [`phil/easy-read-bundle`](https://github.com/parler-haut-interagir-librement/easy-read-bundle) | phil/easy-read dans Symfony : des versions gardées dans Doctrine, des formulaires pour les écrire et les relire, et la version validée affichée à côté de sa source dans Twig. |
| [`phil/json-canvas`](https://github.com/parler-haut-interagir-librement/json-canvas) | Lisez et écrivez des fichiers JSON Canvas 1.0 comme Obsidian les écrit : champs inconnus gardés, identifiants et arêtes vérifiés. |
| [`phil/document-preview`](https://github.com/parler-haut-interagir-librement/document-preview) | Prévisualisez un PDF, un DOCX ou un ODT dans la page sans le télécharger : converti par Gotenberg, premières pages en images, PDF.js à la demande. |
| [`phil/mind-map`](https://github.com/parler-haut-interagir-librement/mind-map) | Des cartes mentales en arbres de sujets à réserver : plans OPML, Markdown, Freeplane et UJO, et JSON Canvas. |
| [`phil/collab-whiteboard`](https://github.com/parler-haut-interagir-librement/collab-whiteboard) | Dessiner, écrire et relier des cartes sur un tableau partagé en temps réel : fichiers JSON Canvas, rôles, mises à jour par Mercure, pointeur laser, vue de présentation, exports SVG et PNG. |

### Formulaires et protection

| Paquet | Description |
|---|---|
| [`phil/spam-protection`](https://github.com/parler-haut-interagir-librement/spam-protection) | Repérez le pourriel dans l'envoi d'un formulaire sans captcha, en PHP simple. |
| [`phil/spam-protection-bundle`](https://github.com/parler-haut-interagir-librement/spam-protection-bundle) | Tenez le pourriel hors de vos formulaires Symfony sans captcha, sans tiers et sans identifiant. |
| [`phil/bot-detection-bundle`](https://github.com/parler-haut-interagir-librement/bot-detection-bundle) | Distinguez un robot d'un humain dans le navigateur, et ne laissez sortir que ce seul mot. |
| [`phil/contact-form-bundle`](https://github.com/parler-haut-interagir-librement/contact-form-bundle) | Une page « écrivez-nous » pour Symfony, protégée du pourriel sans captcha. |
| [`phil/passwords`](https://github.com/parler-haut-interagir-librement/passwords) | Dites aux gens à quel point leur mot de passe se devine, refusez ceux qui ont déjà fui et donnez-leur-en de bons. |
| [`phil/upload-scan`](https://github.com/parler-haut-interagir-librement/upload-scan) | Chaque fichier téléversé passe par un antivirus avant que quiconque puisse l'ouvrir. |
| [`phil/forms-autosave-bundle`](https://github.com/parler-haut-interagir-librement/forms-autosave-bundle) | La saisie d'un formulaire gardée pendant qu'on le remplit, rendue après un rechargement, oubliée une fois envoyée. |
| [`phil/form-logic`](https://github.com/parler-haut-interagir-librement/form-logic) | Une logique conditionnelle typée pour les formulaires, évaluée pareil en PHP et dans un contrôleur Stimulus, le serveur ayant le dernier mot, en sous-ensemble strict de JsonLogic. |
| [`phil/field-layout`](https://github.com/parler-haut-interagir-librement/field-layout) | Disposez les formulaires d'édition en onglets et en rangées de quarts de largeur, avec des textes par emplacement et des conditions d'affichage ou de verrouillage que le serveur impose à chaque soumission. |
| [`phil/field-layout-bundle`](https://github.com/parler-haut-interagir-librement/field-layout-bundle) | Disposez les formulaires d'édition Symfony en onglets et en rangées depuis YAML, JSON ou des attributs, leurs champs montrés, verrouillés et jugés sur le serveur par les mêmes conditions. |
| [`phil/forms-bundle`](https://github.com/parler-haut-interagir-librement/forms-bundle) | Des formulaires définis en base : une page pour chacun, protégée du pourriel, des questions posées sous condition, des réponses gardées le temps nécessaire, envoyées par courriel ou à un webhook signé. |
| [`phil/custom-fields`](https://github.com/parler-haut-interagir-librement/custom-fields) | Laissez les administrateurs ajouter des champs aux enregistrements sans code : valeurs typées, trousses par catégorie, champs internes, protégés par permission ou secrets, et formules sûres. |
| [`phil/custom-fields-bundle`](https://github.com/parler-haut-interagir-librement/custom-fields-bundle) | Donnez aux champs personnalisés un formulaire d'édition Symfony et un affichage Twig qui montrent chaque valeur seulement aux personnes autorisées à la voir, avec des schémas tirés de fichiers JSON ou de votre stockage. |
| [`phil/upload-scan-bundle`](https://github.com/parler-haut-interagir-librement/upload-scan-bundle) | Les téléversements passés à l'antivirus dans Symfony : une contrainte, une quarantaine hors de la racine web, une page d'administration, des analyses sur un worker et un contrôle de santé. |
| [`phil/profile-secure-input`](https://github.com/parler-haut-interagir-librement/profile-secure-input) | Un seul require pour les paquets qui gardent ce que les usagers envoient : adresses, requêtes sortantes, débit des requêtes, pourriel des formulaires et fichiers téléversés. |

### Argent, téléphones et dates

| Paquet | Description |
|---|---|
| [`phil/money`](https://github.com/parler-haut-interagir-librement/money) | Des montants d'argent sous forme d'entiers exacts dans une devise connue, sans aucun nombre à virgule flottante. |
| [`phil/money-bundle`](https://github.com/parler-haut-interagir-librement/money-bundle) | Des montants d'argent dans les formulaires, la validation, les gabarits Twig et les entités Doctrine de Symfony, sans nombres à virgule flottante. |
| [`phil/pricing`](https://github.com/parler-haut-interagir-librement/pricing) | Fixez les prix à partir du coût sans erreurs de virgule flottante : marge et majoration, prix tirés d'une marge visée, remises en cascade, marge combinée et prix terminés en ,99. |
| [`phil/phone`](https://github.com/parler-haut-interagir-librement/phone) | Des numéros de téléphone lus comme les gens les saisissent, vérifiés selon le plan de leur pays, puis formatés. |
| [`phil/phone-bundle`](https://github.com/parler-haut-interagir-librement/phone-bundle) | Un champ de numéro de téléphone, une contrainte de validation, un type de colonne et des filtres Twig pour Symfony. |
| [`phil/recurrence`](https://github.com/parler-haut-interagir-librement/recurrence) | Des dates qui se répètent selon une règle RFC 5545 : lisez-la, vérifiez-la, écrivez-la, listez ses occurrences. |
| [`phil/recurrence-bundle`](https://github.com/parler-haut-interagir-librement/recurrence-bundle) | Un formulaire pour les événements qui se répètent, une colonne pour enregistrer la règle, et la règle en mots. |
| [`phil/tax`](https://github.com/parler-haut-interagir-librement/tax) | Plusieurs taxes sur une même vente, chacune calculée sur la même base et détaillée au cent près. |
| [`phil/opening-hours`](https://github.com/parler-haut-interagir-librement/opening-hours) | Les heures d'ouverture d'un lieu, et s'il est ouvert en ce moment. |
| [`phil/opening-hours-bundle`](https://github.com/parler-haut-interagir-librement/opening-hours-bundle) | Un formulaire d'heures d'ouverture, une colonne JSON et des heures localisées dans Twig, pour Symfony. |
| [`phil/almanac`](https://github.com/parler-haut-interagir-librement/almanac) | Les dates qui se calculent : Pâques, équinoxes, phases de la Lune, éclipses, lever et coucher du soleil, et les règles des fêtes. |
| [`phil/almanac-bundle`](https://github.com/parler-haut-interagir-librement/almanac-bundle) | Les dates calculées dans Doctrine, les formulaires et Twig, avec les lieux dont elles suivent le soleil et le ciel. |
| [`phil/calendar-sync`](https://github.com/parler-haut-interagir-librement/calendar-sync) | Les plages occupées lues dans les flux iCalendar, CalDAV, Google Agenda et Microsoft Graph, et les événements d'un site écrits chez eux. |
| [`phil/measurement`](https://github.com/parler-haut-interagir-librement/measurement) | Enregistrez, convertissez et affichez les unités de mesure exactement, températures comprises, avec les formats CLDR et les unités qu'emploie chaque canal de vente. |
| [`phil/measurement-bundle`](https://github.com/parler-haut-interagir-librement/measurement-bundle) | Les unités de mesure dans Symfony : types de formulaire, contraintes de validation, une colonne Doctrine et un formatage Twig, par-dessus phil/measurement. |
| [`phil/currency-display`](https://github.com/parler-haut-interagir-librement/currency-display) | Montrez un prix dans la devise du visiteur, à titre indicatif : taux exacts de la Banque du Canada ou de la BCE, gardés en cache pour la journée, la devise de la boutique toujours facturée. |
| [`phil/natural-dates`](https://github.com/parler-haut-interagir-librement/natural-dates) | Lire des dates tapées en mots, en français et en anglais, comme « jeudi prochain 19 h » : référence et fuseau explicites, dates vagues gardées en périodes, confirmées d'abord. |
| [`phil/timezone-display`](https://github.com/parler-haut-interagir-librement/timezone-display) | Montrer à chaque visiteur une heure dans son propre fuseau : l'heure du lieu à côté de la sienne pour un événement en personne, le fuseau du navigateur proposé et gardé seulement s'il est accepté. |
| [`phil/timezone-display-bundle`](https://github.com/parler-haut-interagir-librement/timezone-display-bundle) | Montrer à chaque visiteur une heure dans son propre fuseau dans Symfony : des fonctions Twig pour <time>, le fuseau du navigateur proposé par un formulaire, le fuseau du compte gardé dans Doctrine. |

### Liens, adresses et lieux

| Paquet | Description |
|---|---|
| [`phil/url`](https://github.com/parler-haut-interagir-librement/url) | Des adresses Web comme des valeurs normalisées, avec leur genre détecté : Facebook, YouTube, Mastodon, un site Web. |
| [`phil/url-bundle`](https://github.com/parler-haut-interagir-librement/url-bundle) | Des champs de lien qui détectent leur genre, une contrainte de validation, un type de colonne et des filtres Twig. |
| [`phil/instant-messenger`](https://github.com/parler-haut-interagir-librement/instant-messenger) | Des identifiants de messagerie lus, affichés et liés selon chaque service : WhatsApp, Telegram, Signal, Matrix et d'autres. |
| [`phil/instant-messenger-bundle`](https://github.com/parler-haut-interagir-librement/instant-messenger-bundle) | Un champ d'identifiant de messagerie avec son service, une contrainte de validation et des filtres Twig pour Symfony. |
| [`phil/address`](https://github.com/parler-haut-interagir-librement/address) | Des adresses postales vérifiées et écrites comme chaque pays les écrit. |
| [`phil/address-bundle`](https://github.com/parler-haut-interagir-librement/address-bundle) | Un formulaire d'adresse pour Symfony dont les champs suivent le pays choisi. |
| [`phil/geo`](https://github.com/parler-haut-interagir-librement/geo) | Des coordonnées, des distances et des zones englobantes sous forme de valeurs PHP, et le géocodage par le fournisseur de votre choix. |
| [`phil/map-bundle`](https://github.com/parler-haut-interagir-librement/map-bundle) | Des cartes sur Symfony UX Map et Leaflet qu'aucun serveur de tuiles ne piste : tuiles PMTiles relayées ou hébergées chez vous, lieux en marqueurs, zones en grille de vie privée, plans de salle des kiosques. |
| [`phil/geo-bundle`](https://github.com/parler-haut-interagir-librement/geo-bundle) | Des coordonnées stockées, des distances dans Twig, des géocodeurs configurés et des listes triées du plus proche au plus loin pour les applications Symfony. |
| [`phil/contact`](https://github.com/parler-haut-interagir-librement/contact) | Des fiches de contact : noms ordonnés selon leur culture, courriels, lignes téléphoniques et identifiants, écrits en vCard, JSContact et JSON-LD. |
| [`phil/contact-bundle`](https://github.com/parler-haut-interagir-librement/contact-bundle) | Un formulaire de fiche de contact, une colonne JSON, des téléchargements vCard et JSContact, et les noms de personnes dans Twig, pour Symfony. |
| [`phil/contact-sync`](https://github.com/parler-haut-interagir-librement/contact-sync) | Tenir les fiches de contact au diapason d'un carnet d'adresses CardDAV (Nextcloud, iCloud, Fastmail) : seul ce qui a changé est lu ; une fiche changée des deux côtés est gardée en double. |
| [`phil/short-link-bundle`](https://github.com/parler-haut-interagir-librement/short-link-bundle) | Des liens courts sur vos propres domaines, avec codes QR, dates et plafond de visites, et des visites comptées sans aucune donnée du visiteur. |

### Site et navigation

| Paquet | Description |
|---|---|
| [`phil/menu-bundle`](https://github.com/parler-haut-interagir-librement/menu-bundle) | Des menus de navigation et des fils d'Ariane pour Symfony, avec la page courante du visiteur marquée. |
| [`phil/redirects-bundle`](https://github.com/parler-haut-interagir-librement/redirects-bundle) | Des redirections pour Symfony, gérées depuis une administration et résolues seulement quand rien d'autre n'a répondu. |
| [`phil/sitemap`](https://github.com/parler-haut-interagir-librement/sitemap) | Le plan de site XML des moteurs de recherche, construit à partir de pages vérifiées et coupé aux limites du protocole. |
| [`phil/sitemap-bundle`](https://github.com/parler-haut-interagir-librement/sitemap-bundle) | `/sitemap.xml` pour un site Symfony, à partir d'options de route, de fournisseurs d'URL et d'un événement. |
| [`phil/feed-bundle`](https://github.com/parler-haut-interagir-librement/feed-bundle) | Servez des flux Atom, RSS et JSON Feed pour les nouvelles, les contenus ou les événements à partir d'une seule liste, liés depuis les pages, mis en cache par HTTP et annoncés aux hubs WebSub. |
| [`phil/link-checker`](https://github.com/parler-haut-interagir-librement/link-checker) | Trouvez les liens morts du contenu d'un site avant les lecteurs : chaque adresse vérifiée une fois, à un rythme mesuré par hôte, ancres vérifiées, réseaux privés refusés. |
| [`phil/seo-check`](https://github.com/parler-haut-interagir-librement/seo-check) | Trouvez ce qui tient une page hors des résultats de recherche quand elle est publiée : titre, description, langue, URL canonique, indexation, hreflang, liens et images. |
| [`phil/structured-data`](https://github.com/parler-haut-interagir-librement/structured-data) | Le graphe schema.org d'une page sous forme de valeurs : des nœuds venus de toutes les parties d'un site, fusionnés par `@id`, vérifiés, puis imprimés dans un seul élément de script JSON-LD. |
| [`phil/well-known-bundle`](https://github.com/parler-haut-interagir-librement/well-known-bundle) | Les adresses `/.well-known/` d'un site Symfony, chacune activée dans sa configuration. |
| [`phil/http-cache-tags-bundle`](https://github.com/parler-haut-interagir-librement/http-cache-tags-bundle) | Mettez des pages entières en cache dans Varnish ou un CDN, et purgez exactement celles qu'une modification change. |
| [`phil/structured-data-bundle`](https://github.com/parler-haut-interagir-librement/structured-data-bundle) | Le graphe schema.org de chaque page dans Symfony, écrit dans un seul élément script JSON-LD, jamais pour une page tenue à l'écart des moteurs de recherche. |
| [`phil/social-cards`](https://github.com/parler-haut-interagir-librement/social-cards) | Les balises Open Graph, X et du fédivers, des cartes de partage dessinées d'après un gabarit, et les balises des pages liées lues et vérifiées. |
| [`phil/social-cards-bundle`](https://github.com/parler-haut-interagir-librement/social-cards-bundle) | Les balises de partage de chaque page, des cartes de partage dessinées par un worker, et des aperçus sûrs des liens que collent les membres. |
| [`phil/embed-bundle`](https://github.com/parler-haut-interagir-librement/embed-bundle) | Des fonctions que d'autres sites intègrent : un jeton signé pour une origine, frame-ancestors pour elle seule, et un lien simple sans JavaScript. |
| [`phil/pwa-bundle`](https://github.com/parler-haut-interagir-librement/pwa-bundle) | Un site installable qui se lit hors ligne, sans Workbox : manifeste, service worker, page hors ligne et second écran. |
| [`phil/announcement-bar`](https://github.com/parler-haut-interagir-librement/announcement-bar) | Montrez aux visiteurs une annonce du site à la fois, datée et ciblée, fermée jusqu'à ce qu'elle change : niveaux, chemins, rôles, langues et expiration du cache. |
| [`phil/webmention-bundle`](https://github.com/parler-haut-interagir-librement/webmention-bundle) | Envoyez et recevez des Webmentions avec Symfony, à côté d'ActivityPub : sources vérifiées par phil/safe-http, réponses et mentions j'aime lues dans les microformats2, et modération. |
| [`phil/search-console`](https://github.com/parler-haut-interagir-librement/search-console) | Lisez Google Search Console pour tout site : clics et positions par requête, page, pays ou jour, jours provisoires marqués, plans de site et état d'indexation d'une adresse. |
| [`phil/search-console-bundle`](https://github.com/parler-haut-interagir-librement/search-console-bundle) | Copiez chaque jour les chiffres de Google Search Console dans votre base avec Symfony : identifiants par propriété, copies par Scheduler, jours provisoires remplacés, widgets de tableau de bord. |
| [`phil/landing-pages`](https://github.com/parler-haut-interagir-librement/landing-pages) | Des pages d'atterrissage pour une campagne ou un lancement, composées de sections prêtes dans le thème du site : calendrier et expiration, noindex, formulaires, aucun JavaScript ajouté. |

### Communauté et événements

| Paquet | Description |
|---|---|
| [`phil/poll`](https://github.com/parler-haut-interagir-librement/poll) | Un moteur de vote : des bulletins vérifiés selon les règles de leur scrutin, puis dépouillés en classement. |
| [`phil/reservation`](https://github.com/parler-haut-interagir-librement/reservation) | Le cœur des réservations : une ressource, ses créneaux, ses règles, ses conflits et ses rappels. |
| [`phil/calendar-bundle`](https://github.com/parler-haut-interagir-librement/calendar-bundle) | Des événements avec récurrence, lieux et hôtes dans Symfony : occurrences développées dans un budget, vues du mois à l'affiche dans un composant Live, iCalendar, flux privés. |
| [`phil/reservation-bundle`](https://github.com/parler-haut-interagir-librement/reservation-bundle) | Des ressources réservables dans Symfony : réservations retenues, confirmées, déplacées et annulées sans double réservation, plages libres, retenues qui expirent et rappels par Messenger. |
| [`phil/lodging-bundle`](https://github.com/parler-haut-interagir-librement/lodging-bundle) | L'hébergement d'un événement dans Symfony : chambres et lits comme ressources de réservation, colocataires mutuels, blocs de chambres libérés à leur date, une liste d'hébergement réduite, séjours purgés après. |
| [`phil/checkin`](https://github.com/parler-haut-interagir-librement/checkin) | L'enregistrement à l'entrée d'un événement ou d'un lieu : un code lu à une porte, décidé aussitôt, enregistré une fois, en ligne ou hors ligne. |
| [`phil/listings`](https://github.com/parler-haut-interagir-librement/listings) | Le noyau des annonces : une petite annonce, une offre d'emploi, une recherche de partenaires, rédigées, modérées, reçoivent des réponses et expirent selon les mêmes règles. |
| [`phil/open-badges`](https://github.com/parler-haut-interagir-librement/open-badges) | Des Open Badges 3.0 que tout le monde peut vérifier : émis, signés, intégrés à l'image, révoqués, appuyés et réunis dans un relevé d'apprentissage. |
| [`phil/directory-bundle`](https://github.com/parler-haut-interagir-librement/directory-bundle) | Un répertoire de fiches avec leur historique, leurs éditeurs et leurs liens, chacune trouvée comme son auteur le décide. |
| [`phil/checkin-bundle`](https://github.com/parler-haut-interagir-librement/checkin-bundle) | L'accueil dans Symfony : points de lecture, de manifeste et de synchronisation, et un poste qui continue hors ligne. |
| [`phil/qr-attendance`](https://github.com/parler-haut-interagir-librement/qr-attendance) | Prenez les présences par code QR sans aucune liste sur les appareils : billets signés en Ed25519 vérifiés hors ligne, et code tournant affiché dans la salle que les participants lisent. |
| [`phil/comments-bundle`](https://github.com/parler-haut-interagir-librement/comments-bundle) | Des commentaires sur une page entière ou sur un passage d'un texte, avec des ancres qui suivent les modifications et des remplacements proposés. |
| [`phil/community-notes`](https://github.com/parler-haut-interagir-librement/community-notes) | Des notes communautaires écrites par des membres qualifiés et publiées par une règle d'accord croisé explicable. |
| [`phil/poll-bundle`](https://github.com/parler-haut-interagir-librement/poll-bundle) | Scrutins et bulletins dans Symfony : bulletins anonymes modifiés par reçu, et vote unique transférable par la méthode de Meek avec ses tours. |
| [`phil/elections-bundle`](https://github.com/parler-haut-interagir-librement/elections-bundle) | Des élections de modérateurs sur phil/poll-bundle : candidatures, questionnaire, une primaire quand beaucoup se présentent, vote unique transférable vérifié par des scrutateurs, un journal. |
| [`phil/survey-bundle`](https://github.com/parler-haut-interagir-librement/survey-bundle) | Menez des sondages qui s'adaptent à chaque réponse : sections conditionnelles, questions de classement et en matrice, quotas croisés, anonymes par défaut, résultats affichés au-delà d'un seuil. |
| [`phil/scheduling-poll-bundle`](https://github.com/parler-haut-interagir-librement/scheduling-poll-bundle) | Trouvez une date qui convient à tous : dates proposées répondues oui, si nécessaire ou non par lien personnel, sans compte ; meilleure date choisie, iCalendar envoyé par courriel à tous. |
| [`phil/stockroom`](https://github.com/parler-haut-interagir-librement/stockroom) | Un magasin d'accessoires : contenants imbriqués, objets comptés ou suivis un à un, journal de chaque mouvement, listes de chargement vérifiées au retour. |
| [`phil/notifications-bundle`](https://github.com/parler-haut-interagir-librement/notifications-bundle) | Des notifications sur Symfony Notifier, remises sur les canaux que chacun a choisis : centre de notifications et toasts, courriel et son résumé, Web Push, Slack ou Discord. |
| [`phil/follow-bundle`](https://github.com/parler-haut-interagir-librement/follow-bundle) | Soyez avisé de l'activité nouvelle sur ce que vous suivez : contenus, fils, annonces ou membres, au niveau que vous choisissez, par des notifications ; demandes et liens réciproques. |
| [`phil/conversation-bundle`](https://github.com/parler-haut-interagir-librement/conversation-bundle) | Des messages privés dans Symfony, scellés au repos : conversations directes et de groupe, qui peut écrire à qui, blocages, lu et non lu, notifications et Mercure facultatifs. |
| [`phil/helpdesk-bundle`](https://github.com/parler-haut-interagir-librement/helpdesk-bundle) | Un service d'assistance dans Symfony où chaque demande est une conversation privée : files traitées par rôle, statuts menés par Symfony Workflow, responsables et réponses toutes faites. |
| [`phil/mentions-bundle`](https://github.com/parler-haut-interagir-librement/mentions-bundle) | Des @mentions de membres en texte, en Markdown et dans les documents UJO, seuls les nouveaux mentionnés qui peuvent voir le contenu étant avisés, avec une autocomplétion. |
| [`phil/onboarding-bundle`](https://github.com/parler-haut-interagir-librement/onboarding-bundle) | L'accueil d'un nouveau membre : des parcours d'étapes ordonnées, la progression de chacun, une liste de contrôle et une visite guidée accessibles. |
| [`phil/open-badges-bundle`](https://github.com/parler-haut-interagir-librement/open-badges-bundle) | Open Badges dans Symfony : l'émetteur et sa clé par la configuration, son profil, ses clés et ses listes de statut servis, et une page de vérification des jetons, documents et images. |
| [`phil/certificates-bundle`](https://github.com/parler-haut-interagir-librement/certificates-bundle) | Des attestations de réussite sur Open Badges : cours et critères, attestation PDF avec code QR de vérification et justificatif signé, registre public et révocation. |
| [`phil/stockroom-bundle`](https://github.com/parler-haut-interagir-librement/stockroom-bundle) | Le magasin d'accessoires dans Symfony : contenants, objets, journal et listes de chargement dans des tables Doctrine DBAL, mouvements dans une transaction qui verrouille les objets. |
| [`phil/moderation-bundle`](https://github.com/parler-haut-interagir-librement/moderation-bundle) | Une seule file de signalements pour les messages, commentaires, réactions, annonces, messages privés et profils : rôles, historique des décisions, avis motivé aux auteurs et journal public sans noms. |
| [`phil/watched-words`](https://github.com/parler-haut-interagir-librement/watched-words) | Gardez les insultes, le pourriel et les expressions interdites hors des publications : des mots surveillés qui bloquent, retiennent, signalent, censurent, remplacent, lient ou étiquettent, et qui voient à travers le leetspeak. |
| [`phil/newsletter-bundle`](https://github.com/parler-haut-interagir-librement/newsletter-bundle) | L'infolettre d'un site : listes, double confirmation, campagnes en Markdown, envoi au rythme des profils d'expéditeur, désabonnement en un clic, centre de préférences et retours lus. |
| [`phil/newsletter-archive-bundle`](https://github.com/parler-haut-interagir-librement/newsletter-archive-bundle) | Mettez les infolettres envoyées sur le Web sans exposer les abonnés : numéros publiés par liste et par étiquette, liens de partage révocables, versions Web sans renseignements personnels. |
| [`phil/reactions-bundle`](https://github.com/parler-haut-interagir-librement/reactions-bundle) | Des réactions sur tout contenu : émojis Unicode et ceux du site, un sélecteur accessible, un Live Component qui marche aussi en simple formulaire, et des compteurs réglés par chaque site. |
| [`phil/reviews-bundle`](https://github.com/parler-haut-interagir-librement/reviews-bundle) | Des avis et des notes fiables pour les produits, les jeux ou les lieux : un par membre, notes par critère, votes d'utilité, réponses publiques, retrait selon des règles énoncées. |
| [`phil/ranking`](https://github.com/parler-haut-interagir-librement/ranking) | Triez fils, idées et questions équitablement, avec des clés explicables qu'une base de données peut stocker : Populaire, Actif, Normalisé, Controversé, Meilleur par période, Meilleur, Nouveaux commentaires. |
| [`phil/avatar`](https://github.com/parler-haut-interagir-librement/avatar) | Des avatars pour les membres sans photo : un SVG tiré d'une graine opaque, jamais d'une adresse courriel, en initiales au contraste WCAG AA, en formes ou en grilles de pixels, déterministe. |
| [`phil/habits`](https://github.com/parler-haut-interagir-librement/habits) | Le suivi d'habitudes qui ne punit pas : horaires dans le fuseau du membre, pointages faits, sautés ou partiels, séries indulgentes, une force de 0 à 100 %, stockage DBAL. |
| [`phil/secret-santa`](https://github.com/parler-haut-interagir-librement/secret-santa) | Un échange de cadeaux équitable : des tirages qui séparent les foyers et les paires de l'an dernier, en une seule boucle, vérifiables par un germe, rapiécés quand quelqu'un se retire. |
| [`phil/assignment`](https://github.com/parler-haut-interagir-librement/assignment) | Place des personnes selon leurs préférences classées (tables de jeu, ateliers, chambres, rôles) : rondes de choix ou optimum à coût minimal, avec graine, reproductible, chaque placement expliqué. |
| [`phil/proposal-review`](https://github.com/parler-haut-interagir-librement/proposal-review) | L'évaluation par un jury des appels à propositions et des concours : phases datées, critères pondérés, évaluation à l'aveugle avec conflits d'intérêts, décisions en lot, votes par paires, stockage DBAL. |
| [`phil/peer-review`](https://github.com/parler-haut-interagir-librement/peer-review) | Une évaluation équitable par les pairs pour des cours : phases datées, une répartition équilibrée tirée d'un germe, un étalonnage sur des exemples déjà notés, une double note pour le travail et pour les corrections. |
| [`phil/event-weather`](https://github.com/parler-haut-interagir-librement/event-weather) | La météo prévue au lieu et à l'heure d'un événement extérieur : Environnement Canada et ses alertes au Canada, MET Norway ailleurs, chaque fournisseur cité. |
| [`phil/library-bundle`](https://github.com/parler-haut-interagir-librement/library-bundle) | Les prêts d'une ludothèque ou d'une bibliothèque dans Symfony : un catalogue cherché sans JavaScript, des exemplaires prêtés, réservés, renouvelés et rendus, des rappels de retard par Messenger. |
| [`phil/shifts`](https://github.com/parler-haut-interagir-librement/shifts) | Des quarts de bénévoles sans double inscription : quarts fixes, par tâche ou par durée, inscription, affectation ou répartition selon les intérêts, une réserve et un tableau d'échanges. |
| [`phil/audience-segments`](https://github.com/parler-haut-interagir-librement/audience-segments) | Choisissez qui reçoit un message par des règles JSON lisibles sur les billets, les achats, le soutien et les étiquettes, avec des listes de destinataires figées et des exclusions globales, sans profilage. |
| [`phil/benefit-deliverables`](https://github.com/parler-haut-interagir-librement/benefit-deliverables) | Suivez les avantages dus à chaque membre par période comme une liste à cocher, avec des exports d'expédition de courte durée, pour les abonnements, les adhésions et les dons. |
| [`phil/external-entitlements`](https://github.com/parler-haut-interagir-librement/external-entitlements) | Des droits datés venus des plateformes de soutien, gardés localement et relus auprès de la plateforme ; un soutien qui annule garde la période payée. Adaptateurs Patreon, Ko-fi, GitHub Sponsors et Open Collective. |
| [`phil/code-of-conduct`](https://github.com/parler-haut-interagir-librement/code-of-conduct) | Publiez un code de conduite versionné, consignez qui a accepté quelle version, et acheminez les signalements chiffrés aux responsables qui n'y sont pas nommés. |
| [`phil/participant-safety-info`](https://github.com/parler-haut-interagir-librement/participant-safety-info) | Gardez chiffrés les contacts d'urgence, les allergies et les besoins d'un participant pour un événement, lisibles par ses seuls responsables, chaque lecture journalisée. |
| [`phil/shifts-bundle`](https://github.com/parler-haut-interagir-librement/shifts-bundle) | Les quarts de bénévoles dans Symfony : horaires et tableau d'échanges enregistrés par Doctrine, pages des bénévoles et des coordonnateurs, un formulaire de quart, des composants Twig, Messenger. |
| [`phil/waitlist-bundle`](https://github.com/parler-haut-interagir-librement/waitlist-bundle) | Les séances, ateliers et événements complets perdent les places libérées par les annulations : une liste d'attente les offre à tour de rôle, avec un délai, et passe les offres échues au suivant. |
| [`phil/virtual-queue`](https://github.com/parler-haut-interagir-librement/virtual-queue) | Laissez les visiteurs faire la file d'un kiosque ou d'une activité depuis leur téléphone : appels à tour de rôle ou par groupe d'embarquement, fenêtre de retour, et attente estimée sur le rythme réel. |
| [`phil/workshops-bundle`](https://github.com/parler-haut-interagir-librement/workshops-bundle) | Les séances d'atelier dans Symfony : places prises sans surréservation, inscriptions en double ignorées, listes d'attente qui offrent à tour de rôle les places libérées. |
| [`phil/trust-levels`](https://github.com/parler-haut-interagir-librement/trust-levels) | Ouvrez des droits aux membres à mesure qu'ils gagnent la confiance, sans score affiché : niveaux gardés avec un délai de grâce, fixés à la main, accès aux groupes, masquage et pseudonymes modérés. |
| [`phil/trust-levels-bundle`](https://github.com/parler-haut-interagir-librement/trust-levels-bundle) | Laissez les membres gagner des droits à mesure qu'ils montrent qu'on peut leur faire confiance, dans Symfony : une échelle en configuration, des niveaux gardés dans Doctrine, des évaluations planifiées, des membres de confiance qui masquent. |
| [`phil/reputation`](https://github.com/parler-haut-interagir-librement/reputation) | Reconnaissez les membres qui aident les autres sans jeux de karma : des points venus des pairs seulement, un plafond quotidien, un retrait exact, le vote en série annulé et aucun vote contre. |
| [`phil/spaces`](https://github.com/parler-haut-interagir-librement/spaces) | Laissez groupes, organisations et cours activer chacun leurs modules : un seul registre de ce qu'apportent les modules, avec réglages, onglets et rôles par espace. |
| [`phil/groups-bundle`](https://github.com/parler-haut-interagir-librement/groups-bundle) | Donnez aux clubs et aux équipes un lieu à eux : groupes avec visibilité et règles d'adhésion, rôles, rencontres récurrentes, présences pour les organisateurs, modules par groupe. |
| [`phil/ownership-transfer`](https://github.com/parler-haut-interagir-librement/ownership-transfer) | Confier une page, un cours ou un groupe à un autre membre : une offre qu'il accepte ou refuse, un rôle que l'ancien propriétaire garde, des transferts forcés par un administrateur, un historique. |
| [`phil/ownership-transfer-bundle`](https://github.com/parler-haut-interagir-librement/ownership-transfer-bundle) | Confier des pages, des cours et des groupes à d'autres membres dans Symfony : offres derrière une connexion récente, pages pour accepter ou refuser, transferts dans Doctrine, offres expirées à l'horaire. |
| [`phil/user-blocks`](https://github.com/parler-haut-interagir-librement/user-blocks) | Gardez hors du chemin d'un membre les membres, groupes, domaines et mots indésirables : sourdine, ignorer ou bloquer, filtres de mots-clés qui expirent, une vérification que lit chaque fonction. |
| [`phil/profiles-bundle`](https://github.com/parler-haut-interagir-librement/profiles-bundle) | Laissez les membres choisir qui voit chaque partie de leur profil : public, membres ou moi seul, champs déclarés, annuaire sur adhésion, liens vérifiés par rel="me". |
| [`phil/qa-bundle`](https://github.com/parler-haut-interagir-librement/qa-bundle) | Laissez les membres répondre aux questions des autres : votes sans votes contre, une réponse acceptée, doublons fermés vers une question canonique, tri Hot, réputation. |
| [`phil/suggested-edits`](https://github.com/parler-haut-interagir-librement/suggested-edits) | Laisser les membres proposer une modification d'un message ou d'une page, qu'une personne qui relit accepte en entier ou changement par changement, même après que le contenu a changé. |
| [`phil/forum-bundle`](https://github.com/parler-haut-interagir-librement/forum-bundle) | Tenez des forums communautaires où les fils restent faciles à retrouver : sections imbriquées, fils à lien ou à texte, tri Hot, mode lent, minuteries, limites des nouveaux comptes, fusions et scissions. |
| [`phil/wiki-bundle`](https://github.com/parler-haut-interagir-librement/wiki-bundle) | Faire écrire une communauté ensemble : pages aux révisions complètes comparées mot à mot, liens [[ ]], rétroliens, catégories, arbre libre, verrous par bloc. |
| [`phil/ideas-bundle`](https://github.com/parler-haut-interagir-librement/ideas-bundle) | Recueillez les idées d'une communauté et dites ce que devient chacune : appuis avec un budget, statuts publics avec une raison, doublons fusionnés, tri Hot, sondages. |
| [`phil/bookmarks-bundle`](https://github.com/parler-haut-interagir-librement/bookmarks-bundle) | Laissez vos membres garder ce à quoi ils veulent revenir, dans Symfony : signets privés sur tout contenu, listes partagées par lien secret, notes, rappels datés. |
| [`phil/verification-marks`](https://github.com/parler-haut-interagir-librement/verification-marks) | Des marques qui disent aux lecteurs ce que l'on sait d'un compte : un site qui renvoie au profil, un domaine prouvé, la déclaration d'un vérificateur de confiance, le membre d'un organisme, ou un robot. |
| [`phil/verification-marks-bundle`](https://github.com/parler-haut-interagir-librement/verification-marks-bundle) | Des marques de vérification dans Symfony : sites et domaines prouvés par HTTP sûr et DNS, gardés dans Doctrine, avec pages de preuve, attribution et retrait, et revérifications planifiées. |
| [`phil/user-lists`](https://github.com/parler-haut-interagir-librement/user-lists) | Les listes de membres qu'un membre tient : privées par défaut ou partagées, les sources d'un fil, les destinataires d'une invitation, jamais annoncées aux membres qui y figurent. |
| [`phil/live-chat`](https://github.com/parler-haut-interagir-librement/live-chat) | Clavardage en direct entre les visiteurs d'un site et son personnel, sur phil/conversation-bundle : une file d'attente, des agents qui prennent et passent les conversations, des heures d'ouverture et des transcriptions sur demande. |
| [`phil/matchmaking-bundle`](https://github.com/parler-haut-interagir-librement/matchmaking-bundle) | Trouvez des partenaires par les annonces : critères, lieu, mises en contact par consentement mutuel, consentement du tuteur pour les mineurs, coordonnées échangées par code QR signé. |
| [`phil/chat-community`](https://github.com/parler-haut-interagir-librement/chat-community) | Reliez une communauté à un service de clavardage, Discord d'abord : rôles liés, rôles du serveur associés, événements reflétés dans un seul sens, annonces qui ne notifient personne par défaut. |
| [`phil/assessment`](https://github.com/parler-haut-interagir-librement/assessment) | Faites passer des questionnaires et des examens : types de questions, rétroaction immédiate ou différée, notation selon la certitude, banque de questions versionnée et accommodements par personne. |
| [`phil/assessment-bundle`](https://github.com/parler-haut-interagir-librement/assessment-bundle) | Des questionnaires et des examens dans Symfony : pages des questionnaires, tentatives enregistrées et administration de la banque de questions, sur phil/assessment. |
| [`phil/digital-signage`](https://github.com/parler-haut-interagir-librement/digital-signage) | Des écrans d'événement en pages web plein écran : en cours et à suivre par salle depuis un horaire frab, quarts en poste et à combler, annonces, en direct par Mercure, hors ligne. |
| [`phil/expense-split`](https://github.com/parler-haut-interagir-librement/expense-split) | Les dépenses partagées d'un groupe : partages au cent près, taux de change figés, litiges et plan de règlement. |
| [`phil/meal-planning`](https://github.com/parler-haut-interagir-librement/meal-planning) | Planifiez les repas d'un événement : menus par service, allergènes et régimes demandés au besoin seulement, portions, liste d'achats, étiquettes d'assiettes, tout ce qui est recueilli purgé après l'événement. |
| [`phil/live-stream-bundle`](https://github.com/parler-haut-interagir-librement/live-stream-bundle) | Des diffusions en direct dans Symfony : annoncées, intégrées derrière une façade qui ne charge rien avant la demande, archivées avec leurs trous et leurs sous-titres, questions semblables regroupées. |
| [`phil/press-accreditation`](https://github.com/parler-haut-interagir-librement/press-accreditation) | Accréditer les médias à un événement : demandes avec des travaux publiés, décisions motivées avec une piste d'audit, un recours, une vue réduite pour l'entrée, purgées après. |

### Impression et produits

| Paquet | Description |
|---|---|
| [`phil/fonts`](https://github.com/parler-haut-interagir-librement/fonts) | Ce qu'un fichier de police dit de lui-même (ses noms, sa graisse, sa licence d'incorporation) et la règle `@font-face` pour le servir. |
| [`phil/print-preflight`](https://github.com/parler-haut-interagir-librement/print-preflight) | Ce qu'un imprimeur refuserait, avant que le fichier lui parvienne. |
| [`phil/print-compositor`](https://github.com/parler-haut-interagir-librement/print-compositor) | Les maquettes que montre une boutique et les fichiers d'impression que reçoit un imprimeur, dessinés à partir des mêmes calques. |
| [`phil/commerce-product-template`](https://github.com/parler-haut-interagir-librement/commerce-product-template) | Un gabarit et un visuel donnent chaque produit d'un catalogue : chaque UGS, son prix, ses canaux et ses illustrations. |
| [`phil/paged-media`](https://github.com/parler-haut-interagir-librement/paged-media) | Des documents PDF derrière une seule API : un écrivain natif sans dépendance, des champs de formulaire, des imprimés et un client Gotenberg. |
| [`phil/paged-media-bundle`](https://github.com/parler-haut-interagir-librement/paged-media-bundle) | L'écrivain PDF natif et Gotenberg derrière un seul service, des gabarits par attribut et le rendu asynchrone par Messenger. |
| [`phil/paged-media-weasyprint`](https://github.com/parler-haut-interagir-librement/paged-media-weasyprint) | Du HTML et du CSS mis en page en PDF par WeasyPrint, sans accès au réseau et avec les fichiers d'un seul dossier. |
| [`phil/pdf-watermark`](https://github.com/parler-haut-interagir-librement/pdf-watermark) | Marquer chaque PDF vendu du nom de son acheteur et de sa commande, en PHP pur : une ligne discrète par page, muette pour les lecteurs d'écran, gardée dans les métadonnées. |
| [`phil/fonts-bundle`](https://github.com/parler-haut-interagir-librement/fonts-bundle) | Un dossier de polices lu en catalogue, le CSS @font-face et un registre des licences vérifié par une commande. |
| [`phil/print-preflight-bundle`](https://github.com/parler-haut-interagir-librement/print-preflight-bundle) | Des profils d'imprimeur tirés de la configuration, des vérifications ajoutées par attribut, et les documents vérifiés avant l'impression. |
| [`phil/commerce-bundle`](https://github.com/parler-haut-interagir-librement/commerce-bundle) | Le noyau du commerce dans Symfony : commandes et ajustements, canaux, taxes par ligne, paiements aux notifications vérifiées, reçus et notes de crédit numérotés sans trou avec leur facture PDF. |
| [`phil/commerce-catalog-bundle`](https://github.com/parler-haut-interagir-librement/commerce-catalog-bundle) | Produits, variantes et grilles de prix pour une boutique Symfony sur phil/commerce-bundle : familles, produits composés, noms traduits, catégories, prix libre. |
| [`phil/commerce-storefront-bundle`](https://github.com/parler-haut-interagir-librement/commerce-storefront-bundle) | Vendre depuis une boutique Symfony sans en écrire les pages : liste des produits et filtres, fiche produit, panier, passage en caisse avec ou sans compte, commandes du client. |
| [`phil/commerce-product-template-bundle`](https://github.com/parler-haut-interagir-librement/commerce-product-template-bundle) | Chaque produit d'un motif sur un modèle, généré dans le catalogue Symfony, avec ses maquettes, ses fichiers d'impression et les commandes de production pour l'imprimeur. |
| [`phil/commerce-promotions-bundle`](https://github.com/parler-haut-interagir-librement/commerce-promotions-bundle) | Des promotions pour une boutique Symfony sur phil/commerce-bundle : pourcentage ou montant de rabais, N pour X, prix de lot, livraison gratuite, codes en séries, utilisations par client. |
| [`phil/coupons-bundle`](https://github.com/parler-haut-interagir-librement/coupons-bundle) | Des codes promotionnels avec Symfony pour les dons, billets et adhésions vendus hors catalogue : limites par code, lots, liens qui appliquent un code, usages comptés à la commande. |
| [`phil/commerce-logistics-bundle`](https://github.com/parler-haut-interagir-librement/commerce-logistics-bundle) | Stock, expéditions et livraison pour une boutique Symfony sur phil/commerce-bundle : chaque mouvement journalisé, réservations, tarifs et étiquettes des transporteurs, stock de congrès. |
| [`phil/commerce-consignment-bundle`](https://github.com/parler-haut-interagir-librement/commerce-consignment-bundle) | Vendez des biens en consignation à côté des vôtres sous une seule UGS (unité de gestion de stock) : à qui appartient chaque unité, laquelle part la première, la marge ou la commission de chaque vente, relevés et versements. |
| [`phil/inventory-alerts`](https://github.com/parler-haut-interagir-librement/inventory-alerts) | Sachez quand recommander et qui prévenir : points de commande, stock de sécurité, min/max et quantité économique, alertes de stock bas par emplacement, alertes de retour en stock et de baisse de prix sur consentement. |
| [`phil/commerce-pos-bundle`](https://github.com/parler-haut-interagir-librement/commerce-pos-bundle) | Une caisse de boutique dans Symfony sur phil/commerce-bundle : tiroirs-caisses, sessions de caisse et rapports de fin de journée, terminaux connectés, mises de côté, et ventes enregistrées hors ligne. |
| [`phil/commerce-stripe-bundle`](https://github.com/parler-haut-interagir-librement/commerce-stripe-bundle) | Acceptez les paiements par carte en ligne et sur les lecteurs Stripe Terminal, avec des webhooks vérifiés : l'adaptateur Stripe de phil/commerce-bundle et de phil/commerce-pos-bundle. |
| [`phil/commerce-paypal-bundle`](https://github.com/parler-haut-interagir-librement/commerce-paypal-bundle) | Acceptez les paiements PayPal en ligne, capturés tout de suite ou plus tard, remboursés, avec des webhooks que PayPal vérifie : l'adaptateur PayPal de phil/commerce-bundle. |
| [`phil/commerce-stored-value-bundle`](https://github.com/parler-haut-interagir-librement/commerce-stored-value-bundle) | Cartes-cadeaux et crédit en magasin pour une boutique Symfony sur phil/commerce-bundle : vendus, émis, rechargés et dépensés comme paiements, avec une carte imprimée. |
| [`phil/fraud-signals`](https://github.com/parler-haut-interagir-librement/fraud-signals) | Signaux de fraude pour une commande ou une inscription : pays qui diffèrent, essais de carte, vélocité par condensé à clé, adresses IP et domaines de courriel listés, une décision expliquée — accepter, revoir ou retenir — et une option d'observation. |
| [`phil/fraud-signals-bundle`](https://github.com/parler-haut-interagir-librement/fraud-signals-bundle) | Les signaux de fraude de phil/fraud-signals dans Symfony : les signaux et la politique par la configuration, des compteurs dans un pool de cache partagé par les workers, et une commande qui télécharge les listes d'adresses IP et de domaines de courriel. |
| [`phil/commerce-returns-bundle`](https://github.com/parler-haut-interagir-librement/commerce-returns-bundle) | Les retours pour une boutique Symfony sur phil/commerce-bundle : demandes autorisées, reçues, inspectées, articles remis en stock, remboursements, crédit en magasin, échanges, notes de crédit. |
| [`phil/commerce-reports-bundle`](https://github.com/parler-haut-interagir-librement/commerce-reports-bundle) | Sachez ce qui se vend et ce qui dort sur les tablettes : ventes brutes et nettes par produit, catégorie, canal, emplacement et caissier, rapports d'écoulement et de stock mort. |
| [`phil/commerce-subscription-bundle`](https://github.com/parler-haut-interagir-librement/commerce-subscription-bundle) | Des abonnements dans Symfony sur phil/commerce-bundle : paliers, périodes de facturation, essais, renouvellement et relances de paiement, prorata, cadeaux, places, les fonctionnalités que chaque palier débloque. |
| [`phil/preorders-bundle`](https://github.com/parler-haut-interagir-librement/preorders-bundle) | Prenez des précommandes pour ce qui sort plus tard : un acompte maintenant, le solde facturé à la sortie, des commandes modifiables jusqu'au verrouillage, les articles numériques livrés aussitôt. |
| [`phil/commerce-wholesale-bundle`](https://github.com/parler-haut-interagir-librement/commerce-wholesale-bundle) | La vente en gros pour une boutique Symfony sur phil/commerce-bundle : groupes de clients avec leurs prix et leurs minimums, règles de quantité par UGS, ventes à crédit avec conditions nettes. |
| [`phil/commerce-quick-order-bundle`](https://github.com/parler-haut-interagir-librement/commerce-quick-order-bundle) | Commande rapide pour le noyau du commerce : coller des SKU, GTIN ou ISBN depuis un tableur ou les lire au lecteur, voir chaque ligne avant qu'elle n'arrive au panier, fixer ou ajouter des quantités, garder des listes d'achats nommées par compte et racheter une commande passée. |
| [`phil/commerce-syndication-bundle`](https://github.com/parler-haut-interagir-librement/commerce-syndication-bundle) | Le catalogue d'un fournisseur vendu par d'autres boutiques, dans Symfony : prix et stock signés transmis aux revendeurs, commandes relayées et expédiées, retours crédités, un seul grand livre. |
| [`phil/product-feeds`](https://github.com/parler-haut-interagir-librement/product-feeds) | Des flux de produits pour les comparateurs et les places de marché, écrits en mémoire constante en RSS avec données de produits ou en TSV, et mis en place d'un seul coup. |
| [`phil/licensing-bundle`](https://github.com/parler-haut-interagir-librement/licensing-bundle) | Les licences des œuvres et des produits : ce que chacune exige, des pages d'attribution en HTML, UJO ou JSON-LD, et une vérification avant l'export ou l'impression. |
| [`phil/digital-downloads`](https://github.com/parler-haut-interagir-librement/digital-downloads) | Vendre des fichiers et les livrer : une page de téléchargement par acheteur sans compte, des liens signés de courte durée, des droits fixés à l'achat, des PDF marqués. |
| [`phil/digital-downloads-bundle`](https://github.com/parler-haut-interagir-librement/digital-downloads-bundle) | phil/digital-downloads dans Symfony : boutiques, page de téléchargement, produits gratuits contre une adresse confirmée, routes, courriels, et achats de phil/commerce-bundle. |
| [`phil/receipt-email`](https://github.com/parler-haut-interagir-librement/receipt-email) | Envoyez par courriel à chaque paiement son reçu numéroté et à chaque don son reçu fiscal officiel : montants tels qu'émis, une partie en texte brut, le PDF sur demande, aucun suivi. |
| [`phil/local-pickup`](https://github.com/parler-haut-interagir-librement/local-pickup) | Laissez les clients récupérer leurs commandes en magasin ou au kiosque d'un congrès : créneaux avec capacité, avis de commande prête, codes de comptoir à usage unique avec QR, délais de garde et expiration. |
| [`phil/product-bundles`](https://github.com/parler-haut-interagir-librement/product-bundles) | Vendez des produits en un seul lot : prix fixe ou réduit, stock fixé par la pièce la plus rare, coût composé de ses pièces, retours complets, lots partagés entre vendeurs. |
| [`phil/milestones`](https://github.com/parler-haut-interagir-librement/milestones) | Débloquez les jalons d'un but à mesure que son compteur grandit (montant, personnes, jour, valeur saisie), et ne fabriquez un article que si assez de commandes arrivent avant une échéance. |
| [`phil/milestones-bundle`](https://github.com/parler-haut-interagir-librement/milestones-bundle) | Montrez à vos soutiens où en est un objectif et débloquez ses paliers une seule fois, comptés à partir de vos événements Symfony : Doctrine sous verrou, Messenger, barre Twig. |
| [`phil/abandoned-cart-bundle`](https://github.com/parler-haut-interagir-librement/abandoned-cart-bundle) | Un seul rappel d'un panier laissé en plan, envoyé seulement avec le consentement exprès du client : consentement gardé en preuve, commande relue avant l'envoi, lien de retour au panier de courte durée et lien de désabonnement. |
| [`phil/invoicing-bundle`](https://github.com/parler-haut-interagir-librement/invoicing-bundle) | Des factures hors du panier : numérotées sans trou, échéances et escomptes pour paiement hâtif, paiements partiels, annulations et relances. |
| [`phil/accounting-export-bundle`](https://github.com/parler-haut-interagir-librement/accounting-export-bundle) | Les ventes et les paiements de la boutique en écritures comptables : une écriture équilibrée par versement du processeur, écrite en CSV, Beancount ou Ledger. |
| [`phil/trade-in-bundle`](https://github.com/parler-haut-interagir-librement/trade-in-bundle) | Rachetez des articles usagés contre du crédit en boutique ou de l'argent : une liste de rachat par état, des offres vérifiées à l'inspection et un registre des achats. |
| [`phil/qr-menu`](https://github.com/parler-haut-interagir-librement/qr-menu) | Des menus lus par code QR : allergènes, articles épuisés, HTML accessible, JSON-LD schema.org et cartes imprimées. |

### Contenu et recherche

| Paquet | Description |
|---|---|
| [`phil/content-bundle`](https://github.com/parler-haut-interagir-librement/content-bundle) | Du contenu par langue, étape et version : brouillons publiés par un workflow, corps publiés en UJO, routes qui gardent les anciens slugs, et une administration. |
| [`phil/locale-dimensions`](https://github.com/parler-haut-interagir-librement/locale-dimensions) | Les langues, les versions et les chaînes de repli entre langues, en objets-valeurs. |
| [`phil/publishing`](https://github.com/parler-haut-interagir-librement/publishing) | Les événements qu'envoie une page quand elle est mise en ligne ou retirée, pour ceux qui la suivent. |
| [`phil/content-transfer`](https://github.com/parler-haut-interagir-librement/content-transfer) | Déplacer du contenu entre des sites avec ses médias et ses liens : un paquet vérifié, un aperçu avant l'import, des liens réécrits, une mise à jour plutôt qu'une copie au second envoi. |
| [`phil/content-transfer-bundle`](https://github.com/parler-haut-interagir-librement/content-transfer-bundle) | Déplacer du contenu entre sites Symfony : des paquets tirés sans risque de l'API d'un autre site, gardés dans Doctrine jusqu'à leur import, une table des correspondances qui met à jour au lieu de copier. |
| [`phil/content-templates`](https://github.com/parler-haut-interagir-librement/content-templates) | Commencer un contenu à partir d'un gabarit, ou répondre par une réponse type : champs avec consignes, variables sûres de date et d'auteur, paragraphes facultatifs, rangées répétées, jamais de code. |
| [`phil/content-templates-bundle`](https://github.com/parler-haut-interagir-librement/content-templates-bundle) | Gabarits de contenu et réponses types pour Symfony : gardés dans Doctrine DBAL, choisis côte à côte avec l'aperçu de chacun, remplis par la syntaxe fermée de la librairie. |
| [`phil/scheduled-transitions-bundle`](https://github.com/parler-haut-interagir-librement/scheduled-transitions-bundle) | Publier ou dépublier à une date : des transitions de workflow planifiées et lancées par le Scheduler de Symfony. |
| [`phil/doctrine-behaviours`](https://github.com/parler-haut-interagir-librement/doctrine-behaviours) | Des comportements Doctrine : horodatage, auteurs, corbeille, arbres, slugs, positions et traductions. |
| [`phil/doctrine-behaviours-bundle`](https://github.com/parler-haut-interagir-librement/doctrine-behaviours-bundle) | Les comportements Doctrine dans Symfony : écouteurs activés par la configuration, auteur et propriétaire tirés de la personne connectée, arbres, positions, traductions, versions et leur restauration protégée. |
| [`phil/search-bundle`](https://github.com/parler-haut-interagir-librement/search-bundle) | La recherche avec facettes sur la base de données, Meilisearch ou Loupe, des synonymes par langue, et des filtres qui marchent sans JavaScript. |
| [`phil/search-loupe`](https://github.com/parler-haut-interagir-librement/search-loupe) | L'adaptateur Loupe de `phil/search-bundle` : des index de recherche dans des fichiers SQLite, sans serveur à faire tourner. |
| [`phil/search-synonyms`](https://github.com/parler-haut-interagir-librement/search-synonyms) | Des règles de synonymes par langue, vérifiées pour leurs chevauchements, lues et écrites aux formats Solr et JSON. |
| [`phil/translation-memory`](https://github.com/parler-haut-interagir-librement/translation-memory) | La traduction par segments : une mémoire de traduction, un glossaire, des contrôles de qualité, et les échanges XLIFF, TMX et TBX. |
| [`phil/translation-bundle`](https://github.com/parler-haut-interagir-librement/translation-bundle) | La traduction par segments dans Symfony : un écran de traduction, une mémoire et des glossaires dans Doctrine, des révisions et les échanges XLIFF. |
| [`phil/media-bundle`](https://github.com/parler-haut-interagir-librement/media-bundle) | Une médiathèque pour Symfony : des images autour de leur point focal en WebP ou AVIF, des SVG purifiés, des composants adaptatifs et un explorateur de fichiers. |
| [`phil/audio`](https://github.com/parler-haut-interagir-librement/audio) | De l'audio derrière un port : transcodage par ffmpeg, métadonnées, crêtes de la forme d'onde calculées sur le serveur, extraits, politique d'écoute du créateur, chapitres et transcriptions en texte minuté. |
| [`phil/audio-bundle`](https://github.com/parler-haut-interagir-librement/audio-bundle) | L'audio dans Symfony : versions et formes d'onde produites par des tâches Messenger, téléversements par la médiathèque, et un composant de lecteur accessible. |
| [`phil/video-bundle`](https://github.com/parler-haut-interagir-librement/video-bundle) | Des vidéos dans Symfony : fichiers hébergés ou HLS dans l'élément vidéo du navigateur, YouTube et Vimeo derrière une façade sans pistage, sous-titres, chapitres et transcriptions, progression comptée seulement avec consentement. |
| [`phil/transcription`](https://github.com/parler-haut-interagir-librement/transcription) | La transcription des enregistrements derrière un port : un serveur whisper.cpp tenu par le site, des adaptateurs infonuagiques refusés sans le consentement des personnes entendues, et une relecture avant publication. |
| [`phil/editorial-calendar`](https://github.com/parler-haut-interagir-librement/editorial-calendar) | Planifier les publications : éléments par contenu, langue et auteur dans leur flux de travail, lots tout ou rien, vues de calendrier, conflits et trous, export iCalendar. |
| [`phil/faq-bundle`](https://github.com/parler-haut-interagir-librement/faq-bundle) | Les questions fréquentes par section, cherchables sans JavaScript, avec des ancres stables, des votes anonymes et les données structurées FAQPage. |
| [`phil/content-access`](https://github.com/parler-haut-interagir-librement/content-access) | Décidez qui lit un contenu : public, membres, paliers par règles, accès anticipé puis public, accès progressif et glissant, établissements ; parties réservées jamais envoyées. |
| [`phil/content-access-bundle`](https://github.com/parler-haut-interagir-librement/content-access-bundle) | Montrez à chaque personne seulement les contenus qu'elle peut voir dans Symfony : voteurs, vérifications Twig, droits mis en cache par requête, et un 404 avec les bons en-têtes de cache. |
| [`phil/page-protection`](https://github.com/parler-haut-interagir-librement/page-protection) | Tenir les vandales loin d'une page : protéger la modification, le déplacement, la suppression ou la création, chacun à son niveau, avec une raison, une fin, un journal et une cascade vers les pages incluses. |
| [`phil/related-content`](https://github.com/parler-haut-interagir-librement/related-content) | Montrez les pages et produits apparentés sans profiler les lecteurs : termes communs pondérés, épingles manuelles et accessoires, achats conjoints comptés par paire, jamais par personne. |
| [`phil/reading-progress`](https://github.com/parler-haut-interagir-librement/reading-progress) | Reprenez un texte long là où le lecteur s'est arrêté, même après une modification, et gardez le pourcentage lu le plus loin, avec un événement au début et un autre à la fin. |
| [`phil/series-bundle`](https://github.com/parler-haut-interagir-librement/series-bundle) | Publiez articles, tutoriels ou leçons en série : entrées et saisons ordonnées, précédent et suivant, progression du lecteur, entrées ouvertes par date, à tour de rôle ou au compte-gouttes. |
| [`phil/curated-lists`](https://github.com/parler-haut-interagir-librement/curated-lists) | Des listes de contenus de toute sorte, choisis à la main et annotés : privées, fermées ou ouvertes aux contributions, classées ou non, un même élément dans plusieurs listes, exportées en Markdown ou en OPML. |
| [`phil/timeline-bundle`](https://github.com/parler-haut-interagir-librement/timeline-bundle) | Raconter une histoire en dates : des lignes du temps d'ères et de fils parallèles, des dates aussi floues que « v. 1820 » ou « 18XX », des listes lisibles sans script, une chronique par lieu. |
| [`phil/gallery-bundle`](https://github.com/parler-haut-interagir-librement/gallery-bundle) | Des galeries de photos sur la médiathèque : albums, albums intelligents, albums d'événement, liens de partage, contributions modérées. |

### Vie privée, sécurité et accessibilité

| Paquet | Description |
|---|---|
| [`phil/accessibility-check`](https://github.com/parler-haut-interagir-librement/accessibility-check) | Vérifier l'accessibilité d'un HTML ou d'un document UJO avant sa publication : contrastes, titres, langues, images. |
| [`phil/accessibility-statement`](https://github.com/parler-haut-interagir-librement/accessibility-statement) | Une déclaration d'accessibilité écrite à partir du rapport d'une vérification, en anglais et en français. |
| [`phil/accessibility-info`](https://github.com/parler-haut-interagir-librement/accessibility-info) | Publiez ce qu'un lieu ou un événement offre en accessibilité : entrées mesurées, toilettes, soutiens, sorties d'urgence, contacts et interruptions, selon CAN-ASC-5.2.1. |
| [`phil/creation-disclosure`](https://github.com/parler-haut-interagir-librement/creation-disclosure) | Dire comment une œuvre a été faite, IA générative comprise, dans le vocabulaire Digital Source Type de l'IPTC. |
| [`phil/indexing-consent`](https://github.com/parler-haut-interagir-librement/indexing-consent) | Si la page d'un membre peut être indexée : listée, non listée ou privée, lu par le plan du site et les données structurées. |
| [`phil/ip-anonymizer`](https://github.com/parler-haut-interagir-librement/ip-anonymizer) | Des adresses IP tronquées, hachées sous une clé ou oubliées avec leur sel, avant que rien ne les garde. |
| [`phil/analytics-bundle`](https://github.com/parler-haut-interagir-librement/analytics-bundle) | Une analytique sans identifiant de visiteur : des compteurs par jour, les petits nombres masqués, des rapports et des alertes. |
| [`phil/broken-flow-alerts`](https://github.com/parler-haut-interagir-librement/broken-flow-alerts) | Une alerte quand une inscription ou un achat cesse de se compléter, selon le rythme habituel de la semaine. |
| [`phil/identity-client-bundle`](https://github.com/parler-haut-interagir-librement/identity-client-bundle) | Un client Symfony d'un fournisseur OpenID Connect : déconnexion par canal arrière, authentification renforcée et rafraîchissements sérialisés. |
| [`phil/identity-provider-bundle`](https://github.com/parler-haut-interagir-librement/identity-provider-bundle) | Un fournisseur d'identité ouvert, un module par méthode : comptes vérifiés, mots de passe vérifiés contre les fuites, clés d'accès, TOTP, liens de connexion, réauthentification et OpenID Connect avec PKCE et clés tournantes. |
| [`phil/identity-provider-google-bundle`](https://github.com/parler-haut-interagir-librement/identity-provider-google-bundle) | Laissez les gens se connecter avec Google et le lier à leur compte en toute sécurité : connexion Google pour phil/identity-provider-bundle, avec les événements de Cross-Account Protection. |
| [`phil/identity-provider-apple-bundle`](https://github.com/parler-haut-interagir-librement/identity-provider-apple-bundle) | Permettez la connexion avec Apple, relais privé compris, et liez-la au compte en toute sûreté ; les sessions prennent fin quand la personne retire son accès ou efface son identifiant Apple. |
| [`phil/saml-sp`](https://github.com/parler-haut-interagir-librement/saml-sp) | Laissez les gens se connecter avec le compte de leur organisation : un fournisseur de services SAML 2.0 pour PHP qui vérifie les assertions signées et les associe aux utilisateurs. |
| [`phil/saml-sp-bundle`](https://github.com/parler-haut-interagir-librement/saml-sp-bundle) | Laissez les gens se connecter avec le compte de leur organisation dans Symfony : authentification unique SAML 2.0, un fournisseur d'identité par organisation, comptes créés à la première connexion. |
| [`phil/email-address`](https://github.com/parler-haut-interagir-librement/email-address) | Des adresses de courriel qu'un serveur peut livrer, avec des suggestions pour les fautes comme gmial.com. |
| [`phil/email-address-bundle`](https://github.com/parler-haut-interagir-librement/email-address-bundle) | Repère dans les formulaires les adresses de courriel mal tapées, jetables ou impossibles à livrer, et change les rebonds et les plaintes en décisions de suspension, de désabonnement ou d'examen. |
| [`phil/mail-auth-check`](https://github.com/parler-haut-interagir-librement/mail-auth-check) | Sachez avant l'envoi si les destinataires feront confiance à votre courriel : SPF et sa limite de dix requêtes, DKIM et DMARC vérifiés selon un profil d'expéditeur. |
| [`phil/rate-limit`](https://github.com/parler-haut-interagir-librement/rate-limit) | Une garde de construction qui refuse, en production, une limite de débit comptée à part sur chaque serveur. |
| [`phil/rate-limit-bundle`](https://github.com/parler-haut-interagir-librement/rate-limit-bundle) | Des limites de débit déclarées sur les contrôleurs, les routes et les formulaires, avec des réponses 429 et les en-têtes RateLimit. |
| [`phil/usage-meter`](https://github.com/parler-haut-interagir-librement/usage-meter) | Des quotas qui refusent une action avant qu'elle dépasse sa limite : compteurs par sujet sur des mois civils, des périodes de facturation ou des fenêtres glissantes. |
| [`phil/usage-meter-bundle`](https://github.com/parler-haut-interagir-librement/usage-meter-bundle) | Les quotas dans Symfony : compteurs déclarés dans la configuration, décomptes dans la base de données, limites tirées de fournisseurs ou d'abonnements, limiteurs de débit sur un compteur. |
| [`phil/safe-http`](https://github.com/parler-haut-interagir-librement/safe-http) | Lire les adresses que donnent les membres ou d'autres sites sans atteindre votre propre réseau : redirections vérifiées une à une. |
| [`phil/idempotency`](https://github.com/parler-haut-interagir-librement/idempotency) | Exécuter une opération une fois par clé d'idempotence, rejouer sa réponse, et traiter une fois chaque message de Messenger. |
| [`phil/browser-security-bundle`](https://github.com/parler-haut-interagir-librement/browser-security-bundle) | La Content Security Policy avec ses nonces, HSTS, des cookies signés et les autres protections qu'impose un navigateur, page par page. |
| [`phil/cors-bundle`](https://github.com/parler-haut-interagir-librement/cors-bundle) | Laissez les navigateurs appeler votre API depuis les origines que vous autorisez : des règles CORS par chemin pour Symfony, la requête préalable traitée tôt, jamais de joker avec des identifiants. |
| [`phil/legal-notices`](https://github.com/parler-haut-interagir-librement/legal-notices) | Les mentions légales et la politique de confidentialité en documents versionnés, remplis à partir de l'identité de l'éditeur. |
| [`phil/legal-notices-bundle`](https://github.com/parler-haut-interagir-librement/legal-notices-bundle) | Les mentions légales et la politique de confidentialité d'un site à leurs propres adresses, dans chaque langue, chaque version gardée et liée depuis le pied de page. |
| [`phil/terms-bundle`](https://github.com/parler-haut-interagir-librement/terms-bundle) | Des conditions d'utilisation versionnées : versions publiées une fois, registre d'acceptations en ajout seul, barrière pour une nouvelle version importante, rappels et pages publiques avec leurs changements. |
| [`phil/accessibility-statement-bundle`](https://github.com/parler-haut-interagir-librement/accessibility-statement-bundle) | La déclaration d'accessibilité d'une application : versionnée, publiée à /accessibilite en français et en anglais avec le libellé des WCAG, d'EN 301 549 ou de la Loi canadienne sur l'accessibilité. |
| [`phil/resource-permissions`](https://github.com/parler-haut-interagir-librement/resource-permissions) | Permissions par ressource sur un seul modèle sujet-relation-objet : relations déclarées, droits hérités dans un arbre, vérifications et listes bornées. |
| [`phil/access-bundle`](https://github.com/parler-haut-interagir-librement/access-bundle) | Visibilité par élément, niveaux de partage qui expirent seuls, groupes d'accès et « voir comme ce membre » journalisé, décidés par des voteurs Symfony. |
| [`phil/organizations-bundle`](https://github.com/parler-haut-interagir-librement/organizations-bundle) | Les organisations dans Symfony : des membres désignés par un sujet opaque, des rôles et des équipes, des invitations limitées dans le temps et en usages, l'adhésion par un domaine de courriel vérifié, et l'action au nom d'une organisation avec l'auteur réel consigné. |
| [`phil/access-codes`](https://github.com/parler-haut-interagir-librement/access-codes) | Codes à usage unique par lots nommés, remis une seule fois et gardés en empreintes à clé, rachetés de façon atomique, essais bornés par un limiteur. |
| [`phil/access-links`](https://github.com/parler-haut-interagir-librement/access-links) | Invitations par lien personnel : jeton gardé en empreinte à clé, réponse modifiable jusqu'à la clôture, rappels aux seuls non-répondants. |
| [`phil/share-links`](https://github.com/parler-haut-interagir-librement/share-links) | Liens nommés et révocables vers une ressource ou sa branche, avant ou après sa mise en ligne : jetons à clé dans le chemin, mot de passe facultatif, expiration par défaut, visites comptées sans garder d'adresse, et alerte passé un seuil. |
| [`phil/share-links-bundle`](https://github.com/parler-haut-interagir-librement/share-links-bundle) | Branche phil/share-links dans Symfony : ses magasins dans Doctrine DBAL, les routes qu'ouvre un lien avec son formulaire de mot de passe et les en-têtes d'une page partagée, la page qui gère les liens d'une ressource, et l'alerte d'un lien comme événement. |
| [`phil/invitations`](https://github.com/parler-haut-interagir-librement/invitations) | Laissez les membres inviter de nouvelles personnes sans pourriel : invitations personnelles à une adresse ou liens partagés à nombre d'usages, quotas par personne qui invite, droits appliqués à l'acceptation. |
| [`phil/privacy-bundle`](https://github.com/parler-haut-interagir-librement/privacy-bundle) | Les lois sur la vie privée en code : champs personnels déclarés, journaux expurgés, export et effacement, purges de conservation, consentement aux témoins refusé par défaut, demandes par lien vérifié et copies de base anonymisées. |
| [`phil/audit-bundle`](https://github.com/parler-haut-interagir-librement/audit-bundle) | Un journal d'audit en ajout seul : lignes chaînées par empreinte, indexées par acteur, action et enregistrement, engagements salés sur les champs personnels et ancrages externes. |
| [`phil/audit-viewer-bundle`](https://github.com/parler-haut-interagir-librement/audit-viewer-bundle) | Le journal d'audit lu dans EasyAdmin : filtres, historique d'un enregistrement, état de chaque chaîne et export CSV journalisé. |
| [`phil/user-secrets-bundle`](https://github.com/parler-haut-interagir-librement/user-secrets-bundle) | Les clés d'API et jetons OAuth que les gens confient à un site : scellés par chiffrement d'enveloppe à clés tournantes, rafraîchis sous verrou, révocables et effacés avec le compte. |
| [`phil/secrets-rotation`](https://github.com/parler-haut-interagir-librement/secrets-rotation) | Fait tourner les secrets d'une application en quatre étapes rejouables sur des anneaux de clés ordonnés : la clé courante signe, les autres vérifient jusqu'à leur retrait ou leur compromission. |
| [`phil/secrets-rotation-bundle`](https://github.com/parler-haut-interagir-librement/secrets-rotation-bundle) | Branche phil/secrets-rotation dans Symfony : l'inventaire des secrets en configuration, des anneaux de clés gardés dans des fichiers, une avance quotidienne sur le Scheduler, des commandes de rotation et de compromission, et KeyRings pour les bundles qui signent. |
| [`phil/api-keys-bundle`](https://github.com/parler-haut-interagir-librement/api-keys-bundle) | Des jetons d'accès pour une API publique : conservés en empreinte et montrés une seule fois, à portée limitée, expirants, révocables et renouvelés, vérifiés par Symfony Security. |
| [`phil/guardian-consent`](https://github.com/parler-haut-interagir-librement/guardian-consent) | Le consentement parental des membres sous l'âge du consentement : tranches d'âge par juridiction, consentement par fonction par lien courriel signé, preuves datées et retrait. |
| [`phil/delegated-accounts`](https://github.com/parler-haut-interagir-librement/delegated-accounts) | Des délégations datées entre comptes, un parent pour un mineur ou un collègue à l'accueil : droits exacts vérifiés au moment d'agir, et délégations qui finissent pendant un quart. |
| [`phil/age-gate`](https://github.com/parler-haut-interagir-librement/age-gate) | Demander à un visiteur une tranche d'âge, jamais une date de naissance, et ouvrir un contenu selon son âge minimum, d'après ISO/IEC 27566-1. |
| [`phil/age-gate-bundle`](https://github.com/parler-haut-interagir-librement/age-gate-bundle) | Ouvrir un contenu selon son âge minimum dans Symfony : un formulaire neutre qui demande une tranche d'âge, la réponse gardée dans la session pour la visite, un voteur pour is_granted(). |
| [`phil/webauthn-step-up`](https://github.com/parler-haut-interagir-librement/webauthn-step-up) | La clé d'accès redemandée avant une action sensible pour les sites autonomes, sur le mode sudo de Symfony 8.2. |
| [`phil/webauthn`](https://github.com/parler-haut-interagir-librement/webauthn) | La vérification des clés d'accès sans cadriciel WebAuthn : clés ES256, RS256 et EdDSA, CBOR borné, données client et d'authentificateur, signatures et compteurs. |
| [`phil/webauthn-fixtures`](https://github.com/parler-haut-interagir-librement/webauthn-fixtures) | Des authentificateurs logiciels et des écrivains CBOR pour tester le code des clés d'accès : clés ES256, RS256 et EdDSA, inscriptions, connexions et réponses altérées. |
| [`phil/account-lifecycle`](https://github.com/parler-haut-interagir-librement/account-lifecycle) | Avertissez les comptes inactifs, puis supprimez-les après un préavis juste : deux ans et soixante jours par défaut, rappels, lien de maintien en un clic, exemptions. |
| [`phil/heatmaps`](https://github.com/parler-haut-interagir-librement/heatmaps) | Des cartes de chaleur de clics et de défilement des pages déclarées, comptées par affichage sans aucun identifiant et montrées seulement au-dessus d'un seuil de petits nombres. |

### PHIL UX

| Paquet | Description |
|---|---|
| [`phil/ux-css`](https://github.com/parler-haut-interagir-librement/ux-css) | phil-ux, un cadre CSS presque sans classes sur des jetons `--phil-*`, clair et sombre, aux thèmes vérifiés pour le contraste. |
| [`phil/ux-kit-bundle`](https://github.com/parler-haut-interagir-librement/ux-kit-bundle) | Le kit PHIL UX du Symfony UX Toolkit : les recettes du kit Shadcn, habillées par phil-ux, copiées par `ux:install`. |
| [`phil/ux-bundle`](https://github.com/parler-haut-interagir-librement/ux-bundle) | Le thème de formulaire PHIL UX sur chaque formulaire d'une application Symfony, et la feuille de `phil/ux-css` dans AssetMapper. |
| [`phil/ux-easyadmin-bundle`](https://github.com/parler-haut-interagir-librement/ux-easyadmin-bundle) | L'administration EasyAdmin aux couleurs, coins et polices des jetons de phil-ux, en clair et en sombre. |
| [`phil/ux-kit-shadcn`](https://github.com/parler-haut-interagir-librement/ux-kit-shadcn) | Les versions Tailwind, dans le style du kit Shadcn, des recettes de plus de PHIL UX, sous les mêmes noms et props, copiées par `ux:install`. |

### Intégrations

| Paquet | Description |
|---|---|
| [`phil/standard-webhooks`](https://github.com/parler-haut-interagir-librement/standard-webhooks) | Signez et vérifiez des webhooks que n'importe quelle bibliothèque Standard Webhooks peut envoyer ou vérifier. |
| [`phil/standard-webhooks-bundle`](https://github.com/parler-haut-interagir-librement/standard-webhooks-bundle) | Des livraisons de webhooks vérifiées en arguments de contrôleur, et des webhooks signés envoyés depuis Symfony. |
| [`phil/circuit-breaker`](https://github.com/parler-haut-interagir-librement/circuit-breaker) | Un disjoncteur par tiers : les appels cessent aussitôt quand il échoue sans arrêt, et reprennent quand il se rétablit. |
| [`phil/circuit-breaker-bundle`](https://github.com/parler-haut-interagir-librement/circuit-breaker-bundle) | Des circuits déclarés en configuration, leurs états partagés par les workers, et des clients HTTP derrière leurs circuits. |
| [`phil/bounce-parser`](https://github.com/parler-haut-interagir-librement/bounce-parser) | Sachez ce que dit chaque message de votre boîte de rebonds, et quoi faire de l'adresse qu'il nomme. |
| [`phil/api-contract`](https://github.com/parler-haut-interagir-librement/api-contract) | Les deux côtés du contrat d'une API HTTP : détails de problème, signaux de dépréciation, et un document OpenAPI vérifié selon des niveaux de règles. |
| [`phil/api-contract-bundle`](https://github.com/parler-haut-interagir-librement/api-contract-bundle) | Détails de problème, contrôleurs idempotents et dépréciés, et le document OpenAPI vérifié en intégration continue, pour Symfony. |
| [`phil/ai-bundle`](https://github.com/parler-haut-interagir-librement/ai-bundle) | Des tâches de modèles de langage sur Symfony AI, avec quotas, budgets et clés propres aux gens, et un journal des coûts qui n'enregistre jamais une invite ni une réponse. |
| [`phil/automations`](https://github.com/parler-haut-interagir-librement/automations) | Un constructeur d'automatisations sans code pour les événements d'un site : définitions JSON, délais, filtres et branches, reprises et compensation, par Messenger. |
| [`phil/lti`](https://github.com/parler-haut-interagir-librement/lti) | LTI 1.3 des deux côtés, outil et plateforme : le lancement OpenID Connect, Deep Linking 2.0, des rôles et des revendications typés, et les services de notes et de listes de LTI Advantage. |
| [`phil/lti-bundle`](https://github.com/parler-haut-interagir-librement/lti-bundle) | LTI 1.3 dans Symfony : les routes du lancement, de Deep Linking et du jeu de clés, un authentificateur des lancements vérifiés, des magasins sur Doctrine DBAL et des notes envoyées par Messenger. |
| [`phil/elearning-packages`](https://github.com/parler-haut-interagir-librement/elearning-packages) | Les paquets SCORM 1.2, SCORM 2004 et cmi5 lus de façon sûre, sans plateforme d'apprentissage : l'archive vérifiée avant toute lecture, le manifeste lu en valeurs. |
| [`phil/courses-bundle`](https://github.com/parler-haut-interagir-librement/courses-bundle) | Des cours en ligne dans Symfony : modules et activités, inscriptions, progression et achèvement, ouverture par date, import des paquets SCORM et cmi5, lancements cmi5 vérifiés, un magasin xAPI local ou distant. |
| [`phil/competencies`](https://github.com/parler-haut-interagir-librement/competencies) | Savoir ce que chaque personne maîtrise : référentiels de compétences à identifiants stables, évaluations sur des échelles, plans par rôle, alignement Open Badges, import CASE et CSV. |
| [`phil/spaced-repetition`](https://github.com/parler-haut-interagir-librement/spaced-repetition) | Planifiez des révisions pour que l'apprenant retienne plus en étudiant moins : l'algorithme FSRS-6, des étapes d'apprentissage, une file de révision et des journaux de révision à rejouer. |
| [`phil/story-graph`](https://github.com/parler-haut-interagir-librement/story-graph) | Écrivez des leçons à embranchements et des livres-jeux sous forme de graphes vérifiés : choix conditionnés par des règles, variables, choix à usage unique et de repli, lectures à conserver, Twee 3. |
| [`phil/mentoring-bundle`](https://github.com/parler-haut-interagir-librement/mentoring-bundle) | Le mentorat dans Symfony : des mentors suggérés selon les critères déclarés, acceptés par les deux personnes, suivis par objectifs, rencontres et notes privées ou partagées. |
| [`phil/virtual-classroom`](https://github.com/parler-haut-interagir-librement/virtual-classroom) | Des classes en ligne en direct derrière un seul port : salles BigBlueButton et Jitsi, liens d'accès signés par rôle, assiduité avec heures d'arrivée et de départ, enregistrements. |
| [`phil/virtual-classroom-bundle`](https://github.com/parler-haut-interagir-librement/virtual-classroom-bundle) | Des classes en direct dans Symfony sur BigBlueButton ou Jitsi : liens d'accès par rôle, assiduité et enregistrements par des webhooks signés, assiduité comptée comme achèvement de cours. |
| [`phil/mime-reader`](https://github.com/parler-haut-interagir-librement/mime-reader) | Des courriels bruts lus comme des entrées hostiles : champs d'en-tête, parties MIME imbriquées et champs des rapports sous des limites, corps décodés à la demande en UTF-8. |
| [`phil/inbound-mail-bundle`](https://github.com/parler-haut-interagir-librement/inbound-mail-bundle) | Faire des courriels que les gens envoient du contenu : d'un serveur de courriel, d'IMAP, de Postmark, de Mailgun ou de SES, vérifiés par DMARC, analysés, réponses enfilées, livrés ou retenus. |
| [`phil/calendar-import`](https://github.com/parler-haut-interagir-librement/calendar-import) | Gardez un calendrier en phase avec des flux iCalendar externes : lus par URL selon un horaire, changements détectés, dernier bon état gardé quand un flux échoue, modifications des rédacteurs conservées. |
| [`phil/feed-import`](https://github.com/parler-haut-interagir-librement/feed-import) | Suivez les fils RSS et Atom d'autres sites : chaque nouvelle entrée devient un brouillon avec sa source et son lien canonique, son HTML purifié, des lectures espacées, les concentrateurs WebSub repérés. |
| [`phil/sms-bundle`](https://github.com/parler-haut-interagir-librement/sms-bundle) | Envoi et réception de SMS sur symfony/notifier : segments comptés avant l'envoi, STOP, START et HELP lus à la réception, consentement retiré aussitôt et gardé en preuve, rapports des fournisseurs lus par webhook. |

### Exploitation

| Paquet | Description |
|---|---|
| [`phil/feature-flags-bundle`](https://github.com/parler-haut-interagir-librement/feature-flags-bundle) | Désactivez une fonctionnalité sans déploiement, menez un test A/B et forcez l'ouverture du circuit d'un tiers défaillant. |
| [`phil/console-bundle`](https://github.com/parler-haut-interagir-librement/console-bundle) | Des commandes de console Symfony plus sûres. |
| [`phil/migration`](https://github.com/parler-haut-interagir-librement/migration) | Des notes de version et des nouvelles que les migrations Doctrine envoient au clavardage une fois l'exécution terminée. |
| [`phil/migration-bundle`](https://github.com/parler-haut-interagir-librement/migration-bundle) | Chaque exécution de `doctrine:migrations:migrate` annoncée une seule fois sur vos canaux de clavardage. |
| [`phil/backup`](https://github.com/parler-haut-interagir-librement/backup) | Sauvegardez une base de données et ses fichiers médias, chiffrés et en rotation, restaurez-les derrière une garde, et prouvez qu'ils se restaurent. |
| [`phil/backup-bundle`](https://github.com/parler-haut-interagir-librement/backup-bundle) | Sauvegardez la base de données et les fichiers médias d'une application Symfony à partir de sa configuration, restaurez-les derrière une garde, et testez qu'ils se restaurent. |
| [`phil/monitoring-bundle`](https://github.com/parler-haut-interagir-librement/monitoring-bundle) | La surveillance d'un site Symfony : sa santé, un mode maintenance, les battements de cœur de ses tâches planifiées et ses files d'attente Messenger. |
| [`phil/reporting-bundle`](https://github.com/parler-haut-interagir-librement/reporting-bundle) | Des tableaux de bord et des rapports pour les applications Symfony : des chiffres fournis par n'importe quel bundle, des graphiques dessinés sans script, des rapports exportés, planifiés et livrés. |
| [`phil/route-access-check`](https://github.com/parler-haut-interagir-librement/route-access-check) | Chaque route a une règle d'accès, ou dit pourquoi elle est publique : c'est vérifié en intégration continue, avant la mise en production. |
| [`phil/route-access-check-bundle`](https://github.com/parler-haut-interagir-librement/route-access-check-bundle) | `bin/console phil:route-access:check` : chaque route de l'application a une règle d'accès, sinon l'étape d'intégration continue échoue. |
| [`phil/data-table-export`](https://github.com/parler-haut-interagir-librement/data-table-export) | Des tableaux exportés en CSV gardé contre l'injection de formules, ou en XLSX écrit par blocs, les mêmes octets pour la même feuille. |
| [`phil/import-wizard`](https://github.com/parler-haut-interagir-librement/import-wizard) | Importez des fichiers CSV sans surprise : un essai à blanc montre chaque ligne comme création, mise à jour ou refus, les correspondances se rejouent, et les lignes rejetées reviennent pour correction. |
| [`phil/duplicate-detector`](https://github.com/parler-haut-interagir-librement/duplicate-detector) | Trouve les fiches qui décrivent la même personne, le même lieu ou le même événement, pèse chaque champ en bits pour dire pourquoi, et prépare leur fusion pour qu'une personne l'approuve. |
| [`phil/admin-notes`](https://github.com/parler-haut-interagir-librement/admin-notes) | Des notes internes sur toute fiche, tenues à l'écart de ce que la personne voit : d'équipe ou personnelles, épinglées en tête, chaque lecture et chaque changement envoyés à un journal d'audit. |
| [`phil/incident-mode`](https://github.com/parler-haut-interagir-librement/incident-mode) | Un mode incident : des préréglages qui suspendent inscriptions, invitations ou messages pour une durée obligatoire, levés automatiquement. |
| [`phil/incident-mode-bundle`](https://github.com/parler-haut-interagir-librement/incident-mode-bundle) | Le mode incident dans Symfony : inscriptions, invitations ou formulaires suspendus pendant une attaque, un avis public honnête, une levée programmée, un journal et une page d'administration. |
| [`phil/status-page-bundle`](https://github.com/parler-haut-interagir-librement/status-page-bundle) | Une page d'état des services en HTML, JSON et Atom sans script, et un instantané statique poussé hors de l'infrastructure surveillée. |
| [`phil/error-tracking`](https://github.com/parler-haut-interagir-librement/error-tracking) | Le suivi des erreurs gardé chez soi : événements groupés par empreinte stable, purgés des données personnelles et des secrets avant toute écriture. |
| [`phil/error-tracking-bundle`](https://github.com/parler-haut-interagir-librement/error-tracking-bundle) | phil/error-tracking dans Symfony : requêtes, workers, commandes et navigateurs captés, groupes gardés avec une purge, pages par rôle et alertes de clavardage pour les nouveaux groupes et les régressions. |
| [`phil/data-table-bundle`](https://github.com/parler-haut-interagir-librement/data-table-bundle) | Des tableaux de données en Live Component : tri, filtres, pagination, actions par ligne et en lot, édition sur place, et le même état dans l'adresse sans JavaScript. |
| [`phil/sites-console-bundle`](https://github.com/parler-haut-interagir-librement/sites-console-bundle) | Exploitez de nombreux sites Symfony depuis une seule console : versions et santé tirées par requêtes signées, alertes, réglages poussés une fois, mises à jour par lots qui s'arrêtent à l'échec. |
| [`phil/tasks-bundle`](https://github.com/parler-haut-interagir-librement/tasks-bundle) | Menez le travail d'une équipe sur des tableaux kanban dans Symfony : limites de travail en cours, tâches partagées faites quand chaque responsable l'est, listes de vérification, répétitions, liens vers tout. |

Tous les paquets sont en `0.x` : leur API peut encore changer d'une version mineure à l'autre, comme le consigne leur
CHANGELOG. D'autres paquets rejoignent la vitrine par petits groupes quotidiens.

## Installer un paquet

Demandez le paquet voulu ; un bundle amène sa bibliothèque avec lui :

```sh
composer require phil/money-bundle
```

Un profil installe une famille de paquets en un seul require : `phil/profile-secure-input` pour ce que les usagers
envoient, `phil/profile-editorial` pour le contenu éditorial.

Le README et le dossier `doc/` de chaque paquet disent ce qu'il exige, comment le configurer et ce qu'il laisse à
l'application.

## Organisation

- `packages/<nom>/` : un paquet par dossier, installable seul, avec son `composer.json`, son README en anglais et en
  français, son CHANGELOG, sa licence, sa documentation dans `doc/` (miroir français dans `doc/fr/`) et ses tests.
- La racine les relie par un dépôt Composer `path` et porte l'outillage de qualité commun, qui vient de
  [`phil/dev-tools`](https://github.com/parler-haut-interagir-librement/dev-tools).

## Contribuer

Les tickets et les demandes de fusion vont dans **ce dépôt**, jamais dans les dépôts copiés, que chaque copie écrase.
Lisez le [guide de contribution](CONTRIBUTING.fr.md) et le [code de conduite](CODE_OF_CONDUCT.fr.md). Signalez une
vulnérabilité en privé, comme l'explique la [politique de sécurité](SECURITY.fr.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir
[LICENSE](LICENSE). Chaque paquet porte son propre fichier de licence.
