---
title: Inventaire
route: inventory/view, inventory, inventory/view_detail, inventory/searchInventory, inventory/exp_date
permission: inventory.view
summary: Le stock disponible par produit et par point de vente — et comment le corriger.
---

# Inventaire

Ce que vous avez, et où vous l'avez. Une ligne par produit et par point de vente.

## Lire la liste

| Colonne | Signification |
|---|---|
| Produit | Nom et code. |
| Point de vente | Quelle branche détient ce stock. |
| Quantité | Unités en main. |
| Stock faible | Signalé quand la quantité passe sous le seuil réglé dans le profil de l'entreprise. |
| Expiration | Seulement si le suivi des dates de péremption est actif. |

**Rechercher** filtre par nom ou code de produit. **Exporter** télécharge un
classeur d'inventaire : une ligne par produit et par point de vente avec la
quantité de ce point de vente, plus une ligne de total. Le classeur ignore le filtre
de l'écran — c'est toute la liste du stock, ce dont la boutique a besoin quand elle
rapproche les rayons.

## Stock qui expire

Quand la boutique enregistre des dates de péremption (Produits affiche un champ
**Date d'expiration**), la liste des produits renvoie aussi vers **Expire bientôt**
(`/inventory/exp_date`).

| Colonne | Signification |
|---|---|
| Code / nom du produit | Ce qui expire. |
| Quantité totale | Unités en main, tous points de vente confondus. |
| Coût total | Quantité × le prix d'achat du produit. |
| Date d'expiration | La date imprimée sur le lot. |
| Jours restants | Jours depuis aujourd'hui. **Expiré · 12** signifie que c'est dépassé depuis 12 jours. |

La fenêtre par défaut est **dans les 6 mois** et comprend toujours le stock déjà
expiré. Choisissez 1, 3, 6 ou 12 mois, et resserrez la liste par code ou nom de
produit. Les quatre chiffres en haut (produits, unités, valeur au coût, déjà expirés)
suivent le filtre.

Vendez ou retournez d'abord le stock qui expire — la liste est triée par date
d'expiration la plus proche, parce que c'est l'ordre dans lequel le rayon doit être
travaillé. Si les dates de péremption ne sont pas suivies, l'écran le dit et renvoie
vers Produits au lieu d'afficher un tableau vide.

## Corriger le stock

Le stock change tout seul quand vous vendez, recevez un bon de commande, prenez un
retour ou appliquez un inventaire physique. L'ajustement manuel est l'exception, pas
la routine.

Utilisez **Ajuster le stock** quand :

- des marchandises sont arrivées sans papier,
- une casse ou un vol a été constaté,
- un comptage a prouvé que le système se trompait d'un petit montant.

> Chaque ajustement manuel doit avoir une raison que vous pourrez redire le mois
> prochain. Si vous ne l'avez pas, il cache un problème plus gros — utilisez plutôt
> [Inventaire physique](help/stock-take).

## Stock négatif

Une quantité négative signifie que vous avez vendu plus que ce que le système croyait
détenir. Ce n'est pas bloqué, parce que la boutique doit continuer de vendre.
Corrigez la cause :

1. Vérifiez [Mouvement produit](help/reports) pour ce produit.
2. Cherchez un bon de commande reçu mais non saisi, ou un retour enregistré deux
   fois.
3. Si le rayon est d'accord avec le système, ajustez ; sinon, faites un inventaire
   physique.

## Lignes en double

Si un produit affiche deux lignes pour le même point de vente, c'est une faute de
données, pas quelque chose que vous avez créé. Signalez-le — les deux lignes doivent
être fusionnées, sinon les ventes et les ajustements continueront de se répartir
entre elles.

## Erreurs fréquentes

- Ajuster le stock chaque jour pour coller au rayon au lieu de chercher pourquoi il a
  dérivé.
- Ajouter du stock sur le mauvais point de vente : la branche qui en a besoin affiche
  toujours zéro.
- Modifier la quantité sur l'écran d'un **produit** en croyant que les deux points de
  vente ont changé — le stock est par point de vente.

## Voir aussi

- [Produits](help/products)
- [Inventaire physique](help/stock-take)
- [Bons de commande](help/purchase-order)
