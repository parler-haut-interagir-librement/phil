<!-- phil-dev source-sha256=4d0bce42c9faff89e1b2b3746454d60ec9d0bdae374085c9410b56888c280b8e -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/timeline-bundle` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.3.0-alpha.

### Ajouté

- Les saisons : `2001-21` est le printemps 2001, comme l'écrit EDTF, `22` l'été, `23` l'automne, `24` l'hiver, et `29` à
  `32` ceux de l'hémisphère sud. Une saison se range entre l'année et son premier mois, et se dit en anglais et en
  français, « spring 2001 », « avant le printemps 2001 ». `Season` les nomme, et `FuzzyDate::season()` construit une
  date.

### Modifié

- `Precision` a un cas de plus, `Season`, entre `Year` et `Month` : un `match` sur ses cas en a besoin.

## Non publié

La prochaine version est la 0.2.0-alpha.

### Modifié

- **Rupture.** Une ligne du temps est marquée `data-slot="timeline"`, `timeline-item`, `timeline-date` et
  `timeline-content`, sans les classes `isTimeline…`, que `phil/ux-css` 0.9 n'a plus. Les styles d'un site qui lisent
  ces classes lisent plutôt le `data-slot`.
- Suggère `phil/ux-css`, et le refuse avant la 0.9 quand il est installé.

## 0.1.1-alpha - 2026-12-22

### Sécurité

- Refuse `twig/twig` avant la 3.32.1 quand il est installé : la version de sécurité de Twig du 2026-12-21 corrige les
  avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés : `CVE-2026-156287` (élevé),
  `CVE-2026-156288`, `CVE-2026-156285` et `CVE-2026-156286`.

## 0.1.0-alpha - 2026-12-11

### Ajouté

- `FuzzyDate` : des dates connues à la minute, au jour, au mois, à l'année, à la décennie (`182X`) ou au siècle
  (`18XX`), approximatives (`~`), au plus tard (`..` avant) ou au plus tôt (`..` après), dans un texte proche d'EDTF
  qu'elle lit et réécrit ; des années de -9999 à 9999, comptées comme le font les astronomes, dans le calendrier
  grégorien proleptique ; les minutes que couvre chaque date et l'ordre des dates sur une ligne du temps, la plus
  grossière d'abord.
- `DateWriter` : une date ou un intervalle dit en anglais ou en français, les mois et l'ordre des parties venus d'ICU,
  gardés grégoriens avant 1582 : « vers 1820 », « années 1820 », « 19e siècle », « 44 av. J.-C. », « depuis 2020 ».
- Des lignes du temps déclarées dans la configuration, avec leur titre, leurs sources, leurs fils, leurs ères et le
  nombre maximal d'entrées montrées, vérifiées à la construction du conteneur.
- `Chronology` : les entrées de chaque source d'une ligne du temps, chacune lue jusqu'à une entrée de plus que le
  maximum montré, triées, coupées à ce maximum avec la coupe signalée, regroupées par ère (une entrée dans la première
  ère qui la contient) et par fil.
- Les sources : tout service de `EntrySourceInterface`, étiqueté par l'autoconfiguration ; la source `entered` des
  entrées saisies à la main.
- Les magasins des entrées saisies à la main : `doctrine`, une table sur Doctrine DBAL ajoutée au schéma que génère
  l'ORM, clés comparées octet par octet sous MySQL, lignes vérifiées de nouveau à la lecture ; `memory`, pour les tests.
- Des entrées avec un titre, une fin, un fil, un résumé, une adresse limitée à un chemin du site ou à `http` et
  `https`, et un lieu avec ses coordonnées.
- Les gabarits : `timeline()` écrit une ligne du temps en listes ordonnées avec les classes de la frise du kit PHIL UX,
  par ère ou par fil, lisible sans script ; `timeline_view()`, `timeline_span()`, `timeline_text()` et le filtre
  `timeline_date` pour le balisage propre à l'application ; des textes en anglais et en français, du traducteur quand
  il y en a un.
- La vue chronique, en option : `timeline_chronicle()` raconte une ligne du temps par lieu, chaque lieu avec ses
  coordonnées dans `data-latitude` et `data-longitude` pour une carte.
- Une cible de fuzz pour la lecture des dates, `timeline-date`.
- Le squelette du paquet : `composer.json`, `phil-dev.php` et `composer-dependency-analyser.php`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- La recette Flex dans `recipe/0.1` : le bundle inscrit et `config/packages/phil_timeline.yaml`, son magasin et une
  première ligne du temps en commentaire.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.
