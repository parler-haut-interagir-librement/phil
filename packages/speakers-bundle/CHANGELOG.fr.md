<!-- phil-dev source-sha256=90c415c904616f7ce74d96c501b7291c445eeb4d824f71c425ac13e6cd9ddba8 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/speakers-bundle` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.1.1-alpha.

### Modifié

- Exige `phil/profiles-bundle` 0.5, sa dernière version de sécurité, dont les nouveaux profils cachent leur biographie,
  leurs pronoms et leurs liens tant que le membre ne les ouvre pas : `copyFromAccount()` copie seulement ce que le membre
  a rendu public.

## 0.1.0-alpha - 2026-12-29

### Ajouté

- `Speakers` : des présentateurs avec ou sans compte, un profil pour tous les événements, retrouvés par leur adresse
  ou leur compte ; `copyFromAccount()` par le port `MemberProfiles`, qui lit par défaut le profil public de
  `phil/profiles-bundle`.
- `SpeakerEvents` : les événements, les personnes invitées à chacun, une biographie pour un seul événement, et les
  disponibilités de chaque personne ; `remove()` retire un événement avec tout ce qu'il contient. Deux requêtes qui
  enregistrent le même événement au même instant : l'une est refusée, avec une phrase qui demande de recommencer, et
  rien n'est perdu.
- `Talks` : titres, présentateurs dans l'ordre, heure, salle, publication, et une note que seules lisent les personnes
  qui présentent dans une salle.
- `AvailabilityPlanner` : les moments où toutes les personnes d'une conférence sont disponibles, et les conférences à un
  moment qui ne convient pas à l'une d'elles.
- `SpeakerLinks` : un lien personnel par personne et par événement sur `phil/access-links`, envoyé par courriel ou remis
  à l'organisation.
- `SpeakerSpace` et sa page : la personne change son profil, ses disponibilités, ses conférences et ses diapositives,
  lit la rétroaction et les noms des inscrits, et leur écrit.
- Une page où une personne se fait renvoyer un lien qui ouvre encore, et qui répond la même chose que l'adresse soit
  connue ou non.
- `rate_limit` : les limites du formulaire de rétroaction et des demandes de lien, avec `symfony/rate-limiter`,
  toujours actives : 20 formulaires par personne en 10 minutes, 30 liens par réseau en une heure, 3 par adresse en un
  jour. Au-delà, la page répond `429 Too Many Requests` avec `Retry-After`.
- La recette Flex `recipe/0.1` : le bundle enregistré, configuré pour un seul serveur, ses routes sous `/speakers`, ses
  deux clés dans `.env`, et ce qui reste à faire dit à l'installation.
- `TalkSlides` : des diapositives par adresse ou par fichier — PDF, PowerPoint ou OpenDocument, reconnus à leur
  contenu, sans macros —, pour les présentateurs ou pour tous, gardées par le port `SlideStorage`.
- `Feedbacks` : une note et un commentaire par participant, anonymes sauf s'ils sont signés.
- `AttendeeMessages` : un message aux inscrits par Messenger, un courriel chacun, en nombre borné par conférence. Un
  message compte dès qu'un courriel a pu partir, et un courriel qui échoue ne retient pas les autres.
- `SpeakerPages` : la page publique d'une personne avec ses conférences de tous les événements, et les présentateurs
  d'un programme.
- `SpeakersPrivacy` : export et effacement avec `phil/privacy-bundle`.
- Des pages qui marchent sans JavaScript, en anglais et en français, dessinées avec les recettes de
  `phil/ux-kit-bundle`, et leurs routes dans `config/routes.php`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.
