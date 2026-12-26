---
title: Inventaire physique
route: stock_take, stock_take/view_report
permission: inventory.stock_take
summary: Comptez ce qui est en rayon et laissez le système enregistrer l'écart.
---

# Inventaire physique

Compter la boutique. Le système compare votre comptage avec ce qu'il croit que vous
avez, et l'écart est écrit comme un mouvement — pas caché.

## Les trois étapes

1. **Commencer un nouveau comptage** — choisissez le point de vente. Le système prend
   un instantané de la quantité attendue pour chaque produit.
2. **Compter** — tapez la quantité réellement trouvée. Enregistrez au fur et à mesure ;
   le comptage est conservé si vous quittez la page.
3. **Appliquer** — les écarts deviennent des ajustements de stock, avec le comptage
   comme motif. C'est seulement maintenant que le stock change vraiment.

> Tant que vous n'appuyez pas sur Appliquer, la boutique continue de vendre sur les
> anciens chiffres et rien n'est écrit.

## Bien le faire

| Pratique | Pourquoi |
|---|---|
| Comptez boutique fermée, ou au moins au calme | Les ventes pendant le comptage font mentir les chiffres |
| Comptez dans le même ordre à chaque fois | Plus rapide, et les rayons oubliés sautent aux yeux |
| Comptez tout, y compris l'arrière-boutique | Un comptage qui saute du stock vaut moins que pas de comptage |
| Appliquez une fois, puis vérifiez le rapport | Deux applications = deux ajustements |

## Lire le résultat

Le rapport liste chaque produit avec l'attendu, le compté et l'écart :

- **écart négatif** — manquant : vol, casse, une vente non enregistrée.
- **écart positif** — trouvé : marchandise reçue mais jamais saisie, ou une vente
  supprimée après que la marchandise est partie.

Les gros écarts sont une question de gestion, pas de saisie.

## Erreurs fréquentes

- Compter seulement le rayon et oublier le stock de la réserve.
- Commencer un comptage et ne jamais l'appliquer — le comptage n'est alors qu'une note.
- Appliquer un comptage deux fois parce que le premier « semblait lent ».
- Compter sur un autre point de vente que celui où vous vous tenez.

## Voir aussi

- [Inventaire](help/inventory)
- [Rapports](help/reports)
