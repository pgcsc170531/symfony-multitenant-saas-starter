---
title: Bénéfice et perte
route: pnl/pnl_graph_view, pnl, pnl/pnl_report
permission: pnl.view
summary: Ventes moins coût des marchandises moins dépenses — ce que le business a réellement gardé.
---

# Bénéfice et perte

Le rapport que lisent les propriétaires. Il répond à la seule question à laquelle le
rapport des ventes ne peut pas répondre : **avons-nous gagné de l'argent ?**

## Sa forme

```
Ventes                          (ce que les clients ont payé)
- Retours                       (marchandises revenues, et leur coût)
- Coût des marchandises vendues (ce que ces articles vous ont coûté)
= Bénéfice brut                 (appelé « Marge » à l'écran)
- Dépenses                      (loyer, salaires, carburant, ...)
= Bénéfice net
```

Chaque ligne est à l'écran : **Total général · Total des coûts · Taxe · Marge ·
Dépenses · Bénéfice net**. Un retour apparaît sur sa propre ligne avec des chiffres
négatifs, pour que les ventes et la marge du mois diminuent tous deux des marchandises
revenues.

## Lire les chiffres

| Chiffre | Signification | Erreur typique |
|---|---|---|
| **Ventes** | Chiffre d'affaires de la période, retours déjà déduits. | Le confondre avec l'argent du tiroir. |
| **Coût des marchandises** | Le prix d'achat de ce qui a été vendu — pas ce que vous avez acheté ce mois-ci. | Prendre les factures d'achat pour le coût. |
| **Bénéfice brut** | La marge commerciale. | Comparer des mois dont la composition diffère et en blâmer le logiciel. |
| **Dépenses** | Les coûts de fonctionnement saisis sur l'écran Dépenses. | Des dépenses manquantes font paraître le bénéfice meilleur qu'il n'est. |
| **Bénéfice net** | Le résultat final. | Le dépenser avant d'avoir remplacé le stock. |

## La vue graphique

Le graphique montre les mêmes chiffres dans le temps. Servez-vous-en pour les
tendances (les marges glissent-elles ?) et du tableau pour les chiffres exacts et les
exports.

## Ce qui peut le rendre faux

- Des ventes en dessous du coût — le système bloque les prix inférieurs au prix
  d'achat, mais un prix d'achat périmé reste possible.
- Des ajustements de stock passés en perte sans note : ils atterrissent dans le coût
  des marchandises.
- Un stock jamais compté : le chiffre du coût dérive et personne ne le remarque avant
  la clôture annuelle.
- Des dépenses saisies en retard, ou pas du tout.

## Erreurs fréquentes

- Prendre le **bénéfice net** pour de l'argent en banque : le stock acheté et non vendu
  est de l'argent qui est sorti, et ce n'est pas encore une dépense.
- Faire le Bénéfice et perte sur un point de vente alors que la boutique est
  multi-branches, puis comparer avec le solde bancaire de tout le business.

## Qui peut faire quoi

| Action | Permission |
|---|---|
| Voir le Bénéfice et perte | `pnl.view` |
| Voir la marge brute sur le tableau de bord | `dashboard.gross_margin` |

## Voir aussi

- [Rapport des ventes](help/sales-report)
- [Dépenses](help/expenses)
- [Lire les chiffres](help/read-the-numbers)
