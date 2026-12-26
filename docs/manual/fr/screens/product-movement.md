---
title: Mouvement des produits
route: reports/product_movement
reviewed: 2026-12-13 02:10
summary: Ce qui est entré, ce qui est sorti, et ce que cela laisse en rayon.
---

# Mouvement des produits

La question de stock à laquelle ce rapport répond n'est pas « qu'avons-nous vendu » mais
**ce qui a bougé** : ce qui est entré par les achats, ce qui est sorti par la caisse, et
ce qui reste en rayon après les deux.

## Lire l'écran

Quatre chiffres en haut :

| Chiffre | Ce qu'il signifie |
|---|---|
| **Ventes sorties** | Unités vendues dans la période (le nombre en dessous est le nombre de lignes de vente). |
| **Stock entrant** | Unités reçues dans la période, avec la **quantité actuelle** en rayon à côté. |
| **Montant des ventes** | Ce que ces ventes valaient, avec le **montant du coût** des mêmes marchandises en dessous. |
| **Bénéfice brut** | Montant des ventes − montant du coût, avec le pourcentage de marge. |

En dessous, **Par produit** est le résumé : une ligne par produit avec le stock entrant,
les ventes sorties, la variation nette, la valeur des ventes et la marge. Un **Net**
négatif signifie que vous avez vendu plus de ce produit que vous n'en avez reçu dans la
période — en général parce que le stock était déjà en rayon, pas parce que quelque chose
cloche.

Plus bas, **Ventes sorties** et **Stock entrant** sont deux onglets. Le tableau
sélectionné occupe toute la largeur, garde ses en-têtes en place pendant le défilement
et porte ses propres totaux en bas. Ventes sorties liste chaque ligne vendue avec son
coût, sa valeur de vente et sa marge.

Sur un téléphone, ces trois onglets (**Par produit**, **Ventes sorties**, **Stock
entrant**) sont le seul chemin dans le rapport, car trois tableaux ne tiendront jamais
sur un petit écran.

## Filtrer

- **Produit** — tapez un code ou choisissez un produit dans la liste. C'est le code
  imprimé sur le paquet, donc un lecteur de codes-barres fonctionne ici.
- **Client** — les achats d'un seul client. *Tous les clients* comprend les ventes de
  passage, ce que vous voulez quand vous vérifiez un écart de stock.
- **Date de début / Date de fin** — les deux journées entières sont incluses. Les boutons
  de plage rapide (Aujourd'hui, 7 derniers jours, 30 derniers jours, Ce mois, Mois
  dernier) remplissent les deux champs et lancent le rapport en un clic.
- La période affichée est toujours imprimée sous le titre, pour qu'une capture d'écran ne
  puisse pas être prise pour une autre semaine.

## Exporter et imprimer

**Exporter** télécharge la partie que vous regardez en tableur — le résumé par produit,
les lignes de vente ou les lignes d'entrée de stock. Le classeur s'ouvre avec le nom de
votre business et la période, et les colonnes d'argent sont de vrais nombres, vous pouvez
donc les additionner dans Excel. L'export porte toujours **plus** de colonnes que
l'écran : le coût par ligne y est, alors que l'écran l'omet pour rester lisible.

**Imprimer** imprime la page telle qu'elle est, sans les filtres ni les boutons.

## Ce que ce rapport n'inclut pas

- **Les retours.** Un retour client est enregistré comme son propre type de commande, et
  ses lignes ne font pas partie des « ventes sorties ». Lisez le rapport des retours à
  côté de celui-ci quand un produit semble court.
- **Les transferts entre points de vente.** Ce sont les écrans de Stock qui les gèrent.

## Erreurs fréquentes

- Lire **Net** comme « bénéfice ». Le Net est une *quantité* ; le bénéfice est la colonne
  de marge.
- Comparer le stock entrant d'une période avec la quantité actuelle en rayon et attendre
  qu'elles correspondent. Le chiffre du rayon est ce qui existe **maintenant**, quelle
  que soit la période.
- Filtrer par client pour vérifier le stock. Les ventes à un client ne sont pas le
  mouvement de stock ; laissez le client sur *Tous les clients*.

## Voir aussi

- [Stock quotidien](help/daily-stock)
- [Clients](help/customers)
