---
title: Produits
route: products/list_products, products, products/addproduct, products/editproduct
permission: products.view
summary: La liste des produits — prix, images, codes, et l'impression d'étiquettes et de codes-barres.
---

# Produits

Un produit = un nom, un jeu de prix, une unité. Il n'y a ni cartons, ni tailles, ni
variantes de couleur à configurer.

## La liste

Les colonnes sont modifiables en ligne : changez un prix et enregistrez la ligne.
Tout le reste passe par **Modifier**.

| Champ | Signification |
|---|---|
| **Code** | Le code-barres / code court. Peut être généré automatiquement. |
| **Nom** | Ce que le caissier recherche. |
| **Catégorie** | Sert au regroupement et aux rapports. |
| **Prix d'achat** | Ce que vous le payez — le prix plancher. Vendre en dessous est refusé à la caisse. |
| **Prix de gros** | Utilisé quand la caisse est en mode gros et pour les clients de gros. |
| **Prix de détail** | Le prix de vente normal. |
| **Quantité** | Stock en main pour le point de vente que vous regardez. |
| **Expiration** | Seulement si le suivi des dates de péremption est actif dans le profil de l'entreprise. |

## Ajouter un produit

1. **Ajouter un produit** → code (ou générer), nom, catégorie, unité.
2. Réglez le prix d'achat, de gros et de détail — les champs affichés dépendent du
   modèle de prix choisi dans le profil de l'entreprise.
3. Enregistrez, puis saisissez le stock d'ouverture par point de vente dans
   **Inventaire**.

> Un produit sans ligne de stock au point de vente ne peut pas y être vendu. Ajoutez
> du stock après l'avoir créé.

## Imprimer

| Bouton | Produit |
|---|---|
| **Imprimer code-barres** | Des étiquettes de code-barres pour un produit, avec le code sous les barres. |
| **Imprimer étiquette** | Étiquette de rayon / de produit avec le nom et le prix. |
| **Imprimer la liste de prix** | Une liste de prix pour les clients. |

## Supprimer

Supprimer un produit le retire de la liste. L'historique des ventes garde le nom sous
lequel il a été vendu, donc les anciens reçus restent justes. Préférez **désactiver**
un article que vous ne gardez plus au lieu de le supprimer.

## Erreurs fréquentes

- Deux produits avec le même code — la caisse en scanne un des deux, de façon
  imprévisible.
- Un prix de détail sous le prix d'achat : la caisse refusera la vente. Corrigez le
  prix.
- Renommer un produit pour changer un prix. Utilisez le champ du prix ; le nom part
  sur les reçus.
- Supprimer un produit qui a encore du stock : la ligne de stock devient orpheline.

## Qui peut faire quoi

| Action | Permission |
|---|---|
| Voir | `products.view` |
| Ajouter / Modifier / Supprimer | `products.add` / `products.edit` / `products.delete` |
| Catégories | `products.category` |

## Voir aussi

- [Catégories de produits](help/product-category)
- [Inventaire](help/inventory)
- [Ensembles (lots)](help/collection-sets)
