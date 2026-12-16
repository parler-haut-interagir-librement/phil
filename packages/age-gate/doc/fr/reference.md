<!-- phil-dev source-sha256=0f896875bcf33d4f06299079f380a559131b42d1468dd7f0035eabfc14da960f -->
<!-- phil-dev source-sha256=0 -->
# Référence

Chaque type public du paquet, avec son rôle.

| Type | Rôle |
|---|---|
| `AgeBracket` | Une tranche d'âge en années entières, la borne haute ouverte pour la dernière tranche, et sa clé. |
| `AgeBrackets` | Les tranches qu'un site offre, contiguës depuis 0 an, coupées à ses seuils. |
| `AgeGate` | L'âge minimal d'un contenu ou d'une annonce, et sa décision sur un signal. |
| `AgeDecision` | Permis, refusé, un signal requis, ou indéterminé. |
| `AgeSignal` | Une tranche, la méthode qui l'a obtenue et le moment, sans date de naissance. |
| `AssuranceMethod` | Déclaration, inférence, estimation ou vérification, d'après ISO/IEC 27566-1, ordonnées. |
| `AgeDeclarations` | Le signal du visiteur pour la visite : la première réponse tient, une méthode plus forte la remplace. |
| `AgeSignalStore` | Le port derrière lequel le signal est gardé pour la visite. |
| `InMemoryAgeSignalStore` | Un stockage qui vit autant que l'objet, pour les tests. |
| `Exception\AgeGateException` | Toute exception que la bibliothèque lève. |
| `Exception\InvalidAgeBracket` | Des tranches ou une barrière mal configurées. |
| `Exception\InvalidAgeSignal` | Une réponse non offerte, ou un signal stocké illisible. |
