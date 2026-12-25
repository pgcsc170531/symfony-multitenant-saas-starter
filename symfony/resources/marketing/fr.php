<?php


/**
 * Marketing homepage — French phrase book.
 *
 * Keys are the EXACT English text nodes rendered by
 * application/views/marketing/home.php (whitespace collapsed). The controller
 * translates text nodes and a handful of whole-value attributes, so a row that
 * is missing here simply stays in English: the page is never half-broken.
 *
 * `php tools/check_home_i18n.php` lists the phrases still untranslated — run it
 * after editing the homepage copy.
 *
 * Brand sentences carry the product name because the view joins them into one
 * text node (a sentence split around a <span> cannot be translated as a whole).
 */
return array(

    /* --- head ------------------------------------------------------- */
    'Salepoint — Point of sale, stock and customer credit for growing shops'
        => 'Salepoint — Caisse, stock et crédit clients pour les commerces qui grandissent',
    'Salepoint is the point-of-sale, stock and customer-credit system for growing shops. Sell at the counter, keep every carton and piece counted, and collect the credit you gave out — without the notebook.'
        => 'Salepoint est le système de caisse, de stock et de crédit clients des commerces qui grandissent. Vendez au comptoir, suivez chaque carton et chaque pièce, et récupérez le crédit accordé — sans le cahier.',

    /* --- navigation ------------------------------------------------- */
    'Skip to content' => 'Aller au contenu',
    'Features' => 'Fonctions',
    'How it works' => 'Comment ça marche',
    'Customer credit' => 'Crédit clients',
    'Your shop type' => 'Votre type de commerce',
    'Questions' => 'Questions',
    'Platform sign in' => 'Espace plateforme',
    'Start free trial' => 'Essai gratuit',
    'Menu' => 'Menu',
    'Open the live demo' => 'Ouvrir la démo',
    'Product' => 'Produit',
    'Shop types' => 'Types de commerce',
    'Get started' => 'Commencer',
    'Live demo' => 'Démo',
    'Book a demo' => 'Réserver une démo',
    'Contact' => 'Contact',
    'WhatsApp' => 'WhatsApp',
    'Kano, Nigeria' => 'Kano, Nigeria',

    /* --- hero ------------------------------------------------------- */
    'Point of sale · Stock · Customer credit' => 'Caisse · Stock · Crédit clients',
    'Run the whole shop from one screen —' => 'Pilotez toute la boutique depuis un seul écran —',
    'and know exactly who owes you.' => 'et sachez exactement qui vous doit.',
    'Salepoint is the counter, the store room and the credit book in one system. Sell at the till, keep every carton and piece counted, and collect what customers owe you — without hunting through a notebook.'
        => 'Salepoint réunit la caisse, la réserve et le cahier de crédit dans un seul système. Vendez au comptoir, tenez chaque carton et chaque pièce, et encaissez ce que les clients doivent — sans fouiller dans un cahier.',
    '14 days free, no card. Prefer to talk first?' => '14 jours gratuits, sans carte bancaire. Vous préférez d’abord en parler ?',
    'WhatsApp us' => 'Écrivez-nous sur WhatsApp',
    'Works on phone, tablet and laptop' => 'Fonctionne sur téléphone, tablette et ordinateur',
    'Keeps selling when the network drops' => 'Continue de vendre quand le réseau tombe',
    'Naira, VAT and multi-outlet ready' => 'Naira, TVA et multi-succursales prêts',
    'Your shop name, logo and prices' => 'Le nom, le logo et les prix de votre boutique',

    /* --- hero mock -------------------------------------------------- */
    'Counter 2 · Ada' => 'Comptoir 2 · Ada',
    'Current sale' => 'Vente en cours',
    'Cash' => 'Espèces',
    'Rice 5kg' => 'Riz 5 kg',
    'Cooking oil 1L' => 'Huile 1 L',
    'Sachet water' => 'Eau en sachet',
    'Total' => 'Total',
    'Take payment' => 'Encaisser',
    'Put on credit' => 'Mettre à crédit',
    'Today' => 'Aujourd’hui',
    '₦52,200 on credit' => '₦52 200 à crédit',
    'Customers owe' => 'Les clients doivent',
    '12 customers' => '12 clients',
    'Just now' => 'À l’instant',
    'Receipt printed · stock updated ✓' => 'Reçu imprimé · stock mis à jour ✓',

    /* --- proof strip ------------------------------------------------ */
    '200+ shops' => 'Plus de 200 commerces',
    'already run the daily counter on Salepoint' => 'tiennent déjà leur comptoir quotidien sur Salepoint',
    'Every outlet' => 'Chaque succursale',
    'one sign-in, stock and sales kept per branch' => 'une connexion, stock et ventes tenus par branche',
    '3 languages' => '3 langues',
    'English, French and Arabic — right to left included' => 'Anglais, français et arabe — avec l’écriture de droite à gauche',

    /* --- problem ---------------------------------------------------- */
    'The daily reality' => 'Le quotidien',
    'A busy shop loses money in the gaps between the counter, the store room and the notebook.'
        => 'Une boutique animée perd de l’argent dans les écarts entre le comptoir, la réserve et le cahier.',
    'None of it is a selling problem. It is a recording problem — three things that are always out of step by closing time.'
        => 'Ce n’est pas un problème de vente. C’est un problème de saisie — trois choses toujours décalées à la fermeture.',
    'Stock you cannot see' => 'Un stock que vous ne voyez pas',
    'Two cartons left or twenty? You count at midnight, and the shelf still disagrees with the paper.'
        => 'Il reste deux cartons ou vingt ? Vous comptez à minuit, et l’étagère contredit toujours le papier.',
    'Every sale moves stock as it is rung up, so the shelf and the system tell one story.'
        => 'Chaque vente bouge le stock au moment où elle est saisie : l’étagère et le système racontent la même histoire.',
    'Credit living in a notebook' => 'Un crédit qui vit dans un cahier',
    'A customer\'s balance depends on who served them, which page it went on, and whether the book came back that evening.'
        => 'Le solde d’un client dépend de qui l’a servi, de la page utilisée et du retour ou non du cahier le soir.',
    'One running balance per customer, printed on every receipt.'
        => 'Un solde courant par client, imprimé sur chaque reçu.',
    'A day you cannot explain' => 'Une journée inexplicable',
    'Takings counted, expenses guessed, and no way to say which counter or which product actually made money.'
        => 'Recettes comptées, dépenses estimées, et aucun moyen de dire quel comptoir ou quel produit a rapporté.',
    'Sales, purchases, expenses and profit — per outlet, per period.'
        => 'Ventes, achats, dépenses et bénéfice — par succursale, par période.',

    /* --- capability grid -------------------------------------------- */
    'One system, every job' => 'Un système, tous les métiers',
    'Everything the counter actually needs.' => 'Tout ce dont le comptoir a réellement besoin.',
    'Salepoint was built in real shops, one screen at a time — the till, the store room, the credit book, the supplier and the month-end question. Nothing here is a demo feature; each one is somebody\'s daily job.'
        => 'Salepoint a été construit dans de vraies boutiques, écran par écran — la caisse, la réserve, le cahier de crédit, le fournisseur et la question de fin de mois. Rien ici n’est une fonction de démonstration : chaque écran est le travail quotidien de quelqu’un.',
    'Also inside: return orders, gift cards, held bills, a supplier ledger, expense orders, restaurant running-cost sheets and an optional online storefront for your customers.'
        => 'Aussi inclus : retours, cartes cadeaux, tickets en attente, grand livre fournisseurs, ordres de dépense, fiches de coûts d’exploitation des restaurants et boutique en ligne optionnelle pour vos clients.',

    /* --- how it works ----------------------------------------------- */
    'From an empty screen to a closed day, in four moves.' => 'D’un écran vide à une journée clôturée, en quatre étapes.',
    'You do not need a consultant to start. Load your products, sell the first receipt, and the rest of the system fills itself in as you trade.'
        => 'Pas besoin de consultant pour démarrer. Chargez vos produits, vendez le premier reçu, et le reste se remplit au fil de votre activité.',
    'For the owner' => 'Pour le patron',
    'Profit per outlet, what is owed to you and what you owe — without phoning the shop to ask.'
        => 'Le bénéfice par succursale, ce qu’on vous doit et ce que vous devez — sans appeler la boutique.',
    'For the cashier' => 'Pour le caissier',
    'A fast till with the customer\'s name on the credit button, so the right person is charged.'
        => 'Une caisse rapide avec le nom du client sur le bouton crédit : la bonne personne est débitée.',
    'For the customer' => 'Pour le client',
    'A printed receipt that states the amount paid and the balance remaining, every time.'
        => 'Un reçu imprimé qui indique le montant payé et le solde restant, à chaque fois.',

    /* --- customer credit -------------------------------------------- */
    'The part most systems get wrong' => 'Le point que la plupart des systèmes ratent',
    'Credit is not a debt note. It is one balance, kept honestly.' => 'Le crédit n’est pas une reconnaissance de dette. C’est un solde, tenu honnêtement.',
    'Shops rarely lose money because they gave credit. They lose it because the record of it scattered — a page in a book, a note in a phone, a memory of who promised what. Salepoint keeps one ledger per customer: every credit sale adds to it, every payment reduces it, and the receipt says the rest out loud.'
        => 'Les boutiques perdent rarement de l’argent parce qu’elles ont fait crédit. Elles en perdent parce que la trace s’est dispersée — une page de cahier, une note dans un téléphone, un souvenir de qui a promis quoi. Salepoint tient un seul grand livre par client : chaque vente à crédit l’augmente, chaque paiement le réduit, et le reçu dit le reste à voix haute.',
    'One balance per customer.' => 'Un solde par client.',
    'Credit sales and repayments in a single running total, not a pile of invoices to reconcile.'
        => 'Ventes à crédit et remboursements dans un seul total courant, pas une pile de factures à rapprocher.',
    'A receipt that answers the question.' => 'Un reçu qui répond à la question.',
    'Amount paid now, and the outstanding balance underneath — printed, not remembered.'
        => 'Le montant payé maintenant, et le solde restant en dessous — imprimé, pas mémorisé.',
    'A statement you can hand over.' => 'Un relevé à remettre au client.',
    'Print a customer\'s full history the moment they ask for it.' => 'Imprimez l’historique complet d’un client dès qu’il le demande.',
    'Repayments today.' => 'Remboursements du jour.',
    'See who paid, who is still owing and who has gone quiet — before it becomes a loss.'
        => 'Voyez qui a payé, qui doit encore et qui ne dit plus rien — avant que ce ne soit une perte.',
    'See the ledger in the live demo' => 'Voir le grand livre dans la démo',

    /* --- receipt mock ----------------------------------------------- */
    'Demo Store' => 'Boutique démo',
    'Payment receipt' => 'Reçu de paiement',
    'Receipt no' => 'N° de reçu',
    'Date' => 'Date',
    'Received from' => 'Reçu de',
    'Method' => 'Mode',
    'Transfer' => 'Virement',
    'Received by' => 'Reçu par',
    'Amount paid' => 'Montant payé',
    'Account balance' => 'Solde du compte',
    'Still outstanding on this account' => 'Reste dû sur ce compte',
    'Thank you for your payment.' => 'Merci pour votre paiement.',
    'Print' => 'Imprimer',
    'Share' => 'Partager',

    /* --- multi outlet ----------------------------------------------- */
    'More than one shop' => 'Plus d’une boutique',
    'One sign-in. Every branch, kept apart.' => 'Une connexion. Chaque branche, séparée.',
    'Pick the outlet when you sign in and everything that follows belongs to it: the sales, the stock, the cash drawer, the credit book and the staff on duty. A branch that keeps its own books can be linked as its own business — its own database, products and staff — with stock transfers, supply from head office and one combined report for the owner.'
        => 'Choisissez la succursale à la connexion et tout ce qui suit lui appartient : les ventes, le stock, la caisse, le cahier de crédit et le personnel en service. Une branche qui tient ses propres comptes peut être liée comme sa propre entreprise — sa base de données, ses produits et son personnel — avec transferts de stock, approvisionnement depuis le siège et un rapport combiné pour le propriétaire.',
    'Stock moved per branch' => 'Stock géré par branche',
    'Separate cash and credit per outlet' => 'Espèces et crédit séparés par succursale',
    'Branch-level staff and roles' => 'Personnel et rôles par branche',
    'Branches linked as their own business' => 'Branches liées comme leur propre entreprise',
    'Stock transfers and supply from head office' => 'Transferts de stock et approvisionnement depuis le siège',
    'One combined report for the owner' => 'Un rapport combiné pour le propriétaire',
    'Choose an outlet' => 'Choisir une succursale',
    'Main shop' => 'Boutique principale',
    'Kano · 4 tills' => 'Kano · 4 caisses',
    'Market branch' => 'Succursale du marché',
    'Kano · 2 tills' => 'Kano · 2 caisses',
    'Warehouse' => 'Entrepôt',
    'Stock only · no till' => 'Stock seulement · pas de caisse',
    'Receiving' => 'Réception',
    'Today across all outlets:' => 'Aujourd’hui, toutes succursales :',
    'sold ·' => 'vendu ·',
    'on credit' => 'à crédit',

    /* --- shop types ------------------------------------------------- */
    'Set up for what you sell — not for what some other shop sells.'
        => 'Configuré pour ce que vous vendez — pas pour ce que vend une autre boutique.',
    'Choose your trade once, in Settings. It only changes what the screens show you: which price fields appear, which alerts matter, which reports open first. Your products and your records never change shape.'
        => 'Choisissez votre métier une fois, dans les Paramètres. Cela change seulement ce que les écrans affichent : quels champs de prix apparaissent, quelles alertes comptent, quels rapports s’ouvrent d’abord. Vos produits et vos données ne changent jamais de forme.',

    /* --- faq + close ------------------------------------------------ */
    'Before you ask' => 'Avant de demander',
    'Straight answers.' => 'Des réponses directes.',
    'Start with today’s sales' => 'Commencez par les ventes du jour',
    'Give your shop a counter you can actually trust.' => 'Donnez à votre boutique une caisse vraiment fiable.',
    'Tell us about your shop and we will set it up with you — products, prices and the first receipt — then you take it from there.'
        => 'Parlez-nous de votre boutique : nous la configurons avec vous — produits, prix et premier reçu — puis c’est à vous.',

    /* --- footer ----------------------------------------------------- */
    'Point of sale, stock and customer credit for growing shops.' => 'Caisse, stock et crédit clients pour les commerces qui grandissent.',
    'Salepoint.ng — made for shops that count.' => 'Salepoint.ng — fait pour les commerces qui comptent.',
    'Salepoint is the software. Your shop keeps its own name, logo and prices.'
        => 'Salepoint est le logiciel. Votre boutique garde son nom, son logo et ses prix.',

    '05 Dec 2026, 10:42 AM' => '05 déc. 2026, 10:42',
    'Barcodes & labels' => 'Codes-barres et étiquettes',
    'Branches' => 'Succursales',
    'Building materials' => 'Matériaux de construction',
    'Business name, logo, currency, tax and the colour you want to see every day. Add products with purchase, wholesale and retail prices.' => 'Nom, logo, devise, taxe et la couleur que vous voulez voir chaque jour. Ajoutez des produits avec prix d’achat, de gros et de détail.',
    'Business profile' => 'Profil de l’entreprise',
    'Can I use it on a phone?' => 'Puis-je l’utiliser sur un téléphone ?',
    'Can a cashier see my profit?' => 'Un caissier peut-il voir mon bénéfice ?',
    'Cashiers sell, managers approve, owners see margins. Each person gets the screen their job needs.' => 'Les caissiers vendent, les responsables valident, les patrons voient les marges. Chacun a l’écran que son travail exige.',
    'Choose the outlet when you sign in; sales, stock and staff stay with the branch they belong to.' => 'Choisissez la succursale à la connexion ; ventes, stock et personnel restent dans la branche à laquelle ils appartiennent.',
    'Close the day' => 'Clôturer la journée',
    'Collect what you are owed' => 'Récupérez ce qu’on vous doit',
    'Construction' => 'Construction',
    'Costs' => 'Coûts',
    'Counter selling' => 'Vente au comptoir',
    'Counter-first ordering and a daily running-cost sheet and report, so service never waits for a table plan.' => 'Commande au comptoir d’abord et fiche de coûts d’exploitation quotidienne avec son rapport, pour que le service n’attende jamais un plan de salle.',
    'Credit ledger' => 'Grand livre de crédit',
    'Credit sales and repayments in one running balance per customer, with a receipt that shows what is still owed.' => 'Ventes à crédit et remboursements dans un seul solde courant par client, avec un reçu qui montre ce qui reste dû.',
    'Customer credit ledger' => 'Grand livre de crédit clients',
    'Debit · credit' => 'Débit · crédit',
    'Do I have to price things differently?' => 'Dois-je changer ma façon de fixer les prix ?',
    'Does it stop working when the internet drops?' => 'Cela s’arrête-t-il quand Internet tombe ?',
    'Does it work in French and Arabic?' => 'Fonctionne-t-il en français et en arabe ?',
    'Every feature, unchanged — the default for a mixed shop.' => 'Toutes les fonctions, inchangées — le choix par défaut d’un commerce mixte.',
    'Every sale deducts stock. Stock take, low stock, out of stock and expiry alerts keep the store room honest.' => 'Chaque vente déduit le stock. Inventaire, stock faible, rupture et alertes de péremption gardent la réserve honnête.',
    'Expenses' => 'Dépenses',
    'Expiry and batch visibility, low-stock alerts and purchase returns brought forward.' => 'Visibilité des péremptions et des lots, alertes de stock faible et retours d’achat mis en avant.',
    'Fashion boutique' => 'Boutique de mode',
    'Flat product entry with barcodes and shelf labels — one item, one price.' => 'Saisie simple des produits avec codes-barres et étiquettes — un article, un prix.',
    'Food service' => 'Restauration',
    'General merchant' => 'Commerce général',
    'Health' => 'Santé',
    'Inventory' => 'Stock',
    'Is my shop’s data mixed with other shops?' => 'Les données de ma boutique sont-elles mélangées à celles d’autres ?',
    'Large-ticket selling with the same simple product entry.' => 'Vente de gros montants avec la même saisie simple des produits.',
    'Multi-outlet' => 'Multi-succursales',
    'No. Every business runs in its own database, under its own address, with its own staff accounts. Two shops on the platform never share a table.' => 'Non. Chaque entreprise tourne dans sa propre base, sous sa propre adresse, avec ses propres comptes. Deux boutiques de la plateforme ne partagent jamais une table.',
    'No. Purchase, wholesale and retail prices are separate fields. You decide which ones your screens show and which one the till starts from.' => 'Non. Prix d’achat, de gros et de détail sont des champs séparés. Vous décidez lesquels s’affichent et lequel la caisse utilise au départ.',
    'No. The counter keeps taking sales offline and sends them once the connection returns. If two devices changed the same record, the difference is shown to you for review instead of being silently overwritten.' => 'Non. Le comptoir continue d’encaisser hors ligne et envoie les ventes au retour de la connexion. Si deux appareils ont modifié le même enregistrement, l’écart vous est montré pour vérification au lieu d’être écrasé en silence.',
    'One monthly subscription per shop, agreed before you start; there are no per-sale charges. Every new shop starts with 14 days free — create it here and see for yourself, then tell us the plan size that fits.' => 'Un abonnement mensuel par boutique, convenu avant de commencer ; aucun frais par vente. Chaque nouvelle boutique démarre avec 14 jours gratuits — créez-la ici et voyez par vous-même, puis dites-nous la formule qui convient.',
    'Only if you give that role the permission. Cashiers get the till; owners get margins, expenses and profit. Roles are yours to define.' => 'Seulement si vous donnez cette autorisation au rôle. Les caissiers ont la caisse ; les patrons ont les marges, les dépenses et le bénéfice. Les rôles sont à vous de définir.',
    'Or call 0806 662 0283 — the same number on every printed receipt.' => 'Ou appelez le 0806 662 0283 — le même numéro sur chaque reçu imprimé.',
    'Permissions' => 'Autorisations',
    'Pharmacy' => 'Pharmacie',
    'Print barcodes, shelf price tags and the full price list straight from the product list, and give every product a photo.' => 'Imprimez codes-barres, étiquettes de rayon et la liste de prix complète directement depuis la liste des produits, et ajoutez une photo à chaque produit.',
    'Printing' => 'Impression',
    'Profit & loss' => 'Résultat',
    'Provisions · household' => 'Épicerie · maison',
    'Purchase orders' => 'Bons de commande',
    'Purchases & suppliers' => 'Achats et fournisseurs',
    'Raise a purchase order, receive it into stock, return what arrived damaged, and see what each supplier is owed.' => 'Établissez un bon de commande, réceptionnez-le en stock, retournez ce qui est arrivé abîmé et voyez ce que chaque fournisseur doit recevoir.',
    'Receive a payment from any customer and print a receipt that answers the only question that matters: how much is left?' => 'Encaissez un paiement d’un client et imprimez un reçu qui répond à la seule question qui compte : combien reste-t-il ?',
    'Rent, fuel, repairs, staff — recorded under your own categories, so “profit” means something.' => 'Loyer, carburant, réparations, personnel — enregistrés dans vos propres catégories, pour que « bénéfice » veuille dire quelque chose.',
    'Reports' => 'Rapports',
    'Restaurant & food' => 'Restaurant et alimentation',
    'Retail' => 'Détail',
    'Roles & staff' => 'Rôles et personnel',
    'Sale · hold · receipt' => 'Vente · attente · reçu',
    'Salepoint — Point of sale, stock and customer credit' => 'Salepoint — Caisse, stock et crédit clients',
    'Sales minus cost minus expenses, per outlet and per period, without opening a spreadsheet.' => 'Ventes moins coût moins dépenses, par succursale et par période, sans ouvrir de tableur.',
    'Sales, cash, credit, expenses and profit for the day — per outlet, per cashier — printed as a PDF on your letterhead with a QR code that verifies it, before you switch off the light.' => 'Ventes, espèces, crédit, dépenses et bénéfice du jour — par succursale, par caissier — imprimés en PDF sur votre en-tête avec un code QR qui le vérifie, avant d’éteindre la lumière.',
    'Scan or search, pick retail or wholesale, take the payment — or post the sale to the customer’s credit in one tap.' => 'Scannez ou cherchez, choisissez détail ou gros, encaissez — ou passez la vente au crédit du client en un geste.',
    'Search or scan a product, hold a bill, take cash or transfer — or send the whole sale to the customer’s credit.' => 'Cherchez ou scannez un produit, mettez un ticket en attente, encaissez espèces ou virement — ou envoyez toute la vente au crédit du client.',
    'Sell at the counter' => 'Vendez au comptoir',
    'Sell at the counter, keep stock honest and know exactly who owes you. Salepoint is the shop system for growing businesses.' => 'Vendez au comptoir, tenez un stock juste et sachez exactement qui vous doit. Salepoint est le système des commerces qui grandissent.',
    'Set up your shop' => 'Configurez votre boutique',
    'Stock that counts itself' => 'Un stock qui se compte tout seul',
    'The till' => 'Le comptoir',
    'Trade' => 'Commerce',
    'What does it cost?' => 'Combien ça coûte ?',
    'Wholesale & distribution' => 'Gros et distribution',
    'Wholesale price first, customer credit and supplier balances in front.' => 'Le prix de gros d’abord, crédit clients et soldes fournisseurs en tête.',
    'Yes — English, French and Arabic, with the Arabic screens laid out right to left. Amounts stay in the format you already use.' => 'Oui — anglais, français et arabe, avec les écrans arabes disposés de droite à gauche. Les montants gardent le format que vous utilisez déjà.',
    'Yes. It is a web app, so it runs in any modern browser on a phone, tablet or laptop — and it can be installed on the home screen so it opens like the rest of your apps.' => 'Oui. C’est une application web : elle tourne dans tout navigateur moderne sur téléphone, tablette ou ordinateur — et peut être installée sur l’écran d’accueil pour s’ouvrir comme vos autres applications.',
    'Branch network' => 'Réseau de branches',
    'Daily report' => 'Rapport journalier',
    'Notifications' => 'Notifications',
    'Linked branches' => 'Branches liées',
    'Link a branch as its own business — its own books, products and staff — then move stock between branches or supply it from head office.' => 'Liez une branche comme sa propre entreprise — ses comptes, produits et personnel — puis transférez du stock entre branches ou approvisionnez-la depuis le siège.',
    'A day you can verify' => 'Une journée vérifiable',
    'Close the day into a PDF on your letterhead. Every printed copy carries a signed QR code that opens a verification page.' => 'Clôturez la journée dans un PDF sur votre en-tête. Chaque copie imprimée porte un code QR signé qui ouvre une page de vérification.',
    'Alerts that find you' => 'Des alertes qui vous trouvent',
    'Low-stock, high-expense and end-of-day alerts land in a bell and a notification feed you can open from any screen.' => 'Les alertes de stock faible, de forte dépense et de fin de journée arrivent dans une cloche et un fil de notifications accessible depuis chaque écran.',
    'Can my branches keep their own books?' => 'Mes branches peuvent-elles tenir leurs propres comptes ?',
    'Yes. A branch can be its own business on the platform — its own database, products and staff — linked to head office for stock transfers and supply. The owner still gets one combined report.' => 'Oui. Une branche peut être sa propre entreprise sur la plateforme — sa base de données, ses produits et son personnel — liée au siège pour les transferts de stock et l’approvisionnement. Le propriétaire garde un rapport combiné.',

    /* --- 10 delivery agencies + /features ------------------------------- */
    'Delivery agencies' => 'Agences de livraison',
    'Every feature' => 'Toutes les fonctions',
    'Sign up a delivery agency' => 'Inscrire une agence de livraison',
    'Read every feature, screen by screen' => 'Lire toutes les fonctions, écran par écran',
    'For delivery agencies' => 'Pour les agences de livraison',
    'A delivery agency works from the same platform.' => 'Une agence de livraison travaille sur la même plateforme.',
    'A shop asks for a rider on an online order. Your agency sees it on its board, accepts it, sends a rider — and the shop’s order moves with yours: picked up, delivered.' => 'Une boutique demande un livreur pour une commande en ligne. Votre agence la voit sur son tableau, l’accepte, envoie un livreur — et la commande de la boutique avance avec la vôtre : enlevée, livrée.',
    'A live board of paid delivery orders in the cities you cover.' => 'Un tableau en direct des commandes de livraison payées dans les villes que vous couvrez.',
    'The customer’s address and phone only after you accept the job.' => 'L’adresse et le téléphone du client seulement après avoir accepté la course.',
    'Your own portal: riders, jobs and a monthly statement.' => 'Votre propre portail : livreurs, courses et un relevé mensuel.',
    'Papers and two shop endorsements first — signing up is not being approved.' => 'Les papiers et deux parrainages de boutiques d’abord — s’inscrire n’est pas être approuvé.',
    'What the agency portal does' => 'Ce que fait le portail de l’agence',
    'Your 14 days free begin the day two shops endorse you.' => 'Vos 14 jours gratuits commencent le jour où deux boutiques vous parrainent.',
    'Delivery board' => 'Tableau des livraisons',
    'Cash on delivery' => 'Paiement à la livraison',
    'Delivered' => 'Livré',
    'Salepoint — every feature, and the 14-day trial' => 'Salepoint — toutes les fonctions et l’essai de 14 jours',
    'Everything the software does, on one page.' => 'Tout ce que le logiciel fait, sur une seule page.',
    'The shop on one side, the online store on the other, and the delivery agency that carries the parcel in between. Nothing here is a demo feature; each one is somebody’s daily job.' => 'La boutique d’un côté, la boutique en ligne de l’autre, et l’agence de livraison qui porte le colis entre les deux. Rien ici n’est une fonction de démonstration ; chacune est le travail quotidien de quelqu’un.',
    'Start a shop — 14 days free' => 'Ouvrir une boutique — 14 jours gratuits',
    'The shop' => 'La boutique',
    'The counter, the store room and the credit book.' => 'Le comptoir, la réserve et le cahier de crédit.',
    'The online store' => 'La boutique en ligne',
    'Switched on when you want it, from the same stock.' => 'Activée quand vous voulez, sur le même stock.',
    'Your customers shop from a link, you confirm the order like any other sale, and the till, the stock and the credit book stay in step.' => 'Vos clients achètent depuis un lien, vous confirmez la commande comme n’importe quelle vente, et la caisse, le stock et le cahier de crédit restent d’accord.',
    'Online store' => 'Boutique en ligne',
    'A shopfront on your own link' => 'Une vitrine sur votre propre lien',
    'Your products, prices and photos on a page customers can open from any phone — with the same stock the counter sells from.' => 'Vos produits, prix et photos sur une page que vos clients ouvrent depuis n’importe quel téléphone — avec le stock que vend le comptoir.',
    'Store admin' => 'Administration boutique',
    'An order becomes a sale only when you confirm it' => 'Une commande ne devient une vente que lorsque vous la confirmez',
    'Nothing touches stock or the books until you accept the order, so a cancelled basket never becomes a sale.' => 'Rien ne touche le stock ni les comptes avant que vous acceptiez la commande : un panier annulé ne devient jamais une vente.',
    'Storefront' => 'Vitrine',
    'Customer accounts with a PIN' => 'Des comptes clients avec un code PIN',
    'Customers sign in to follow their orders and see what they owe, on the price list you set for them.' => 'Les clients se connectent pour suivre leurs commandes et voir ce qu’ils doivent, sur la liste de prix que vous leur fixez.',
    'Payments' => 'Paiements',
    'Payments and deposits you approve' => 'Des paiements et des dépôts que vous approuvez',
    'A transfer proof or a deposit arrives for your confirmation — it is never written into your books by itself.' => 'Une preuve de virement ou un dépôt arrive pour votre confirmation — il n’est jamais écrit dans vos comptes tout seul.',
    'Fulfilment' => 'Expédition',
    'Delivery, your way' => 'La livraison, à votre façon',
    'Hand it to your own shipper, or put it on a delivery agency’s board and follow it to the door.' => 'Confiez-le à votre propre livreur, ou mettez-le sur le tableau d’une agence de livraison et suivez-le jusqu’à la porte.',
    'Agency' => 'Agence',
    'Its own portal' => 'Son propre portail',
    'A separate sign-in and database for the agency — no till, no stock, no ledger of yours.' => 'Une connexion et une base de données à part pour l’agence — pas de caisse, pas de stock, pas de cahier de crédit chez vous.',
    'Board' => 'Tableau',
    'A delivery board' => 'Un tableau de livraisons',
    'Paid delivery orders from the shops in the cities you cover, with the fee and the quarter.' => 'Des commandes de livraison payées des boutiques des villes que vous couvrez, avec les frais et le quartier.',
    'Jobs' => 'Courses',
    'Accept, dispatch, deliver' => 'Accepter, envoyer, livrer',
    'Claim a job, assign one of your riders, and push picked up / delivered back to the shop.' => 'Prenez une course, assignez-la à un de vos livreurs, et renvoyez « enlevé » / « livré » à la boutique.',
    'Privacy' => 'Vie privée',
    'Customer details after acceptance' => 'Les coordonnées du client après acceptation',
    'The address and phone are fetched from the shop only once the job is yours.' => 'L’adresse et le téléphone ne sont récupérés auprès de la boutique qu’une fois la course à vous.',
    'Statement' => 'Relevé',
    'A monthly statement' => 'Un relevé mensuel',
    'Delivered jobs and the delivery fees your riders handled, month by month.' => 'Les courses livrées et les frais de livraison manipulés par vos livreurs, mois par mois.',
    'Verification' => 'Vérification',
    'A trust gate, not a formality' => 'Un contrôle de confiance, pas une formalité',
    'Agency documents accepted by the platform and two endorsements from two shops before the first job.' => 'Les documents de l’agence acceptés par la plateforme et deux parrainages de deux boutiques avant la première course.',
    'An agency lives on the platform’s own address — there is no domain to buy or point.' => 'Une agence vit sur l’adresse de la plateforme — il n’y a pas de domaine à acheter ni à pointer.',
    'The trial' => 'L’essai',
    '14 days free — and for an agency, those 14 days start after endorsement.' => '14 jours gratuits — et pour une agence, ces 14 jours commencent après le parrainage.',
    '14 days free for a shop' => '14 jours gratuits pour une boutique',
    'From the day the shop is created: every feature, no card, no per-sale charge.' => 'Du jour de la création de la boutique : toutes les fonctions, sans carte, sans commission par vente.',
    '14 days free for a delivery agency — after endorsement' => '14 jours gratuits pour une agence de livraison — après le parrainage',
    'The agency’s trial starts the day two different shops have endorsed it and the platform has accepted its papers. Signing up is not being approved.' => 'L’essai de l’agence commence le jour où deux boutiques différentes l’ont parrainée et où la plateforme a accepté ses papiers. S’inscrire n’est pas être approuvé.',
    'One subscription, agreed first' => 'Un abonnement, convenu d’abord',
    'A shop pays a monthly subscription agreed before it starts; an agency pays its own plan. Nothing is charged per sale.' => 'Une boutique paie un abonnement mensuel convenu avant de commencer ; une agence paie sa propre offre. Rien n’est facturé par vente.',
    'Nothing is deleted when it lapses' => 'Rien n’est supprimé quand il s’arrête',
    'If a subscription is not paid the screens turn read-only: your products, sales and records stay exactly where they are.' => 'Si un abonnement n’est pas payé, les écrans passent en lecture seule : vos produits, ventes et registres restent exactement où ils sont.',
    'See the delivery agency' => 'Voir l’agence de livraison',
    'Every Salepoint feature on one page: the till, stock, customer credit, expenses, the online store and the delivery agency portal — with the 14-day free trial rule.' => 'Toutes les fonctions de Salepoint sur une page : la caisse, le stock, le crédit clients, les dépenses, la boutique en ligne et le portail de l’agence de livraison — avec la règle de l’essai de 14 jours.',
    'Salepoint — every feature' => 'Salepoint — toutes les fonctions',
    'The till, stock, the credit ledger, the online store and the delivery agency portal: every feature, and how the 14 days free work.' => 'La caisse, le stock, le cahier de crédit, la boutique en ligne et le portail de l’agence de livraison : toutes les fonctions, et le fonctionnement des 14 jours gratuits.',
    'Rider assigned' => 'Livreur assigné',
    'Each agency sets its own delivery price — the board shows the job, not a fee we picked.' => 'Chaque agence fixe son propre prix de livraison — le tableau montre la course, pas un tarif choisi par nous.',
);
