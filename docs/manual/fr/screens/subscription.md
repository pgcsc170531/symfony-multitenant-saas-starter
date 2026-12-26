---
title: Abonnement et facturation
route: subscription, subscription/invoice, subscription/claim, subscription/pay, subscription/callback
summary: La facture de la boutique elle-même — votre formule, ce qui reste dû, comment payer, et comment prouver un virement.
---

# Abonnement et facturation

C'est la facture de la boutique, écrite pour le propriétaire, pas pour le personnel de la
plateforme. Elle montre la formule que vous avez, quand la période se termine, ce qui
reste dû, et les factures et reçus que vous avez reçus. C'est le seul écran de
l'application qui parle de l'argent que vous nous devez **à nous**, pas de celui que vos
clients vous doivent.

Seuls les rôles de niveau administrateur le voient. Les caissiers jamais.

## Ce qu'il y a sur l'écran

- **Votre formule** (premier onglet) — le nom de la formule, le prix par mois ou par an,
  **quand la période se termine** et le statut de l'accord. Une boutique sans formule
  affiche *Aucune formule active*. La formule et la période sont un seul onglet parce
  qu'elles répondent à une seule question.
- **Restant dû** (deuxième onglet) — ce que vous devez encore sur toutes les factures
  ouvertes, avec le montant sur l'onglet lui-même pour ne pas avoir à l'ouvrir pour voir
  le chiffre. Zéro s'affiche en vert.
- **Factures ouvertes** — chacune montre son numéro, son échéance, la période qu'elle paie
  et le solde, puis comment la payer : **Payer en ligne** quand la plateforme propose le
  paiement par carte, et les coordonnées bancaires avec le formulaire *J'ai payé*.
- **Ce que vous nous avez déclaré** — chaque réclamation soumise, avec la référence et où
  elle en est.

## Payer par virement

1. Ouvrez la facture avec **Voir** et servez-vous des coordonnées bancaires imprimées en
   bas.
2. Virez le montant, en utilisant le numéro de facture comme référence.
3. Revenez ici et appuyez sur **J'ai payé** sur cette facture.
4. Saisissez le montant payé et la référence bancaire ou le numéro du guichet. Joindre le
   bordereau (PDF ou photo) accélère les choses — c'est facultatif, la référence ne
   l'est pas.
5. Validez. La réclamation affiche *En attente de vérification* jusqu'à ce que nous la
   confirmions auprès de la banque.

Nous répondons à chaque réclamation : le statut devient **Confirmé** et la facture devient
*payée*, ou bien **Refusé** avec le motif dans un e-mail. Une réclamation ne bouge pas
l'argent à elle seule — c'est voulu.

## Payer en ligne

Quand la plateforme propose le paiement par carte, chaque facture ouverte affiche **Payer
en ligne** au-dessus des coordonnées bancaires. Vous êtes emmené sur la page de paiement
sécurisée du prestataire, et la facture n'est marquée payée qu'après que le prestataire a
confirmé le montant côté serveur. Si la page dit que le paiement en ligne n'est pas
disponible, utilisez les coordonnées bancaires.

Une réclamation que vous avez déjà soumise masque les deux options de paiement sur cette
facture jusqu'à sa réponse — c'est voulu, pour qu'une même facture ne puisse pas être
payée deux fois.

## Lire le document

La facture imprimée porte :

- le numéro de facture, la date d'émission et l'échéance ;
- qui est facturé (le nom et l'adresse de votre business) ;
- la période que le paiement couvre ;
- chaque ligne et son montant, la TVA quand elle s'applique, et le total ;
- ce qui a déjà été payé et le solde ;
- un **code de vérification** — le même code à chaque réimpression du document, pour que
  n'importe qui puisse le vérifier chez nous.

Un document payé est un **reçu** : il liste aussi chaque paiement avec son mode et sa
référence.

## Si la boutique passe en lecture seule

Quand une période se termine et que sa fenêtre de grâce est passée, le compte passe en
lecture seule : vous pouvez toujours vous connecter, lire, éditer des rapports et
imprimer, mais rien de nouveau ne peut être enregistré. Une invite centrée apparaît sur
chaque écran avec le motif et un bouton **Renouveler l'abonnement** qui vous ramène ici.
Soldez la facture ouverte (ou envoyez la réclamation) et l'accès revient automatiquement
une fois le paiement confirmé.

## Vous êtes prévenu sur le tableau de bord

Vous n'avez pas à vous rappeler que cet écran existe. Quand nous émettons une facture, le
**tableau de bord** affiche une carte en haut avec le numéro de facture, le montant et
l'échéance, et un seul bouton — *Vérifier et payer* — qui vous amène ici. Elle passe au
rouge quand la date est dépassée, et disparaît d'elle-même une fois la facture soldée.

Si votre période va se terminer et que rien n'est encore dû, la même carte le dit sur un
ton plus discret : nous établissons la facture suivante pour que vous y jetiez un œil,
rien n'est requis maintenant.

**Activer les alertes** demande à votre navigateur d'afficher ce message comme une
notification sur votre téléphone, pour que vous le voyiez sans ouvrir l'application. La
permission n'est demandée que quand vous appuyez sur le bouton. Activer les alertes ne
change ni ce que vous devez ni le moment.

## Questions fréquentes

- **Une facture est apparue que je n'avais pas vue.** Une facture n'existe pour vous
  qu'une fois *émise* — un renouvellement que nous préparons pour la période suivante
  reste invisible jusqu'à ce que quelqu'un de notre côté le révise et vous l'envoie. Au
  moment de l'envoi, elle apparaît ici et sur votre tableau de bord en même temps.
- **J'ai payé mais la facture dit encore émise.** Un virement ne devient un paiement que
  lorsqu'il est confirmé. Soumettez la réclamation avec la référence ; nous la
  rapprochons du relevé.
- **J'ai trop payé.** Le surplus est retenu sur la facture et affiché sur le document.
  Dites-le-nous et nous l'appliquerons à la période suivante.
- **J'ai besoin de la facture au nom de mon entreprise.** Mettez à jour *Paramètres →
  Profil de l'entreprise* ; les nouveaux documents utilisent le nouveau nom
  immédiatement. Une facture déjà émise garde le nom sous lequel elle a été émise.
