---
title: Ventes par produit
route: reports/sold_by_products
permission: reports.view
reviewed: 2026-12-13 01:40
summary: Ce que chaque produit a vendu dans une période, ce qui est revenu, et ce que cela laisse en rayon.
---

# Ventes par produit

Le pont entre les ventes et le stock. Pour chaque produit qui a bougé dans la période :
ce qui était en rayon au début, ce qui s'est vendu, ce qui est revenu, et ce qui reste.

## Les quatre chiffres

| Chiffre | Signification |
|---|---|
| **Qté vendue** | Unités vendues dans la période, et combien de produits cela représente sur la liste. |
| **Retours** | Unités retournées, avec le net (**Solde**) en dessous. |
| **Montant total** | La quantité nette au prix de détail du produit. |
| **Total général** | La valeur des factures de la même période, et leur nombre. |

## Le tableau

| Colonne | Signification |
|---|---|
| **Ouverture** | Ce que le rayon contenait au début de la période. |
| **Qté vendue** | Unités vendues dans la période. |
| **Retour** | Unités revenues. |
| **Solde** | Vendu − retourné : ce qui a réellement quitté la boutique. |
| **Clôture** | Ce que le rayon contenait à la fin de la période. |
| **Prix unitaire** | Le prix de détail actuel du produit. |
| **Montant total** | Solde × prix unitaire. |

Les plus gros mouvements d'abord. Un produit avec un badge **Non vendu** est un produit
que vous avez demandé à voir alors que rien n'en a bougé.

### Pourquoi Ouverture et Clôture peuvent différer de l'Inventaire

C'est une **marche à rebours** : le stock d'aujourd'hui, plus ce qui s'est vendu depuis,
moins ce qui a été reçu depuis, moins ce qui est revenu. C'est la définition que la
boutique donne elle-même de « ce qui était en rayon ce soir-là » — et c'est pourquoi
**Clôture** n'est pas simplement la quantité d'aujourd'hui lorsque la période se termine
avant aujourd'hui.

> Si la boutique n'enregistre jamais d'achats contre un produit, la marche a moins de
> points d'appui et le chiffre de clôture dérive vers le stock d'aujourd'hui. Saisissez
> les quantités reçues sur les bons de commande et le rapport devient exact.

## Filtres

- **Point de vente** — tous ou un seul ; un opérateur de branche ne voit que le sien.
- **Vendu par** — les ventes d'un seul vendeur.
- **Date de début / Date de fin** — les deux journées entières.
- **Inclure les produits non vendus** — élargit la liste à tout ce qui est en stock.
  C'est ainsi que l'on trouve les invendus ; laissez-le décoché pour ne voir que ce qui
  a bougé.

## Export

**Exporter** télécharge le même tableau en tableur, avec une ligne de total. Les colonnes
d'argent sont de vrais nombres.

## Erreurs fréquentes

- Lire **Montant total** comme du bénéfice. C'est la *valeur* de détail des marchandises
  sorties ; ce qu'elles vous ont coûté est dans [Bénéfice et perte](help/pnl-report).
- Filtrer sur un vendeur et attendre que les chiffres de stock correspondent : les ventes
  sont filtrées, le rayon ne l'est pas.
- Attendre que **Clôture** égale l'écran Inventaire quand la période est ancienne.

## Voir aussi

- [Mouvement des produits](help/product-movement) — la même question, transaction par transaction.
- [Ventes au détail](help/retail-sales)
- [Stock quotidien](help/daily-stock)
