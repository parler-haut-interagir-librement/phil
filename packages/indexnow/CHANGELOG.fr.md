<!-- phil-dev source-sha256=a1fef9691a80d1ce22d87a234b9681d33646de48ecba92625e9e5da1c00a9705 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/indexnow` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.1.0-alpha.

### Ajouté

- Composer refuse les versions qui ont une vulnérabilité connue par `config.policy`, à la place de
  `roave/security-advisories`, qui ne s'installe plus sur une version de PHP sous son plancher de sécurité.
- `IndexNow`, le service : `queue()` prend un `PagePublished` ou un `PageRetired` et met en file l'adresse canonique de
  la page quand elle peut être indexée, appartient à un site déclaré et que sa clé en répond ; `queueUrl()` met en
  file une adresse sans événement ; chaque adresse est en file une fois, 100 000 au plus.
- `flush()` : une requête par hôte et par tranche de 10 000 adresses ; ce que le point d'accès n'a pas pu prendre pour
  l'instant — 429, tout autre code, aucune réponse — reste en file pour le prochain envoi, ce qu'il a refusé est
  abandonné ; un envoi s'arrête devant un point d'accès injoignable ou qui demande d'attendre, et garde le reste ; chaque
  requête journalisée avec son hôte, son nombre d'adresses, son issue et son code, rien d'un
  visiteur.
- `keyFile()` : le corps du fichier de clé d'un site quand une requête le demande à son hôte et à son chemin.
- `Key` : 8 à 128 lettres, chiffres et traits d'union, le fichier à la racine ou à un emplacement nommé d'après la clé,
  qui ne répond alors que des adresses de son dossier ; `generate()` donne une clé de 32 chiffres hexadécimaux.
- `Site` : un hôte en minuscules et sa clé ; une clé par hôte.
- `Submission`, le corps que nomme le protocole : `host`, `key`, `keyLocation` quand le fichier n'est pas à la racine,
  `urlList`.
- `Outcome`, lu des codes d'état du protocole, avec `isTaken()` et `isRetryable()` ; `SubmissionResult`.
- `Contract\SubmissionSender` et `HttpSubmissionSender` : un POST du corps JSON en UTF-8 au point d'accès partagé ou à
  un autre en `https`, sans redirection, dix secondes au plus par défaut.
- `IndexNowListener`, qui met en file la page de chaque événement qu'il entend.
- La cible de fuzz `indexnow-submission` et le banc `IndexNowBench`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.
