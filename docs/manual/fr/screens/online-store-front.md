---
title: Boutique en ligne (vitrine client)
route: shop, shop/home, shop/login, shop/order, shop/product, shop/my_orders, shop/unavailable
summary: Ce que vos clients voient quand la Boutique en ligne est activée — consulter le stock, ouvrir un produit, commander pour retrait ou livraison, et envoyer une preuve de paiement.
---

# Boutique en ligne (vitrine client)

Quand la **Boutique en ligne** est activée dans le *Profil de l'entreprise*, vos clients
ont leur propre page boutique. Elle montre ce qui est réellement en stock à votre point de
vente en ligne, leur permet de commander pour retrait ou livraison, et de vous envoyer une
preuve de paiement pour un virement.

La vitrine est une porte distincte de votre arrière-boutique : un client qui s'y connecte
**ne peut pas** voir vos ventes, vos clients ni vos paramètres.

## L'activer

Ouvrez **Profil de l'entreprise → Boutique en ligne** :

| Champ | Ce qu'il fait |
|---|---|
| **Activer la boutique en ligne** | Affiche la vitrine à `/shop`. Désactivé : la page dit que la boutique est fermée. |
| **Point de vente en ligne** | Quel point de vente honore les commandes en ligne — le stock affiché est celui de ce point de vente. Vide : le premier point de vente actif. |
| **Frais de livraison** | Ajoutés à une commande en **livraison**. |
| **Livraison offerte à partir de** | Une livraison dont le sous-total des marchandises atteint ce chiffre n'a pas de frais de livraison. 0 désactive la règle. |
| **Seuil de stock faible** | À cette quantité ou en dessous, un produit affiche « Il en reste peu ». |
| **Politique de stock au paiement** | **Bloquer** refuse une commande qui demande plus que le stock ; **autoriser** prend la commande et marque la ligne pour que vous la vérifiiez. |
| **Afficher les images des produits** | Désactivé : un panier de remplacement est affiché à la place des photos. **Activé par défaut.** |
| **Comptes clients instantanés** | Activé : un nouveau client est actif dès qu'il tape son nom et peut commander tout de suite. Désactivé : les demandes attendent votre accord (voir ci-dessous). **Activé par défaut.** |
| **Afficher les prix aux visiteurs** | Désactivé : les visiteurs voient le catalogue et les prix apparaissent une fois connectés. |
| **Remise vitrine (%)** | Déduite de chaque prix de la boutique en ligne et de la commande qu'elle écrit. 0 = aucune, 90 est le maximum. |
| **Page d'accueil** | Ce qu'affiche l'adresse de base de votre boutique : la vitrine, la connexion client, ou votre propre connexion. |
| **Prix client** | Détail, ou gros quand un produit a un prix de gros (un client donné peut être mis en gros dans l'admin boutique). |
| **Consignes de paiement** | Le numéro WhatsApp et les coordonnées bancaires affichés à un client qui paie par virement. |
| **Titre / message d'accueil** | Le titre et la phrase de la page de connexion client. Par défaut : le nom de votre entreprise. |

## Comment un client entre

**Comptes instantanés (par défaut).** Un écran, deux champs :

1. Le client appuie sur **Se connecter ou créer un compte**, tape son numéro de téléphone
   et continue.
2. Un numéro **nouveau** ne demande que son nom. Le compte est actif aussitôt, un **PIN
   à quatre chiffres est montré une seule fois** pour ses autres appareils, et il arrive
   dans la boutique déjà connecté.
3. Un numéro **connu** demande son PIN.

**Se souvenir de moi** est coché par défaut : l'appareil reste connecté, un client de
retour ne tape donc que le PIN (son téléphone est déjà rempli). Changer ou réinitialiser
un PIN déconnecte discrètement tous les appareils mémorisés.

**Approbation manuelle.** Désactivez *Comptes clients instantanés* dans le Profil de
l'entreprise quand vous voulez vérifier les gens vous-même :

1. Le client envoie une demande avec son nom et son téléphone.
2. Vous ouvrez **Boutique en ligne → Demandes d'accès**, reliez la demande à un client
   existant (ou laissez-la en créer un), et appuyez sur **Activer**. Le PIN est montré une
   fois — transmettez-le au client.
3. Le client se connecte avec ce PIN et se voit proposer un PIN à lui ; il peut remettre
   cela à plus tard avec **Pas maintenant** et commander quand même.

Cinq PIN faux pour le même téléphone en dix minutes bloquent les essais pendant dix
minutes. **Désactiver** l'accès d'un client l'empêche de se connecter ; son historique
reste.

## L'installer comme application

Un client sur téléphone peut garder la boutique sur l'écran d'accueil : la vitrine porte
son propre manifeste d'application web (`/shop/manifest.webmanifest`, nommé d'après
l'entreprise, coloré de son accent, limité à `/shop`) et un service worker
(`/shop/sw.js`).

- Les visiteurs qui peuvent l'installer voient une petite carte **Installer l'application
  de la boutique** au-dessus du catalogue — **Installer** ouvre la fenêtre du navigateur,
  et la carte se tait pendant sept jours après **Ignorer**. Sur iPhone, la carte explique
  plutôt *Partager → Sur l'écran d'accueil*.
- Ouverte depuis l'écran d'accueil, la boutique tourne sans la barre du navigateur. Sans
  connexion, le worker affiche une courte page *Vous êtes hors ligne* au lieu d'une
  erreur du navigateur.

## Mises à jour en direct et notifications

- La page de commande **se met à jour toute seule** — elle interroge le serveur toutes
  les quelques secondes (et immédiatement quand le client revient sur l'écran), ainsi
  *Paiement confirmé → Prête à être retirée → Retirée* s'enchaîne sans rechargement.
- Si le client a autorisé les notifications (la bande **Activer les notifications** en
  haut de la boutique le demande une fois), chaque changement d'étape est dessiné dans la
  barre de notifications du téléphone ; le toucher ouvre cette commande.
- La cloche de l'en-tête rafraîchit son compteur de non-lus de la même façon.

## Commander

- Le catalogue montre le stock du point de vente en ligne en cartes compactes : photo,
  nom, prix et un bouton **+** qui ajoute le produit directement au panier. Toucher la
  photo ou le nom ouvre la **page produit** — grande image, le prix et le stock, un
  sélecteur de quantité et **Ajouter au panier**, avec « plus comme ceci » de la même
  catégorie en dessous.
- Le **champ de recherche** reste en haut de la page pendant le défilement, pour trouver
  un produit par nom ou par code depuis n'importe où dans la liste. Les catégories sont
  dans le panneau au-dessus, en bandeau : faites-les glisser, touchez la flèche du bord,
  ou utilisez le chevron pour ouvrir la liste entière d'un coup.
- Le **panier** est un panneau coulissant : le bouton panier à côté de la recherche (ou
  la barre en bas du téléphone) l'ouvre par-dessus la page. Il montre une ligne par
  article (nom, quantité, total de la ligne, retirer), défile dans son propre panneau, et
  garde les commandes de retrait/livraison, de paiement et **Passer la commande** en bas.
  Une quantité ne peut pas dépasser le stock en rayon, et la mention de disponibilité
  reste discrète — « Il en reste peu » n'apparaît qu'à l'approche du seuil.
- Le **retrait** n'a besoin de rien de plus ; la **livraison** demande une adresse et une
  ville.
- **Payer au retrait / à la livraison** est le premier choix et marque la commande
  *non payée* ; le **virement bancaire** affiche vos coordonnées bancaires et la marque
  *en attente de confirmation*.
- Après **Passer la commande**, le client arrive sur la page de la commande : la
  référence, une pastille de statut colorée (ambre = en attente, émeraude = soldé, rouge =
  annulé), le trajet de *Commande passée* à *Retirée* (un trajet vertical sur téléphone
  pour qu'aucun libellé ne soit coupé), les lignes et les totaux. Pour un virement, elle
  porte aussi le bouton **Envoyer la preuve de paiement sur WhatsApp** et une case d'envoi
  (JPG, PNG ou WEBP, jusqu'à 2 Mo). **Mes commandes** liste chaque commande passée par le
  client avec la même pastille.

## Solde créditeur et paiements

**Mon compte** (`/shop/account`, accessible depuis le menu du compte et depuis le solde
de l'accueil de la vitrine) est où un client qui achète à crédit voit sa position et la
solde.

- La carte sombre en haut est le **solde** : *Vous devez ce montant*, *Crédit que la
  boutique détient pour vous* ou *Vous êtes entièrement soldé*. C'est le même chiffre que
  la caisse affiche — soldes reportés, commandes à crédit et écritures du grand livre
  compris.
- Le formulaire de paiement s'ouvre **en premier**, pour qu'il n'y ait qu'une action sur
  la page : choisissez un onglet pour regarder autre chose et la carte de solde gagne un
  seul bouton **Payer maintenant** qui ramène le formulaire.
- Deux onglets le gardent court sur un téléphone :
  - **Paiements** — chaque paiement envoyé par le client et ce que vous en avez fait.
  - **Relevé** — les mouvements du compte : marchandises à crédit (+), paiements reçus
    (−).
- Le formulaire de paiement demande le montant (pré-rempli avec le solde), *virement
  bancaire* (vos coordonnées bancaires sont affichées) ou *espèces à la boutique*, et une
  note facultative.
- Envoyer un paiement **ne bouge pas le solde**. Cela met une demande en file, et la
  boutique confirme que l'argent est arrivé sur **Boutique en ligne → Acomptes** — cela
  écrit le crédit au grand livre client par le même entonnoir que le *Recevoir un
  paiement* de la caisse, produit un numéro de reçu (`RCP…`) et prévient le client. Un
  paiement qui n'est jamais arrivé est simplement refusé.

### Relevé de compte

**Rechercher par plage de dates** sur l'onglet Relevé ouvre `/shop/statement` : le
journal du client, du plus ancien au plus récent, avec le solde après chaque ligne — on
voit donc clairement ce que chaque paiement a retiré de ce qui était dû.

| Colonne | Ce qu'elle contient |
|---|---|
| **Date** | Quand le mouvement a été enregistré |
| **Description** | *Marchandises à crédit*, *Paiement reçu · Virement bancaire · RCP000154* |
| **Débit** | Ajouté au compte |
| **Crédit** | Payé sur le compte |
| **Solde** | Ce qui restait après cette ligne — le solde courant du compte, jamais relancé par le filtre |

- **De / À** resserrent la liste sur une période (chaque extrémité peut rester vide). La
  première ligne est le **solde d'ouverture** — tout ce qui précède *De* — et la dernière
  est le **solde de clôture**, avec les totaux de débit et de crédit de la période. Une
  période qui ne contient rien le dit.
- **Télécharger le relevé** enregistre les mêmes lignes dans un fichier `.csv` (la plage
  en vigueur est incluse), qui s'ouvre dans Excel ou Sheets. **Imprimer** donne une copie
  papier sans l'habillage de la vitrine.
- Les chiffres viennent du même journal que le relevé de l'arrière-boutique (Clients →
  relevé), les deux ne peuvent donc jamais se contredire.

## Ce que la boutique voit

La commande arrive dans **Boutique en ligne → Commandes** avec ses articles, son client
et son mode de retrait. **Paiements** garde les preuves de virement à confirmer ou
refuser ; **Livraison** affecte un livreur et marque la commande expédiée ou livrée. Le
client peut suivre chaque étape sur sa page de commande et reçoit une notification de la
cloche quand elle avance.

Rien n'est écrit dans les **ventes** ni dans le **stock** de votre Caisse avant que vous
confirmiez la commande dans l'admin boutique — une commande est une demande, pas une
vente.

## Voir aussi

- [Boutique en ligne (admin boutique)](help/online-store)
- [Boutique en ligne — Commandes](help/online-store-orders)
- [Boutique en ligne — Paiements](help/online-store-payments)
- [Boutique en ligne — Livraison](help/online-store-shipping)
- [Profil de l'entreprise](help/settings-business-profile)
