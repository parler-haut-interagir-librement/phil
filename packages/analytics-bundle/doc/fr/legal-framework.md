<!-- phil-dev source-sha256=34a5ab2b9814114af063afada7defe8a8aed62d078bc80471ae93b8fb1760d83 -->
# Cadre légal

Ce que sont les compteurs au regard du droit de la vie privée, et les deux choses qui restent à faire à l'application :
lire l'adresse du client par ses mandataires de confiance, et ne jamais publier un compteur que le masquage des petits
nombres n'a pas passé.

## Ce que garde le bundle

Un compteur par site, par jour UTC, par métrique et par valeur d'une dimension déclarée ([counters.md](counters.md)).
Aucun identifiant de compte, aucune adresse IP, aucun témoin, aucun identifiant d'appareil, et aucun visiteur unique. La
seule trace de l'adresse du client est l'empreinte sur laquelle se règle le limiteur de débit, sous un sel oublié à la
fin de sa période, gardée dans le cache du limiteur pour la fenêtre de son budget et jamais écrite à côté d'un compteur
([rate-limiting.md](rate-limiting.md)).

## Québec : les compteurs ne sont pas des renseignements anonymisés

L'article 23 de la *Loi sur la protection des renseignements personnels dans le secteur privé* (chapitre P-39.1) et le
*Règlement sur l'anonymisation des renseignements personnels* (chapitre A-2.1, r. 0.1) régissent le renseignement
personnel qu'une entreprise anonymise pour continuer à s'en servir une fois ses fins accomplies : fins établies
d'avance, personne compétente, analyse des risques de réidentification, réévaluations périodiques et registre.

Les compteurs n'en relèvent pas, parce que rien de personnel n'est recueilli pour les faire : le bundle agrège à la
collecte, à partir d'une requête qu'il ne garde pas, et aucun relevé de visiteur n'existe jamais pour être anonymisé. Il
n'y a aucun registre des anonymisations à tenir pour eux. Il en va de même sous le RGPD, où des statistiques agrégées qui
ne se rapportent à aucune personne identifiée ou identifiable ne sont pas des données personnelles.

Cette réponse vaut pour les compteurs tels que le bundle les écrit. Une dimension que l'application déclare avec des
valeurs qui nomment une personne — un compte, un numéro de commande, un texte libre — ferait un compteur sur cette
personne : gardez chaque dimension en liste fermée ([counters.md](counters.md)).

## Publier des compteurs

Sur un petit site, un compteur de un ou deux désigne la personne qu'il compte. `CounterStore::counts()` rend les
compteurs tels qu'ils sont stockés, **non masqués** : ce que montre un tableau de bord, un rapport, une vue partagée ou
un export passe d'abord par `SmallNumberSuppression` ([small-number-suppression.md](small-number-suppression.md)). Ne
publiez jamais la réponse brute de `counts()` ou de `monthlyCounts()`, dans une page, un jeu de données ouvertes ou un
fichier remis à un partenaire ; publiez ce que montre `SmallNumberSuppression`, à un seuil au-dessus du compte où une
valeur désigne une personne sur votre plus petit site.

## L'adresse du client

L'empreinte est calculée à partir de `Request::getClientIp()`, qui ne lit les en-têtes transférés que depuis les
mandataires déclarés sous `framework.trusted_proxies` et `trusted_headers`. Déclarez-y le répartiteur de charge ou le
CDN. Sans cela, tous les visiteurs partagent l'empreinte du mandataire et le budget du limiteur ; ne lisez jamais
l'adresse dans un en-tête `X-Forwarded-For` brut, dont la première entrée est ce que le client y a écrit.

Le sel est tiré chaque jour UTC par défaut (`ForgottenSalt`, [sels](../../../ip-anonymizer/doc/fr/salts.md)). Sa période
couvre les rotations de l'heure au mois des autres outils de mesure d'audience ; une période plus longue relie les
requêtes d'un client sur plus de temps, pour un limiteur qui n'a besoin que de sa fenêtre. Gardez le défaut.
