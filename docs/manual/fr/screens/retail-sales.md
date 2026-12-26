---
title: Ventes au détail
route: reports/retail_sales
permission: reports.view
reviewed: 2026-12-13 01:40
summary: Ce qui s'est vendu au prix de détail dans une période, par produit et par catégorie.
---

# Ventes au détail

Ce qui est sorti de la boutique au prix **de détail** pendant la période, produit par
produit, la plus grande valeur d'abord.

## Ce qu'il affiche

| Colonne | Signification |
|---|---|
| **Produit** | Le produit et son code. |
| **Catégorie** | Sa catégorie, pour lire la composition d'un coup d'œil. |
| **Qté** | Unités vendues dans la période. |
| **Prix** | Le prix de détail actuel du produit. |
| **Montant total** | Quantité × prix de détail. |

Les trois chiffres au-dessus du tableau sont la valeur totale de la période, la quantité
totale et le nombre de produits vendus.

## Pourquoi ce rapport peut être vide

Il ne compte que les lignes que la boutique marque comme **lignes de détail** (la
catégorie de ligne du produit). Une installation qui vend tout dans une seule catégorie
n'a rien à séparer : le rapport est donc vide **par conception** — il n'est pas cassé.
Le volet stock de la même question est sur [Ventes par produit](help/sold-by-products).

## Filtres

**Date de début / Date de fin**, avec les raccourcis habituels. Un opérateur de branche
ne voit que les ventes de son point de vente.

## Export

**Exporter** télécharge le tableau avec une ligne de total — quantité et valeur — avec le
nom du business et la période en tête.

## Erreurs fréquentes

- Comparer le total ici avec le Rapport des ventes : celui-là compte toutes les ventes,
  celui-ci les lignes de détail valorisées au prix de détail *actuel*.
- Lire la valeur comme de l'argent reçu. Certaines de ces ventes sont à crédit, et
  d'autres ont été payées avec un acompte.

## Voir aussi

- [Ventes par produit](help/sold-by-products)
- [Rapport des ventes](help/sales-report)
