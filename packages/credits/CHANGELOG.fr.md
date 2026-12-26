<!-- phil-dev source-sha256=107a2fdd75e3c3f563ea88c132ee90347713e7ab40e89ed703b77006780d5bce -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/credits` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## 0.1.0-alpha - 2026-12-26

### Ajouté

- `Credits` : les crédits d'une œuvre, toujours valides et immuables — les groupes de contributeurs en ordre, les œuvres
  qu'elle utilise, ses droits et la façon dont elle a été faite.
- `Relator` : 97 rôles du vocabulaire MARC, en anglais et en français ; `Role::named()` pour les autres, avec le code le
  plus proche quand il y en a un. `EditorialDirector` est « Direction éditoriale générale », au-dessus d'`Editor`,
  « Direction éditoriale ».
- `withoutContributor()` : les crédits sans une personne qui demande d'en être retirée.
- `StandardGroup` : les intertitres habituels d'une page de crédits, traduits ; tout autre intertitre avec ses mots.
- `Attribution` : l'œuvre d'une autre personne, sa mention à part des conditions de sa réutilisation ;
  `attributionsToConfirm()` trouve celles que personne n'a vérifiées.
- `Rights` et `License` : réservés, sous licence, utilisé avec permission, domaine public ou à confirmer ; les adresses
  des licences Creative Commons et de CC0.
- `HtmlCredits` : la page accessible, avec la langue de chaque texte et un niveau d'intertitre à choisir.
- `EpubCredits`, `PdfCredits` et `SchemaOrgCredits` : les créateurs et les contributeurs d'un EPUB, l'auteur d'un PDF et
  les propriétés schema.org de la page.
- `TranslatorCredits` : les personnes que remercie `phil/translation-bundle`, en un groupe des crédits.
- `CreditsJson` : la forme rangée, stricte, chaque erreur avec sa place ; 16 Mio au plus.
- Les noms et les textes sont gardés dans la forme NFC d'Unicode : un accent saisi en un ou deux caractères fait un seul
  nom.
- `Terms` : les mots de la page en anglais et en français ; une autre langue se construit avec les siens.
