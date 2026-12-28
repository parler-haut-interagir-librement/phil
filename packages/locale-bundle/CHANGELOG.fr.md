<!-- phil-dev source-sha256=18beae06f96ef0cd4ed9a837dc422efcad69a183b742b23922142f265ab75c8c -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/locale-bundle` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/). Jusqu'au lancement
public du paquet, scindé vers son dépôt public, ce fichier garde une seule section « Ajouté » qui décrit l'état actuel.

## Unreleased

La prochaine version est 0.1.0-alpha.

### Ajouté

- `phil_locale.sources` : où lire la langue d'une requête, dans l'ordre — la route, l'hôte, `ui_locales`, le choix du
  visiteur, son compte, le navigateur, ou un `LocaleSource` de l'application.
- `SiteLocales` : les langues servies par le site, et la plus proche d'une étiquette de langue, par les langues parentes
  et les écritures de CLDR. Une variante régionale n'en remplace une autre que si `accepts` le dit.
- `formats` : la langue des dates et des nombres, distincte de celle des textes, choisie selon la région du visiteur.
- `phil_locale_switcher()` et `phil_locale_links()` : la page dans chaque langue, avec sa requête, sur l'hôte de la langue
  quand chacune a le sien. `LocalizedRouteParameters` traduit un slug. Les liens et les boutons sont ceux de
  `phil/ux-kit-bundle`.
- `phil_locale_offer()` : demande une langue au visiteur quand le site n'a aucune de celles qu'il a demandées, au lieu de
  donner celle par défaut sans un mot. La question est écrite dans chaque langue du site.
- `phil_locale_alternates()` : le `hreflang` de chaque version d'une page, la même liste sur toutes, avec l'adresse sans
  langue, nommée par `x_default`, comme `x-default`.
- `POST /locale/choose` : garde le choix dans un témoin et sur le compte, dans la table `phil_locale_account`, et émet
  `LocaleChosen` ; un écouteur qui échoue va au journal. `entity_manager` nomme le gestionnaire d'entités de la table.
- `Vary` nomme les en-têtes dont la langue d'une page a dépendu, et aucun quand son adresse la dit. La page d'une
  personne connectée dont le compte a été interrogé est privée.
- L'export et l'effacement de la langue d'un compte par `phil/privacy-bundle`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README, et son miroir français.
