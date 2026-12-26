---
title: Caisse
route: pos
permission: pos.use
summary: Vendre au comptoir — ajouter des articles, encaisser, mettre une facture en attente, imprimer le reçu.
---

# Caisse (point de vente)

Voici la caisse. Tout ce que vous vendez au comptoir part d'ici, et rien de ce
que vous faites sur cet écran n'atteint la comptabilité tant que vous n'avez pas
appuyé sur **Paiement → Valider** (ou **Mettre en attente** pour parquer la
facture).

## Avant de commencer

- Le bon **point de vente** doit être sélectionné. Si l'écran affiche *Choisir le
  point de vente*, prenez la branche où vous vous trouvez — le stock et les
  ventes sont enregistrés sur elle.
- Si le réseau tombe, la caisse continue de fonctionner hors ligne (voir
  *Travailler hors ligne* plus bas) ; les ventes sont mises en file sur l'appareil
  et envoyées dès que la connexion revient.

## Ajouter des articles

1. Scannez le code-barres, ou tapez un nom / un code dans **Rechercher un
   produit**.
2. Touchez la tuile du produit pour en mettre un au panier. Touchez encore pour un
   deuxième.
3. Changez la quantité avec **−** / **+**, ou tapez directement dans la case de
   quantité.
4. Retirez une ligne avec le **✕** de sa ligne.

> Un produit affiché **Qté : 0** est en rupture. Il peut encore être vendu si votre
> boutique l'autorise, mais le stock passera en négatif — dites-le au responsable.

## Prix et remise

- **Par article** sur une ligne du panier est le prix de vente. Le modifier
  ajuste cette ligne.
- **Montant remise / %** en bas accepte un montant, ou un pourcentage si vous
  tapez `5%`. La remise demande la permission *Appliquer une remise*.
- Vendre **en dessous du prix d'achat** est refusé. Si un prix est vraiment faux,
  le produit doit être corrigé dans **Produits**, pas forcé à la caisse.
- La même règle vaut pour tout le panier : une remise peut manger la marge, mais
  elle ne peut jamais faire passer la vente sous ce que les marchandises ont
  coûté. La caisse refuse le chiffre et indique la plus grosse remise que cette
  vente permet.

## Choisir le client

Le champ **Client** est en haut du panier. Cliquez-le : le nom qui s'y trouvait
s'efface, et vous pouvez taper un nom ou un numéro tout de suite ; la liste se
resserre à mesure que vous tapez et toucher la ligne facture ce client. Quitter
le champ sans rien choisir remet le nom précédent, et le **×** à droite revient
au client de passage.

La caisse **s'ouvre sur Client de passage** et y revient après chaque vente
terminée. C'est voulu : la plupart des ventes au comptoir vont à un visage, pas à
une fiche, et un nom resté dans le champ depuis la vente précédente est la façon
dont une facture atterrit sur le compte de quelqu'un d'autre. Changez-le quand
vous voulez — en choisissant un client ou avec **Ajouter un client** — et la vente
suivante repart du client de passage.

Laissez-le sur **Client de passage** pour une vente au comptant. Choisissez un
client quand :

- la vente va sur son compte (**Crédit client**), ou
- il paie avec un avoir qu'il a déjà chez vous.

**Ajouter un client** à côté du champ crée un nouveau client sans quitter la
caisse — le nouveau nom est sélectionné pour cette vente tout de suite.

Si le client est une **entreprise liée** (une entreprise liée à la vôtre par
Paramètres → Succursales), la vente est une vente d'approvisionnement : la terminer
crée un bon de commande dans les Bons de commande de l'acheteur. L'acheteur reçoit
le stock et choisit, à la réception, de payer maintenant ou de régler plus tard
depuis le grand livre de son fournisseur.

> **Les ventes au client de passage sont quand même enregistrées.** Chaque vente
> anonyme est portée au compte de passage de la boutique : elle apparaît dans
> **Clients → Historique** comme n'importe quel autre compte, et le reçu porte le
> nom.

**Le crédit exige un compte.** Le crédit client n'est pas proposé tant que le
champ dit *Client de passage*, et le demander est refusé avec une explication. Une
vente à crédit est une promesse de payer plus tard : elle ne peut aller qu'à un
client que vous pouvez relancer. Choisissez le client, ou ajoutez-le d'abord, puis
prenez la vente en **Crédit client**.

## Encaisser

Appuyez sur **Paiement**. La fenêtre affiche le total à payer, l'avoir disponible
et les modes de paiement que votre boutique a activés.

| Mode | Ce qui se passe |
|---|---|
| **Espèces** | Tapez l'argent reçu ; la monnaie s'affiche. |
| **Virement** | Enregistrez le montant arrivé sur le compte bancaire. |
| **Carte** | Enregistrez le montant payé par carte. |
| **Crédit client** | Le client **ne paie pas** maintenant — toute la vente va sur son compte, la fenêtre affiche **À crédit** et le bouton lit **Valider la vente à crédit**. Un avoir que le client détient déjà est utilisé d'abord, automatiquement. |
| **Acompte utilisé** | Payer avec le solde existant du client. Rien de nouveau n'entre ; le solde diminue. |

**Encaisser un acompte avant une vente à crédit.** Avec **Crédit client** choisi
et aucun avoir sur le compte, **Encaisser un acompte d'abord** enregistre le
panier, ouvre **Recevoir un paiement** avec le client choisi et le montant du
crédit déjà rempli. Enregistrez le paiement, imprimez son reçu, puis appuyez sur
**Continuer pour finaliser la vente** — la caisse revient avec le panier restauré,
la fenêtre ouverte sur Crédit client et l'avoir déjà appliqué ; la ligne **À
crédit** n'affiche que ce qui reste dû.

> **Surveillez le champ avoir.** Si *Utiliser l'avoir* contient déjà la totalité,
> la vente est payée entièrement par le solde du client. Ajouter des espèces
> par-dessus surpaie la facture et le bouton **Valider** reste inactif. Videz le
> champ avoir si le client paie en espèces.

Valider envoie la vente une seule fois — le bouton se verrouille pendant
l'enregistrement. Vous arrivez ensuite sur l'écran du reçu.

## Mettre une facture en attente (factures ouvertes)

Appuyez sur **Mettre en attente** pour parquer un panier : un client est retourné
chercher quelque chose, ou une table mange encore.

1. Choisissez le client (le client de passage convient), donnez un **numéro de
   facture** (le logiciel en propose un), ajoutez une description si cela aide.
2. **Valider** → le bon d'attente s'ouvre.

Une facture en attente n'est **pas une vente** : aucun stock ne sort, rien n'est
dû en comptabilité. Rappelez-la avec **Attente ouverte** dans la barre du haut →
touchez la facture → le panier revient exactement comme il était. La terminer
comme une vente clôt l'attente définitivement.

La fenêtre liste toutes les factures en attente **à cette caisse** au moment où
elle s'ouvre — elle n'attend pas le réseau, elle montre donc encore la liste sur
une liaison lente ou sur la page hors ligne. **Rechercher les factures ouvertes**
la filtre par numéro de facture, nom du client ou téléphone.

Les factures en attente sont par point de vente : un caissier d'une branche ne
peut pas tirer dans sa caisse la facture en attente d'une autre branche.

## Le reçu

Après une vente, vous arrivez sur l'écran du reçu :

| Bouton | Usage |
|---|---|
| **Imprimer un petit reçu** | Bon 80 mm pour le client. |
| **Imprimer en A4** | Facture pleine page, quand un client en demande une. |
| **Partager** | Envoie le reçu sur le téléphone du client. |
| **Retour au point de vente** | Client suivant. |

Une vente en espèces / virement / carte s'imprime comme un **Reçu de paiement** ;
une vente à crédit comme une **Facture de vente** ; une facture en attente comme
un **Bon de commande**. Même mise en page, trois documents différents — vérifiez
le titre avant de le remettre.

**Le bon d'acompte.** Les listes du grand livre (Liste des paiements reçus,
Acomptes du jour) ouvrent `/pos/deposit?id=<order>` pour une vente. Il imprime le
**dernier paiement** de la commande (mode, date, montant), le **solde du compte**
du client tel qu'il était figé sur cette vente, et une ligne à signer et à
tamponner — le papier qu'un client signe quand il paie une partie d'un crédit.
C'est la même vente, les mêmes chiffres ; il ne prend pas un nouveau paiement
(utilisez **Recevoir un paiement** pour cela).

## Travailler hors ligne

Si Internet tombe, la barre du haut affiche **Caisse hors ligne** et les ventes
sont stockées sur la caisse.

- La vente est quand même imprimée et remise au client.
- Elle est envoyée au serveur automatiquement dès que la connexion revient.
- La pastille passe en émeraude **NON SYNCHRONISÉ** avec un compteur pendant que
  la file s'envoie.
- **Le crédit, les avoirs, les cartes cadeaux et les factures ouvertes ont besoin
  du serveur** : ils sont donc refusés hors ligne avec une phrase qui dit pourquoi
  — prenez espèces, virement ou carte.
- Le stock et les chiffres du jour peuvent être en retard sur la caisse jusqu'à la
  synchronisation.

Voir [Vendre hors ligne (file de la caisse et appareils)](help/pos-offline) pour
la file, les importations, les conflits et la liste des appareils.

## Erreurs fréquentes

- **Vente sur le mauvais point de vente** — le stock et le rapport des ventes ne
  correspondront plus au comptage de la boutique. Vérifiez le point de vente avant
  le premier article.
- **Prendre du crédit client alors que le client a payé** — l'argent n'arrive
  jamais dans le tiroir et le client garde un solde qu'il n'a pas. Utilisez
  Espèces / Virement / Carte.
- **Encaisser en espèces alors qu'un avoir est appliqué** — voir la note plus
  haut ; la facture est surpayée.
- **Mettre en attente et dire au client que c'est payé** — une attente n'est pas
  une vente.
- **Modifier un prix au lieu d'une quantité** — un prix bas sur une ligne, c'est
  ainsi que la marge disparaît ; la modification est enregistrée à votre nom.

## Quand quelque chose va mal

Chaque refus dit ce qui s'est passé, si la vente a été enregistrée, et quoi faire
ensuite. Lisez-le avant d'appuyer de nouveau — un second Valider sur une vente
simplement lente crée un doublon.

| Message | Ce qu'il veut dire |
|---|---|
| **Enregistrée sur cette caisse** | La liaison était coupée : la vente est gardée sur l'appareil, le reçu est imprimé et la vente s'envoie seule au retour de la connexion. Vérifiez [Synchronisation en attente](help/pos-offline) en cas de doute. |
| **Le serveur est injoignable… rien n'a été enregistré** | La caisse n'a pas pu joindre le serveur *et* n'a pas pu garder la vente sur l'appareil (file désactivée, ou navigateur qui l'a bloquée). Ne remettez pas la marchandise deux fois ; attendez la connexion, puis appuyez de nouveau sur Paiement. |
| **Votre session a expiré** | Vous avez été déconnecté. Reconnectez-vous et refaites la vente — rien n'a été enregistré. |
| **Votre compte n'a pas le droit de faire cela** | Il manque une permission (remise, changement de prix, mise en attente). Demandez à un administrateur. |
| **Le serveur n'a pas pu terminer l'action** | Le serveur a rencontré une erreur. Rien n'a été enregistré. Réessayez une fois ; si cela se répète, dites au support l'heure à laquelle c'est arrivé. |

## Qui peut faire quoi

| Action | Permission |
|---|---|
| Utiliser la caisse | `pos.use` |
| Appliquer une remise | `pos.discount` |
| Changer le prix d'une ligne | `pos.price_adjust` |
| Mettre une facture en attente | `pos.hold` |
| Modifier ou supprimer une vente terminée | Super administrateur seulement (dans la liste des ventes) |

## Voir aussi

- [Caissier — une journée à la caisse](help/cashier-day-at-the-till)
- [Vendre hors ligne (file de la caisse et appareils)](help/pos-offline)
- [Recevoir un paiement](help/receive-payment) (prendre de l'argent contre le solde d'un client)
- [Bon de retour](help/return-order) (des marchandises qui reviennent)
- [Rapport des ventes](help/sales-report) (vérifier la recette du jour)
