---
title: Rapports
route: reports, reports/sold_by_products, reports/daily_stock, reports/product_movement, reports/multi_branch_sales, reports/retail_sales
permission: reports.view
summary: Le menu des rapports — ce qui s'est vendu, ce qui a bougé, et le stock que vous devriez avoir.
---

# Rapports

Le menu des rapports regroupe les rapports opérationnels. Le rapport de l'argent
est le [Rapport des ventes](help/sales-report) ; ceux-ci répondent à d'autres
questions.

| Rapport | Question à laquelle il répond |
|---|---|
| **Ventes par produit** | Quels produits se sont vendus, en quelle quantité, pour quelle valeur. Affiche le stock **d'ouverture** et de **clôture**, la **Qté vendue**, la **Qté retournée** et la **Qté finale** nette des retours — le total de ce rapport correspond donc au Rapport des ventes après retours. |
| **Stock quotidien** | Le niveau de stock à une date donnée, par point de vente. |
| **Mouvement des produits** | Chaque mouvement d'un produit : vendu, reçu, retourné, ajusté. À utiliser quand le stock ne correspond pas au rayon. |
| **Rapport produit (Achats)** | Ce qui a été acheté, auprès de quel fournisseur, à quel coût. |
| **Rapport des retours** | Les marchandises revenues, et pourquoi. |
| **Multi-branches** | Les ventes par branche côte à côte, avec stock d'ouverture et de clôture. Une branche dont la base de données est injoignable est nommée, et non affichée silencieusement à zéro. |
| **Rapport quotidien** | Le résumé de fin de journée, imprimable et exportable. |

## Leur comportement

- Chaque rapport accepte une plage de dates avec des raccourcis.
- Là où un rapport propose **Exporter**, le fichier téléchargé contient les lignes que
  vous regardez.
- Un résultat vide indique la plage qu'il a interrogée — « aucun enregistrement » sans
  dates signifie presque toujours une mauvaise plage, pas une vente manquante.

## Le multi-branches en détail

Choisissez **Toutes les branches** ou une branche, une date de début et une date de
fin, puis **Obtenir le rapport**. L'écran répond en trois parties :

1. **Total des ventes · unités vendues · branches qui répondent** — le titre de la
   période.
2. **Branches** — une ligne par branche : stock d'ouverture, stock de clôture, unités
   vendues et valeur des ventes. Une branche sans vente lit **0**, pas un blanc. Une
   branche dont la base de données est injoignable est marquée *(Indisponible)* et
   nommée dans l'avertissement au-dessus du tableau.
3. **Détail par produit** — une ligne par produit et par branche : ouverture, clôture,
   quantité vendue, prix et total, avec le total général au pied.

*Ouverture* est le stock à la fin du jour précédant la période ; *clôture* est le stock
à la fin du dernier jour. Les deux sont calculés à rebours depuis le stock d'aujourd'hui,
ils incluent donc les ventes, achats et retours faits après cette date.

## Lire honnêtement les rapports de stock

| Symptôme | Cause probable |
|---|---|
| Stock inférieur au rayon | Vente non enregistrée, retour non comptabilisé, ou inventaire non appliqué. |
| Stock supérieur au rayon | Marchandise reçue mais non saisie, ou vente supprimée après le départ de la marchandise. |
| Un produit avec deux lignes de stock | Lignes d'inventaire en double pour le même produit/point de vente — un problème de données à corriger, pas un problème de comptage. |

[Mouvement des produits](help/reports) est le rapport qui tranche : il liste chaque
transaction derrière le chiffre actuel.

## Erreurs fréquentes

- Faire le rapport sur « Tous les points de vente » alors que vous vouliez une branche.
- Utiliser un rapport pour modifier des données — les rapports ne font que lire.
- Comparer un rapport de ventes d'une période avec un rapport de stock d'une autre
  période.

## Voir aussi

- [Rapport des ventes](help/sales-report)
- [Rapport quotidien](help/daily-report)
- [Bénéfice et perte](help/profit-and-loss)
