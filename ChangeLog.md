# ChangeLog

## Non publié

- Droits : DoliCal décide en un seul endroit ce qu'une personne voit d'un agenda et ce qu'elle peut y planifier ou
  supprimer (`lib/dolical_access.lib.php`), au lieu de lire les droits Agenda à chaque écran. Rien ne change pour
  l'utilisateur : ce sont toujours les droits « ses événements » et « les événements des autres ». Première étape du
  partage des agendas (#197).
- Partage des agendas : une page « Partage des agendas » (menu DoliCal, nouveau droit « Régler les partages des
  agendas », donné d'office à l'administrateur) règle qui voit l'agenda de qui, sans le droit Agenda « lire les
  événements des autres ». Trois niveaux : « Disponibilités » (les créneaux pris, affichés « Occupé » comme un
  événement privé : ni titre, ni lieu, ni type, ni tiers, ni participants, et l'événement ne s'ouvre pas), « Détail »
  (les événements en entier) et « Planifier » (voir plus bas). L'écran d'une équipe, choisie parmi les groupes, règle
  les membres entre eux, les responsables et les planificateurs (personnes ou groupes, « Planifier » par défaut) ;
  « Autres partages » donne l'agenda d'une personne, d'un groupe ou d'un agenda d'équipe à une personne ou à un groupe.
  Un partage à un groupe suit ses membres du moment. La recherche et les filtres (type, tiers, projet) ne trouvent pas
  ce qu'un créneau « Occupé » cache. Les téléphones et les écrans de l'agenda de Dolibarr suivent plus bas. Qui a le
  droit « Régler les partages des agendas » peut se donner « Planifier » sur tous les agendas, donc créer, modifier et
  supprimer tout événement non privé dans DoliCal. Sans aucun partage, DoliCal répond comme avant. Nouvelle table,
  nouveau droit, nouveau menu : **réactiver le module** après la mise à jour (#197).
- Partage des agendas : chacun ouvre son propre agenda, par la page « Partager mon agenda » (menu DoliCal, droits
  « Consulter DoliCal » et Agenda « lire ses événements »). Il y ajoute des personnes ou des groupes, en
  « Disponibilités » ou en « Détail », et voit, sans pouvoir les retirer, les partages de l'administration qui couvrent
  son agenda. Le niveau retenu est le plus haut ; un partage personnel ne peut rien abaisser et ne donne jamais le droit
  de planifier : seule l'administration donne « Planifier ». La page « Partage des agendas » de l'administration liste à
  part les agendas ouverts par chacun, et peut les retirer. Nouveau menu : **réactiver le module** après la mise à jour
  (#197).
- Partage des agendas : le niveau « Planifier », donné par l'administration (écran des équipes et « Autres partages »).
  Il comprend le détail, et permet de créer, modifier, déplacer et supprimer les événements organisés dans l'agenda
  partagé (celui de la personne, ou un agenda d'équipe), de les glisser d'une colonne à l'autre quand on planifie dans
  les deux, d'y placer des interventions et d'y importer un fichier. Il faut en plus les droits Agenda sur ses propres
  événements (créer et modifier, supprimer) : un partage ne les donne pas. Le formulaire d'un rendez-vous ne propose
  alors comme agenda que le sien et ceux où l'on planifie. Un événement privé d'autrui reste intouchable ; l'auteur d'un
  rendez-vous garde la main dessus ; sur son propre agenda, seuls les droits Agenda comptent. Les téléphones suivent plus bas
  (#197). Le libellé du droit « Régler les partages des agendas » change :
  **réactiver le module** pour le voir.
- Partage des agendas : un partage peut être limité à un type d'événement. Un choix « Type d'événement » (par défaut
  « Tous les types ») sur chaque écran qui pose un partage : les trois rôles d'une équipe (les membres peuvent avoir une
  ligne par type), « Autres partages » et « Partager mon agenda ». Le niveau d'une ligne ne vaut que pour les événements
  de son type, les lignes se combinent et le plus haut l'emporte : « Disponibilités, tous les types » avec « Détail,
  Intervention » donne les créneaux « Occupé » et les interventions en entier, qui s'ouvrent. Une ligne limitée à un type
  ne donne rien des autres événements. « Planifier » par type : on crée, modifie, déplace et supprime seulement les
  événements de ce type, et changer le type d'un événement demande de planifier l'ancien et le nouveau. L'événement
  privé reste « Occupé », et sans partage limité à un type rien ne
  change. Chez quelqu'un où l'on ne planifie que certains types, un événement d'un autre type est refusé avec un message
  au lieu de tomber dans son propre agenda, et le formulaire part d'un type planifiable. Sans l'option « types
  d'événement » de l'agenda de Dolibarr, les écrans ne proposent que « Tous les types » (les lignes par type déjà posées
  restent affichées, marquées sans effet, et retirables). Nouvelle colonne dans la table des partages : **réactiver le module** après la mise à jour (les partages
  déjà posés valent pour tous les types) (#197).
- Partage des agendas : les suppléants. Une personne remplacée a une ou plusieurs personnes ou groupes comme suppléants,
  pour une période (premier et dernier jour inclus, chacun facultatif) ou en permanence. Seule l'administration les
  désigne, dans la carte « Suppléants » de « Partage des agendas » (toute ligne se retire) ; chacun lit les siens, sans
  pouvoir les modifier, dans « Mes suppléants » de « Partager mon agenda », et y lit « Je remplace ». Pendant la période, le suppléant planifie l'agenda de
  la personne remplacée, voit ce qu'elle voit par ses partages (types compris) et par ses droits Agenda sur les autres
  (une seule entrée « tous les agendas », sans lister personne), dans DoliCal. Jamais plus que le niveau qu'elle a elle-même (qui commence par lire) : sans « créer/modifier
  ses événements » il lit seulement, sans « supprimer ses événements » il ne supprime pas ; ses propres droits Agenda
  restent nécessaires pour planifier. Pas de chaîne, rien sur son propre agenda, personne ne se remplace soi-même ; les
  événements privés restent « Occupé ». L'agenda remplacé est marqué « suppléance » dans la liste des agendas. Les
  téléphones les suivent aussi (voir plus bas). Supprimer une personne ou un groupe retire ses lignes. Sans ligne de suppléant,
  rien ne change. Nouvelle table : **réactiver le module** après la mise à jour (#197).
- Partage des agendas : les écrans de l'agenda de Dolibarr suivent les partages, en lecture seulement. Qui n'a pas le
  droit Agenda « lire les actions des autres » y voit en plus les événements qu'il voit en détail dans DoliCal
  (partages, rôles d'équipe, suppléances du jour, types compris) : la fiche d'un événement et son onglet Suivi, la
  liste, l'onglet « Événements » des tiers, contacts, projets et autres fiches (restreint aux tiers dont la personne est
  commerciale, sans « voir tous les tiers »), et les vues Mois, Semaine et Jour. Le nom d'un événement partagé y est un
  lien vers sa fiche, sauf pour un congé, un anniversaire ou un événement d'agenda externe. L'onglet « Fichiers joints »
  reste aux droits du cœur, le bloc des fichiers générés de la fiche est retiré pour un événement ouvert par un partage,
  et l'onglet « Ressources » reste refusé. DoliCal n'ouvre la fiche que s'il est le seul module à brancher la
  vérification d'accès de l'agenda (restrictedArea) : sinon la fiche reste aux droits du cœur, et le journal nomme les
  modules. Les vues par utilisateur et par type, les widgets, l'API, les exports ne changent pas. «
  Disponibilités » ne donne rien dans ces écrans, un événement privé d'autrui n'y apparaît jamais, et Modifier, Cloner
  et Supprimer restent aux droits de la personne. Sans partage ni suppléance, ces écrans répondent comme avant (#197).
- Partage des agendas : les téléphones synchronisés (CalDAV) suivent les partages et les suppléances.
  La page « Synchroniser mon téléphone » propose les agendas vus par un partage ou une suppléance, au moins en
  disponibilités, quel que soit le type (personnes et agendas d'équipe), chacun avec ce qu'il donne. Le téléphone reçoit
  chaque événement selon ce que l'agenda donne pour son type : en entier en « détail », en créneau « Occupé » (`CLASS:PRIVATE`, sans
  titre, lieu, description, participants, organisateur, rappel, visio ni lien) en « disponibilités » et pour un privé
  d'autrui, pas du tout pour un type que l'agenda ne donne pas ; un événement vu en détail par un agenda et en disponibilités par un autre est « Occupé » dans le second. Le créneau n'a ni date de création ou de modification ni Last-Modified : rien ne dit quand ce qu'il cache change. Un partage ou une suppléance retirés (ou sa période
  finie) retirent les événements au passage suivant, et le CTag change avec le niveau reçu. On écrit depuis le téléphone
  seulement là où l'on planifie, par agenda et par type, avec ses propres droits Agenda : un créneau « Occupé » ne
  s'écrit, ne se supprime ni ne se copie (403), un événement créé dans un agenda planifié pour d'autres types est refusé, et la
  participante qui supprime la réunion d'un autre de son propre agenda ne fait que la refuser. Les listes de rappels des
  collègues restent à qui lit tous les événements, et la liste d'un collègue n'est modifiable que si l'on planifie pour le type des rappels. Sans aucun partage ni suppléant, le serveur répond comme avant
  (#197).
- Messagerie : un mail qui propose un rendez-vous affiche ses dates au-dessus de son texte, avec « libre » ou « occupé ».
  Un clic sur une date cale le rendez-vous (sujet du mail, tiers, contact et documents reconnus, rappel par défaut),
  sans formulaire et sans écrire à personne. La ligne propose ensuite « Confirmer par mail » (réponse déjà rédigée, à
  relire et envoyer), « Modifier » et « Annuler ». « Autre… » ouvre le calendrier ; il se referme une fois le
  rendez-vous enregistré. Rien ne s'affiche sur une invitation, une lettre d'information, un mail envoyé ou un mail
  sans date à venir.
- Messagerie : « Ouvrir tout l'agenda », dans le volet agenda, ouvre le calendrier dans une fenêtre, sur la date à venir
  la plus proche écrite dans le mail ouvert (vue Semaine, vue Jour sur un téléphone). Les dates du mail sont rappelées
  au-dessus du calendrier et hachurées dans la grille : un clic sur l'une d'elles ouvre le rendez-vous déjà rempli
  (date et heures, sujet du mail, correspondants, tiers). Un clic sur un autre créneau aussi. Sans mail ouvert, le
  calendrier s'ouvre sur aujourd'hui. Nouveaux script et styles pour la messagerie : **réactiver le module** après la mise à jour.
- Calendrier : le bouton « À planifier » disparaît. Les interventions se planifient uniquement depuis le devis, avec le
  bouton « Planifier l'intervention » de chaque ligne de service.
- Calendrier : avec ReedCRM, une case « Masquer les relances ReedCRM » dans les filtres retire les relances de devis et
  de factures que la todo place dans l'agenda. Le choix vaut pour la personne seule, sur tous ses navigateurs, et son
  téléphone synchronisé le suit : il retire les relances qu'il avait à la synchronisation suivante.
- Événement privé : une case « Privé » dans le formulaire, à côté de « Occupé ». Les collègues qui lisent l'agenda voient
  le créneau à sa place, marqué « Occupé » et hachuré, sans titre, lieu, type, tiers, projet ni participants, et il ne
  s'ouvre pas. Seuls l'organisateur, l'auteur et les participants voient le détail ; un administrateur aussi ne voit que
  le créneau. Vaut dans toutes les vues, la recherche et les filtres, l'alerte de collègue déjà pris, les dates d'une
  série et les téléphones synchronisés (`CLASS:PRIVATE`). Un agenda importé (Google, Outlook) garde ses rendez-vous
  privés. Dans l'agenda de Dolibarr, la fiche, ses onglets, la liste, les calendriers et l'onglet « Événements » des
  tiers, contacts et projets écartent ces événements : **réactiver le module** après la mise à jour. Restent lisibles
  hors de DoliCal : les widgets de l'accueil, l'onglet « Messagerie », la vue par type, l'API et l'export iCal de
  Dolibarr, sans point d'accroche pour un module.
- Importer un agenda : un fichier de plus de 5 000 nouveaux rendez-vous s'importe en plusieurs fois. Les rendez-vous
  déjà dans l'agenda ne comptent plus dans la limite : importer à nouveau le même fichier ajoute la suite, au lieu de
  relire les mêmes et de s'arrêter au même endroit. Le message ne demande plus de découper le fichier.
- Planifier l'intervention : une intervention se cale sur un événement déjà présent dans l'agenda. Un clic dessus (ou le
  bloc déposé dessus) propose de l'utiliser : il garde son titre, ses horaires et ses participants, il est relié au devis,
  et aucun deuxième événement n'est créé. S'il est plus court que l'intervention, on choisit de garder ses horaires (le
  reste revient à planifier) ou de l'allonger. « Poser un événement à part » garde l'ancien geste. « Détacher
  l'intervention », dans la fenêtre comme dans le calendrier, laisse l'événement dans l'agenda ; supprimer la ligne ou le
  devis aussi. Nouvelle colonne en base : le module est à réactiver après la mise à jour.
- Prise de rendez-vous : le nom d'un type de rendez-vous se met en forme (couleur, taille, italique, souligné) dans un
  éditeur d'une ligne. La page publique l'affiche ainsi ; le titre de l'événement et les e-mails gardent le texte seul.
- Formulaire d'un événement : la description se met en forme dans l'éditeur de Dolibarr (gras, couleurs, listes, liens),
  comme la présentation de la prise de rendez-vous. Modifier un événement n'efface plus la mise en forme de sa
  description. Sans le module « Éditeur WYSIWYG », le champ reste en texte simple.
- Synchroniser mon téléphone : une description mise en forme n'arrive plus avec une ligne vide entre chaque ligne.
- Prise de rendez-vous : les flèches de changement de semaine ne sont plus soulignées au survol.
- Calendrier : pendant un glisser-déposer, le calendrier défile tout seul quand le pointeur approche de son haut ou de
  son bas, plus vite tout près du bord. Une barre apparaît à gauche et à droite ; le pointeur qui y reste s'allume,
  remplit la barre et, au bout du délai, fait passer au jour, à la semaine ou au mois précédent ou suivant, puis encore
  tant qu'il y reste. Réglage « Délai avant de changer de page en glissant » (1 500 ms par défaut, de 500 à 5 000).
  Vaut pour un événement déplacé et pour un élément glissé depuis ailleurs ; étirer un événement ou choisir des
  horaires fait seulement défiler.
- Réglages, section Agenda : une option masque le bouton « Créer un événement » des fiches (tiers, contact, projet,
  documents). Il reste affiché par défaut.
- Calendrier : déplacer un événement (en le glissant, ou en changeant sa date dans le formulaire) alors que des invités
  ont répondu ou reçu l'invitation ouvre une fenêtre qui les liste avec leur réponse. « Déplacer et prévenir » leur envoie
  la nouvelle date : leur réponse repasse en attente, ils acceptent ou refusent à nouveau. « Déplacer sans prévenir » garde
  leur réponse, « Annuler » remet l'événement à sa place.
- Calendrier : glisser un événement effaçait la réponse des contacts invités. Elle est gardée.
- Séries : la réponse à une date déplacée seule ne change plus la réponse aux autres dates de la série.
- Prise de rendez-vous : chaque type de rendez-vous peut avoir un texte de détail, en plus de la présentation du haut de
  la page. Il s'écrit sous le nom du type dans « Ma page de prise de rendez-vous », s'affiche dans son bouton, puis en
  haut de la page de ses créneaux. Il se met en forme dans le même éditeur que la présentation (gras, couleurs, listes,
  liens) ; dans le bouton, un lien devient du texte, il se clique sur la page.
- Fiche d'un devis : les boutons « Planifier l'intervention » et « Autre événement » quittent la barre d'actions. Une
  intervention se planifie depuis le bouton de sa ligne de service, qui indique aussi ce qui est déjà planifié.
- Fiches des documents, tiers, projets et contacts : le bouton « Planifier dans l'agenda » devient « Créer un
  événement », sans icône comme les autres boutons de la barre, avec une infobulle qui dit ce qu'il ouvre.
- Temps : le compte-rendu d'un rendez-vous pointe aussi son temps, pour chaque personne, en temps passé natif sur le
  projet du rendez-vous. Sans projet, il va sur le projet « Suivi commercial » du tiers, créé au premier besoin. Le
  temps suit le rendez-vous quand il est déplacé, allongé ou supprimé, et ne bouge plus une fois facturé.
- Temps et argent : nouvelle page qui compare, par tiers et par projet, le temps passé, le temps vendu et le montant
  facturé, et liste les rendez-vous terminés à pointer. **Réactiver le module** pour créer la table et le menu.
- Compte-rendu : un clic à côté de la fenêtre la ferme. Si quelque chose a été saisi, elle demande d'abord s'il faut le
  perdre. Un compte-rendu vidé puis enregistré s'efface, au lieu d'afficher « Erreur ».
- Cases à cocher : la coche est blanche sur le bleu du module, sans contour gris après un clic. Le navigateur la
  dessinait en noir.
- Interventions : une intervention se planifie pour plusieurs personnes à la fois. Le champ « Intervenants » de la
  fenêtre en prend autant qu'il faut ; le bloc posé devient un seul événement dans l'agenda de chacun et compte pour un
  bloc de la ligne. La semaine montre leurs agendas ensemble, chaque événement au nom et à la couleur de sa personne, et
  un créneau où l'un d'eux est pris demande confirmation. La fiche d'un bloc posé change ses intervenants ; « Annuler »
  et « Retirer du calendrier » les gardent.
- Interventions : le bouton « Planifier l'intervention » est sur toutes les lignes de service dont la fiche indique une
  durée (en minutes, heures ou jours), sans tag à choisir. Les réglages « Services à planifier » et « Durée par
  défaut » disparaissent : un service sans durée n'est plus planifié, ses interventions déjà posées restent dans le
  calendrier.
- Interventions : « Planifier l'intervention » et « À planifier » marchent de nouveau en Dolibarr 24. Cette version
  demande le jeton de sécurité pour toute action, lecture comprise : la fenêtre ne s'ouvrait pas, et l'avertissement
  « créneau déjà pris » ne s'affichait pas.
- Calendrier : réglage « Événements par jour dans la vue Mois » (3 par défaut, de 1 à 20). Les suivants restent
  regroupés sous « N de plus », qui ouvre la journée ; une case plus remplie s'agrandit.
- Synchronisation : un événement mis dans un agenda DoliCal depuis l'iPhone ne disparaît plus quand Dolibarr le
  connaît déjà (déplacé depuis un autre agenda DoliCal, ou venu d'une invitation DoliCal ou d'un fichier importé dans
  un autre calendrier du téléphone). Le serveur le servait sous son nom de fichier Dolibarr au lieu de celui que le
  téléphone lui avait donné : le téléphone ne le retrouvait pas et le retirait. Déplacer d'un agenda à l'autre (MOVE)
  un événement créé dans Dolibarr n'est plus refusé (« Reserved file name »). À la mise à jour, chaque téléphone relit
  une fois la liste de ses agendas, sans retélécharger les événements.
- Calendrier : la carte d'un événement ne sort plus en bas de la fenêtre quand elle grandit après son ouverture
  (« Afficher plus » d'une longue description, image chargée, partie d'un autre module). Elle remonte pour rester
  entière à l'écran, et sa description défile ; le pied de la carte et le bouton « Modifier » restent visibles.
- Synchronisation : les événements sans durée (note ou e-mail consigné sur un document, signature, relance) ne partent
  plus sur les téléphones, comme les événements automatiques. Ils s'y affichaient en lignes d'une minute alors que le
  calendrier les masquait déjà. Ceux créés sur le téléphone, importés ou dans une série restent.
- Interventions : « Planifier l'intervention » arrive dans DoliCal, il était dans ReedCRM. Le bouton sous une ligne de
  service d'un devis ouvre une fenêtre, sans quitter le devis : les blocs à poser d'un côté, la semaine de l'autre. Un
  clic sur un créneau pose le bloc dans l'agenda de l'intervenant choisi, ou on l'y fait glisser. Posé, il se déplace ; un
  clic dessus ouvre sa fiche : date, heure, intervenant, couper en deux, retirer. Chaque geste s'annule.
  Le bouton « À planifier » du calendrier ouvre la même fenêtre avec les interventions de tous les devis. Réglages : tags
  des services, date des devis, durée par défaut, repris de ReedCRM avec les dates déjà posées. Nouvelle table
  `llx_dolical_intervention` : réactiver le module après la mise à jour.
- Prise de rendez-vous en ligne : chaque personne règle sa page. Les sections « Agendas et planification »,
  « Informations de contact », « E-mails et notifications », « Paramètres du formulaire », « Rappels » et
  « Visioconférence » quittent la configuration pour « Ma page de prise de rendez-vous », avec un seul bouton
  « Enregistrer » ; un administrateur règle celle d'un collègue depuis la configuration. Tant qu'une personne n'a rien
  enregistré, les réglages communs d'avant valent pour elle : rien ne change à la mise à jour. La configuration garde
  l'ouverture de la page publique, les personnes proposées, la sécurité, les réglages avancés et les modèles d'e-mails.
- Prise de rendez-vous en ligne : réglage « Photo de la personne » (désactivé par défaut). La page publique montre la
  photo Dolibarr de la personne à la place de ses initiales, sinon son Gravatar si le module Gravatar est activé. Sans
  l'un ni l'autre, les initiales restent.
- Calendrier : un lien « Configuration » en bas de la colonne de gauche, pour les personnes qui ont accès à la
  configuration du module. Les liens du bas sont dans un bloc, comme « Agendas » et « Filtres ».
- Prise de rendez-vous en ligne : types de rendez-vous. Dans la carte « Types de rendez-vous » de sa page, chaque
  personne nomme ceux qu'elle propose, règle leur durée (de 5 minutes à 8 heures) et choisit si le lien de visio est
  envoyé : « Point téléphonique » 30 min sans visio, « Audit sur site » 4 h… Le client choisit d'abord le type, puis
  une heure où il tient en entier dans les plages libres ; le type s'affiche dans le titre de l'événement, dans les
  mails et dans l'agenda du client. Sans type, la page reste comme avant. Titre de l'événement personnalisé : nouveau
  jeton `__TYPE__`.
- « Masquer les événements automatiques » masque aussi les événements sans durée (fin vide ou égale au début) : une
  note ou un e-mail consigné depuis la fiche d'un document, une signature, une relance. Ils s'affichaient même avec
  l'option cochée quand leur type était manuel (« Email entrant », « Autre »…). Les rappels et les événements sur la
  journée entière restent affichés.
- Messagerie Inbox : DoliCal suit ce qu'elle annonce savoir faire (`capabilities`), plus son numéro de version.
  Avec `agenda_create`, « Planifier un rendez-vous » n'est plus proposé (son « Créer > Événement » ouvre la même page
  et relie le rendez-vous au mail). Avec `widgets`, le bloc « Rendez-vous » devient un widget du bandeau, à la même
  place dans les dispositions. Une messagerie plus ancienne garde le fonctionnement d'avant.
- Rendez-vous planifié depuis un mail : le sujet, les correspondants et le Message-ID sont lus par la page avec un
  jeton du mail à usage unique (`inboxctx`), plus dans l'adresse. Ils arrivaient vides depuis qu'Inbox ne les met
  plus après le `#` (1.127.0) ; une messagerie plus ancienne les donne toujours ainsi.
- Invitations : plus rien ne part tout seul quand on ajoute un collègue, un contact ou un tiers à un événement. Le
  formulaire montre une case par personne pas encore invitée, aucune cochée, et seules les personnes cochées reçoivent
  l'invitation. Changer la date ou le lieu n'invite plus non plus les participants jamais invités. Pour les personnes
  qui ont déjà l'invitation, l'interrupteur « Prévenir les invités de ce changement » (affiché seulement s'il y en a,
  jamais activé d'office) envoie la modification et l'annulation aux personnes retirées.
- Prise de rendez-vous en ligne : le modèle hebdomadaire des créneaux est propre à chaque personne, et non plus commun
  à tous. Chacun règle le sien depuis sa page de prise de rendez-vous (carte « Vos créneaux ») ; l'administrateur règle
  celui d'un collègue depuis la configuration, où chaque personne proposée a sa ligne. L'onglet « Modèle
  hebdomadaire » de la configuration disparaît, son ancienne adresse ouvre son propre modèle. Tant qu'une personne n'a
  pas enregistré le sien, elle garde les créneaux communs d'avant : rien ne change à la mise à jour.
- Agendas d'équipe : des agendas qui n'appartiennent à personne (réunions d'équipe, salons, salle de réunion…), créés,
  renommés, colorés et supprimés (avec leurs événements) sur la page *Agendas d'équipe*. Ils se cochent en tête de la
  liste des agendas du calendrier, s'affichent comme celui d'un collègue, se choisissent dans le champ « Agenda » du
  formulaire, reçoivent un événement glissé depuis la colonne d'une personne, un import `.ics` et se synchronisent sur
  les téléphones. Leurs événements n'ont pas d'organisateur : les personnes ajoutées en sont les participants et les
  voient dans leur propre agenda. Ils peuvent bloquer les créneaux de la prise de rendez-vous en ligne. Droits : ceux des
  agendas des collègues. Nouvelle table `llx_dolical_agenda` : réactiver le module après la mise à jour.
- Téléphone : la fiche d'un événement s'arrête sous la barre du haut de Dolibarr. Une fiche longue (série,
  compte-rendu, participants) passait dessous, avec son bouton de fermeture et le menu « Plus d'actions » (marquer
  comme réalisé, dupliquer, supprimer).
- Téléphone : un événement se déplace et s'étire au doigt. Un appui long le soulève (vibration si le téléphone le
  permet), il suit ensuite le doigt sans faire défiler la page. Relâché sans bouger, il ouvre le menu de l'événement,
  celui du clic droit, maintenant aussi sur iPhone. Un appui court ouvre toujours sa fiche et un geste rapide fait
  toujours défiler le calendrier.
- Synchronisation du téléphone : changer le titre, les dates, le lieu, la disponibilité ou la description d'un
  rendez-vous qu'on ne peut pas modifier (celui d'un collègue dont on n'est qu'invité, sans le droit de modifier les
  événements des autres) est refusé, et le téléphone le signale. Avant, le changement était accepté sans erreur puis
  disparaissait à la synchronisation suivante. Répondre à l'invitation et régler son alarme restent possibles.

- Déposer dans le calendrier un élément glissé depuis la page ou depuis une autre fenêtre (double écran) : il ouvre le
  formulaire d'un nouvel événement à l'heure et pour la personne de la case, rempli de ce qu'il apporte (titre, type,
  durée, collègues, tiers, projet, contacts, documents liés, lieu, description, données du module). Sa page est
  prévenue quand l'événement est enregistré ou le formulaire fermé, dans la même fenêtre ou dans une autre
  (`BroadcastChannel`). Les changements du calendrier sont annoncés aux autres fenêtres : un autre calendrier ouvert
  se recharge.
- Calendrier dans la page d'un autre module, à la place d'une iframe : `dolical_print_calendar()` l'affiche où la page
  le veut, `dolical_calendar_assets()` donne ses scripts et son style pour `llxHeader()`. Hauteur, vue et personnes
  choisies par la page ; rien n'est lu de son adresse ; les touches restent à la page tant qu'on n'utilise pas le
  calendrier. La page de DoliCal passe par la même fonction.
- Pour les autres modules : les contextes de hooks `dolicalcalendar` (calendrier) et `dolicalevent` (formulaire, fiche
  et actions d'un événement), avec les hooks de l'agenda de Dolibarr (`addHtmlHeader`, `printFieldListFrom`,
  `printFieldListWhere`, `doActions`, `formObjectOptions`, `addMoreActionsButtons`) et `completeDolicalEvents` pour
  compléter les événements du calendrier, dont leur classe CSS. Événements jQuery `dolical:formopen` et
  `dolical:cardopen`. Rien ne change sans un module qui les utilise.
- Liens publics (réponse aux invitations, pages de prise de rendez-vous) : ils restent valables quand on ajoute plus tard
  la clé d'instance (`$dolibarr_main_instance_unique_id`) au `conf.php` d'une installation qui n'en avait pas. Le secret
  déjà tiré par le module est gardé ; une installation qui avait déjà sa clé ne change pas.
- Synchroniser mon téléphone : les agendas des collègues se modifient depuis le téléphone comme dans le calendrier,
  avec le droit « Créer/modifier les événements des autres » (en lecture seule sinon, comme avant). Un rendez-vous
  ajouté dans l'agenda d'un collègue est le sien, sans rappel posé à sa place ; le supprimer demande le droit de
  supprimer ses événements. Déplacer un rendez-vous d'un agenda à l'autre sur le téléphone transfère l'événement, sans
  copie : documents, liens et compte-rendu restent avec lui. Leurs listes de rappels suivent les mêmes droits.
- Rappels du téléphone : par défaut, seule sa propre liste de rappels arrive sur le téléphone, à côté des agendas des
  collègues choisis. Leurs listes s'ajoutent en cochant « Ajouter aussi leurs listes de rappels » sur
  la page de synchronisation ; sinon le serveur ne les donne pas, même par leur adresse directe.
- Synchroniser mon téléphone : connexion en un scan, juste après la création du mot de passe. Un QR code ouvre DAVx⁵
  avec la connexion remplie ; un autre installe sur l'iPhone ou l'iPad un profil avec le compte CalDAV complet (en
  HTTPS, lien valable 10 minutes et une seule fois). Sur le téléphone lui-même, un bouton à la place du QR code, avant
  les valeurs à recopier.
- Fiche d'un rendez-vous : le lien de visio se voit, dans un encart juste sous la date, avec le nom du service (Google
  Meet, Microsoft Teams, Zoom, Jitsi Meet, Whereby, Webex ; « Lien de visio » sinon), son adresse et un bouton
  « Rejoindre ».
- Synchronisation : son propre agenda porte son nom sur le téléphone, « Agenda de » suivi du nom, comme ceux des
  collègues, au lieu de « Mon agenda Dolibarr » ; de même pour la liste des rappels. La page de synchronisation donne
  ces noms.
- Rappels du téléphone : à côté de l'agenda, une liste « Rappels de » suivi de son nom pour l'app Rappels de l'iPhone, ou
  Tasks.org et jtx Board avec DAVx⁵. Un rappel créé, coché, renommé ou supprimé sur le téléphone l'est dans Dolibarr,
  et inversement ; c'est un événement du type « Rappel » (ajouté au dictionnaire des types), daté de son échéance (sans
  date quand il n'en a pas), réalisé une fois coché, avec sa priorité, sa description et son alerte en rappel Dolibarr.
  L'iPhone ne tente plus de créer sa propre liste, que le serveur refusait (403 sur `MKCALENDAR` à chaque
  synchronisation). Les autres événements restent des rendez-vous, sans doublon.
- Calendrier à la hauteur de l'écran (avec ou sans les menus de Dolibarr, dans une fenêtre ou une messagerie) : la
  page ne défile plus, seuls la barre de gauche sous « Nouvel événement » et le calendrier défilent. Plus d'espace
  vide sous la grille.
- Prise de rendez-vous en ligne : une page publique sans compte par personne, où un client choisit un créneau libre
  de son agenda (rendez-vous, congés validés et jours fériés écartés) et laisse ses coordonnées. Le rendez-vous est un
  événement natif de la personne, le client un contact ; il reçoit une confirmation avec le `.ics` et un lien pour
  l'annuler, la personne est prévenue. Réglages : personnes proposées, durée, jours et horaires, et trois textes
  facultatifs (titre de la page, présentation, titre des créneaux), communs ou propres à chaque personne ; « Ma page
  de prise de rendez-vous » sous la liste des agendas donne son lien signé et ses textes ; avec Saturne, un lien
  court (`saturne/s/?code`) à partager.
- Pages publiques (prise de rendez-vous, réponse à une invitation) : le logo de la société seul en en-tête, plus le
  logo ni le « Propulsé par » de Dolibarr.
- Calendrier et créneaux déjà pris rapides sur un grand agenda : seuls les événements commencés au plus 92 jours avant
  la période sont lus (réglage caché `DOLICAL_LONGEST_EVENT_DAYS`), au lieu de tout l'historique (plusieurs secondes
  pour 800 000 événements).
- Formulaire d'un rendez-vous : choisir un contact d'un tiers remplit le champ « Tiers » quand il est encore vide (un
  tiers déjà choisi est gardé). Le texte des champs « Tiers » et « Projet » est centré dans le champ.
- Lien de visio d'un rendez-vous (Teams, Meet, Zoom, Jitsi…) : un champ du formulaire, envoyé avec les invitations
  (bouton « Rejoindre la visio », `.ics` avec le lien en lieu et en conférence, jeton `__DOLICAL_EVENT_VISIO__` des
  modèles), sur la fiche, la page publique de réponse et le téléphone synchronisé. Ajouté ou changé seul, il part dans
  un e-mail à lui (« Lien de la visio »). Prise de rendez-vous en ligne : chaque personne donne le lien de sa salle
  sur sa page, il est mis sur chaque rendez-vous pris et envoyé dans la confirmation. Le client d'un rendez-vous pris
  en ligne reçoit les modifications sous le titre de sa page et avec le lien de son rendez-vous. Champ complémentaire
  `dolical_visio` créé à l'activation : **réactiver le module** après la mise à jour.
- Prise de rendez-vous en ligne : « Réservable jusqu'à N semaines à l'avance » dans la configuration (4 par défaut),
  à la place de la constante cachée `DOLICAL_BOOKING_HORIZON_DAYS` (30 jours).
- Rappels au client avant un rendez-vous pris en ligne : 1 semaine, 2 jours, 1 jour, 2 heures ou 1 heure avant, au
  choix dans la configuration (aucun par défaut), par la nouvelle tâche planifiée « Rappels des rendez-vous en ligne »
  (toutes les 15 minutes, créée à l'activation du module), modèle d'e-mail modifiable.
- Prise de rendez-vous en ligne réglée comme les rendez-vous de Nextcloud, dans son propre onglet de la configuration
  (sections Agendas et planification, Informations de contact, E-mails et notifications, Formulaire, Sécurité,
  Rappels, Visioconférence, Avancé) :
  - **modèle hebdomadaire** des créneaux, dans un onglet à lui et dans la grille de la vue Semaine du calendrier : on
    y pose, déplace, étire et supprime les créneaux à la souris, un menu par jour ajoute une série, copie la journée ou
    la vide. Il remplace les jours cochés et les plages horaires ; une configuration d'avant est lue comme un modèle ;
  - tampons avant et après un rendez-vous, préavis minimum ;
  - e-mail de l'organisateur (réponse du client, organisateur du `.ics`), lieu, téléphone (sur la page et dans les
    e-mails) ;
  - choix des e-mails au client et à la personne, texte en plus de la confirmation, du `.ics` et des rappels ;
  - champ « Téléphone » facultatif, obligatoire ou masqué, case de consentement (RGPD) gardée dans le rendez-vous ;
  - adresses e-mail ou domaines bloqués ; code anti-robot et limites par adresse e-mail et par IP réglables ;
  - lien de visio commun, ou une salle Jitsi nouvelle par rendez-vous ;
  - modèle du titre de l'événement, page de redirection après réservation.
- Pages de configuration (générale et prise de rendez-vous) au design de DoliCal : une carte par section, une ligne
  par réglage avec une aide courte, interrupteurs, sections listées sur le côté et bouton « Enregistrer » toujours
  visible ; un réglage qui dépend d'un autre n'apparaît que lorsqu'il sert.
- Rendez-vous planifié depuis un mail du module Inbox : les dates écrites dans le mail (« mardi 24 novembre à 14h30 »,
  « 26/11 de 9h à 10h30 », « demain 15h », « jeudi prochain », « November 19th at 2:30 pm »…) sont proposées sous les
  dates du formulaire, la première avec ses heures déjà reprise. Seul le dernier message compte (pas les réponses citées
  dessous), une date passée n'est pas proposée. Le mail est lu par Inbox avec le droit « lire un mail » de l'utilisateur.
- Plusieurs dates pour un nouveau rendez-vous : les dates du mail se cochent ensemble, « Autre date » en ajoute à la
  main. Chaque date donne un événement, et plusieurs dates sont « à confirmer » : hachurés dans le calendrier, liés
  entre eux. « Confirmer ce créneau » sur la fiche de l'un retire les autres de l'agenda (les invités prévenus comme
  pour une suppression). La case « À confirmer » du formulaire vaut aussi pour un rendez-vous seul. Champ
  complémentaire `dolical_tentative` créé à l'activation : **réactiver le module** après la mise à jour.
- Fiche d'un événement : plus de bouton « Plus de détails » en bas, seulement « Modifier » ; la fiche native de Dolibarr
  reste dans le menu « … ».
- Calendrier : un clic à côté de la fiche ouverte d'un événement la ferme sans ouvrir le formulaire d'un nouvel
  événement (la fiche se fermait à l'appui, le clic qui suivait ouvrait le formulaire).
- Formulaire d'un événement : plus de bandeau « Nouvel événement », le titre saisi et la croix sur la première ligne,
  sans le cadre que le thème met autour du champ actif ; « Envoyer les invitations par e-mail » en interrupteur, comme
  « Me rappeler l'événement ».
- Prise de rendez-vous en ligne : des agendas (utilisateurs) dont les événements rendent indisponible, comme les agendas
  vérifiés pour les conflits des rendez-vous de Nextcloud : pour tout le monde dans la configuration (Agendas et
  planification), pour une personne sur sa page de prise de rendez-vous (« Agendas qui bloquent aussi ces créneaux »).
- Créneaux proposés : « Confirmer des créneaux » sur la fiche ouvre la liste des créneaux de la proposition, on coche
  ceux qui sont retenus (plusieurs d'un coup), les autres sont retirés de l'agenda. Le jour et les heures de chacun se
  changent dans la même fenêtre : un créneau gardé est déplacé avec ses rappels, comme par un glisser dans le calendrier.
- Autres dates d'un nouvel événement : sous ses dates, dans le même bloc, chacune avec ses cases « Toute la journée » et
  « À confirmer » (une date non cochée est un rendez-vous confirmé, que la confirmation des autres ne retire pas). Les
  boutons du mail s'appellent « Dates proposées du mail ».
- Confirmer un créneau, supprimer un événement ou une pièce jointe : une fenêtre de DoliCal (titre, ce que fait
  l'action, bouton rouge pour une suppression) au lieu de la question du navigateur.
- Fuseau horaire affiché avec son écart à UTC (« Europe/Paris (UTC+01:00) ») : liste de la configuration, prise de
  rendez-vous, modèle hebdomadaire et pages publiques ; l'écart est celui du jour du créneau ou du rendez-vous (heure
  d'été comprise).
- Calendrier : clic droit sur un événement pour ses actions (ouvrir, modifier, dupliquer, confirmer des créneaux,
  marquer comme réalisé ou remettre à faire, copier le lien, supprimer), selon les droits, avec les mêmes questions
  que sa fiche (réalisé et à faire sans l'ouvrir) ; clic droit sur une case vide pour « Nouvel événement ici » ou
  « Afficher ce jour ». Raccourcis clavier : N nouvel événement, T aujourd'hui, ← → période, 1 à 5 les vues,
  / recherche, R rafraîchir ; sur la fiche
  ouverte E modifier, F réalisé / à faire, C confirmer des créneaux, Suppr supprimer. « ? » ou le bouton clavier de la
  barre d'outils les liste ; les boutons donnent leur raccourci au survol.
- Pages publiques : le logo de la société est rogné de ses marges transparentes (un logo dessiné au milieu d'un grand
  fond transparent paraissait minuscule dans l'en-tête), copie gardée dans `documents/dolical/logo/` ; jusqu'à
  280 px de large.
- Import d'un agenda : un rendez-vous déjà dans l'agenda d'un collègue (son import, son téléphone) ou créé dans
  DoliCal n'est plus copié. La personne de l'agenda importé est ajoutée à ses participants, avec sa réponse quand
  c'est elle qui importe, et les personnes trouvées complètent le rendez-vous (bilan : « Déjà dans l'agenda d'un
  collègue »). La copie faisait apparaître le rendez-vous deux fois pour le collègue. Seulement pour qui peut modifier
  ce rendez-vous, sinon il est importé comme avant. Un rendez-vous venu d'un téléphone ou une série est aussi
  retrouvé par son identifiant (invitation lue dans Inbox, import) : la requête échouait.
- E-mails (invitation, prise de rendez-vous en ligne) : la ligne « Visio » ne garde que le lien « Rejoindre la
  visio ». L'adresse écrite en dessous devenait un second lien dans les messageries.
- Calendrier : les réponses des participants (✓ acceptée, ? peut-être, ✗ refusée, en attente) sont à côté de
  l'heure du rendez-vous, et non plus en bas du bloc, où un titre sur deux lignes les cachait sur un rendez-vous
  d'une heure (rendez-vous pris en ligne : pas de coche visible).
- Modèles d'e-mails : un modèle par e-mail de DoliCal (invitation, modification, relance, annulation, réponse reçue,
  confirmation et rappel d'un rendez-vous pris en ligne), écrit avec le texte du mail, créé à l'activation du module
  ou par les boutons « Modifier les e-mails » de la configuration (générale et prise de rendez-vous), qui ouvrent
  l'éditeur des modèles de Dolibarr. Le modèle ne contient que le texte : DoliCal pose autour son cadre (nom de la
  société, carte), l'éditeur retirant les styles d'un mail entier. Nouveaux jetons : `__DOLICAL_EVENT_DETAILS__`
  (tableau des informations, lignes vides masquées), `__DOLICAL_ICS_LINK__` (« Ajouter à mon agenda ») et, pour la
  prise de rendez-vous, `__DOLICAL_BOOKING_TEXT__` (texte de la configuration). Modèles dans la langue de l'instance :
  une personne d'une autre langue garde le mail de DoliCal dans la sienne. **Réactiver le module** (ou cliquer sur un
  bouton « Modifier les e-mails ») après la mise à jour.
- Modèles d'e-mails : les valeurs de DoliCal sont mises en dernier et en une passe ; un jeton tapé dans un nom ou un
  titre (formulaire de prise de rendez-vous) reste du texte. La société saisie par le client est échappée dans la
  note du contact créé, comme dans celle du rendez-vous.
- Prise de rendez-vous en ligne : les jetons des modèles d'e-mails marchent aussi dans les textes de la configuration
  (« Texte en plus de la confirmation », « Texte en tête du .ics », « Texte en plus des rappels ») : nom du client,
  date, personne réservée, titre, lieu, visio, liens du rendez-vous et du fichier .ics. Remplacés en une passe : un
  jeton tapé par le client reste du texte. La note de la configuration dit où marche chaque jeton.
- Page de prise de rendez-vous d'une personne ouverte depuis la configuration (crayon des liens) : « Retour à la
  configuration » ramène à la configuration de la prise de rendez-vous, même pour sa propre page et après un
  enregistrement (le lien ramenait au calendrier). Depuis le calendrier, retour au calendrier.
- Synchronisation CalDAV : un mauvais mot de passe (par exemple le mot de passe Dolibarr d'un téléphone connecté
  avant le mot de passe de synchronisation) reçoit un 401, que le téléphone affiche comme une erreur
  d'identification ; il recevait un 404 sur chaque agenda (« HTTP 404 Not Found » dans DAVx⁵). Un identifiant tapé
  avec une majuscule ou une espace en trop sur le téléphone est accepté comme l'identifiant Dolibarr : il ouvrait la
  connexion, puis chaque agenda répondait 404.
- Page « Synchroniser mon téléphone », iPhone et iPad : la première étape passe par Réglages › Apps › Calendrier ;
  les iOS récents n'ont plus d'entrée « Calendrier » directement dans les Réglages.
- Connecter son téléphone depuis le téléphone lui-même : bouton « Synchroniser mon téléphone » dans la barre du
  calendrier tant que la barre de gauche est repliée (téléphone, tablette, petite fenêtre), où son lien restait caché.
  Sur un téléphone, la page donne d'abord les étapes de ce téléphone (iPhone ou Android), les autres appareils repliés
  dessous ; le mot de passe tout juste créé s'affiche avec l'adresse du serveur et l'identifiant, dans l'ordre du
  formulaire du compte, chacun avec un bouton de copie à la taille du doigt.
- Configuration : décocher « Synchronisation CalDAV » alors que des personnes ont un mot de passe de synchronisation
  demande confirmation, avec leur nombre ; enregistrée par erreur, la page coupait tous les téléphones d'un coup.
- Autres modules : `dolical_booking_quiet_times()` donne les prochains moments où le calendrier d'une personne est vide,
  dans les horaires donnés pour chaque jour, en dehors de ses heures ouvertes à la prise de rendez-vous en ligne, des
  jours fériés et de ses congés, avec un maximum par jour si besoin. ReedCRM s'en sert pour poser les relances de
  devis et de factures de sa Todo sans prendre de créneau aux clients.
- Calendrier : un événement d'un quart d'heure garde sa vraie hauteur et montre son titre (« 08:15 Relancer le devis… »).
  Plusieurs à la suite passent l'un sous l'autre, au lieu de se partager la largeur avec l'heure seule, coupée.

## 1.3.0

- Page d'un événement seul (`view/dolical_event.php`) : le formulaire d'un nouveau rendez-vous, ou la fiche d'un
  rendez-vous, sans le calendrier derrière. Faite pour une petite fenêtre : ouverte dans la fenêtre d'une autre
  application, elle lui dit son titre, la saisie non enregistrée, puis l'enregistrement ou la suppression.
- Volet agenda d'une messagerie qui offre le hook `inboxAgendaProvider` : créer et ouvrir un rendez-vous passent par
  DoliCal, avec le tiers, les contacts, le projet et les documents reconnus sur le mail ouvert.
- « Planifier un rendez-vous » sur un mail (hook `inboxMailActions`) : la page d'un nouveau rendez-vous dans une
  fenêtre, avec le sujet du mail en titre, ses correspondants en contacts (le contact connu, sinon un nouveau contact
  proposé) et le lien vers le mail (`email_msgid`).
- Invitation de DoliCal lue dans une messagerie qui offre le hook `inboxInviteEvent` : « Déjà dans votre agenda »
  au lieu d'un ajout en double, et la réponse (Accepter, Peut-être, Refuser) enregistrée comme par le lien de
  l'invitation (réponse native, trace, organisateur prévenu).
- Bloc « Rendez-vous » dans le bandeau d'un mail (hook `inboxMailPanels`) : le prochain et le dernier rendez-vous avec
  le tiers du mail, un compte-rendu attendu à écrire ; rien quand il n'y en a aucun.
- Réactiver le module pour le volet agenda (nouveau contexte de hooks).

## 1.2.0

- Import d'un agenda depuis son fichier `.ics` (Nextcloud, Google Agenda, Outlook, Thunderbird…) : page « Importer un
  agenda », dans son propre agenda ou, avec le droit sur les événements des autres, dans celui d'un collègue. Les
  participants (organisateur compris) sont retrouvés par leur e-mail, ou à défaut par leur nom, avec leur réponse, et
  le tiers est relié ; les répétitions deviennent des séries, les rendez-vous annulés sont laissés de côté, aucun
  e-mail n'est envoyé. Un fichier réimporté ne crée pas de doublon et complète les rendez-vous déjà importés des
  participants et du tiers retrouvés depuis ; le bilan liste les personnes introuvables. Les imports précédents sont
  listés (clé native `import_key` sur leurs événements) et chacun se supprime d'un coup en cas d'erreur.
- Import fidèle à l'agenda d'origine : dates supplémentaires (`RDATE`) importées, date modifiée seule avec son propre
  titre, lieu et description, journées entières répétées justes au changement d'heure, statut « Non applicable » (plus
  de rendez-vous passés « en retard »), et sous la description ce que l'événement ne peut garder : titre ou lieu
  au-delà de 128 caractères, personnes introuvables, catégories, lien de visio.
- Synchronisation : un rendez-vous créé sur le téléphone garde les réponses déjà données par les participants,
  retrouve participants et tiers de la même façon, et une série dont la première date est annulée commence à la
  suivante.
- Le lieu d'un événement est coupé à 128 caractères, la taille du champ natif : au-delà, une base stricte refusait
  l'enregistrement.
- Calendrier : créer un rendez-vous en faisant glisser la souris sur des créneaux vides (horaires au quart d'heure en
  vues Jour et Semaine, plusieurs jours en vue Mois et dans la bande « Toute la journée ») ; le clic garde son effet.
- Fiche d'un événement : le statut d'une facture liée est celui de sa fiche (une facture sans règlement n'est plus
  « Commencée » mais « Impayée »).
- Vue Semaine avec plusieurs agendas : un rendez-vous de plusieurs personnes affichées apparaît une fois pour chacune,
  côte à côte et à sa couleur ; le déplacer garde tous les participants.
- Couleur des personnes pour soi : la palette au bout de chaque ligne de la liste des agendas change la couleur d'un
  collègue (ou la sienne) pour soi seulement, sans toucher à celle des autres ; retour possible à la couleur par défaut.
- Durcissement (#29) : une même personne ne reçoit pas deux fois l'invitation ou la relance d'un événement en 10
  minutes, et les e-mails envoyés depuis le calendrier sont limités par heure, par événement et par personne ;
  l'organisateur reçoit au plus un e-mail toutes les 10 minutes pour les réponses d'un même invité ; une fois
  l'événement passé, le lien d'invitation ne propose plus le `.ics`, et ne vaut plus 30 jours après. Sur la carte,
  l'e-mail et le téléphone d'un contact ou d'un utilisateur ne s'affichent qu'à qui peut lire sa fiche. Nouveau droit
  « Écrire le compte-rendu » pour le participant qui ne peut pas modifier l'événement (réactiver le module, puis
  l'accorder). Import limité à 10 Mo, 5 000 rendez-vous et 10 minutes ; une répétition plus fréquente que le jour
  reste un seul rendez-vous. Jeton comparé en temps constant, et plus envoyé dans l'adresse des lectures. La page de
  configuration signale que les éléments liés sur la fiche native sont un réglage du module Agenda. Toutes les
  limites sont réglables (voir le README).
- Contact créé depuis une adresse e-mail (#28) : rattaché au tiers de l'événement seulement si l'utilisateur peut voir
  ce tiers, sinon sans tiers ; le tiers et le projet sont contrôlés avant toute écriture, et un contact créé pour un
  événement finalement refusé est supprimé.
- Import et synchronisation (#27) : un rendez-vous déjà présent n'est complété (participants, tiers) que par qui peut
  le modifier ; seule la réponse de la personne qui importe ou synchronise est reprise pour les utilisateurs, les
  collègues gardent la leur (« en attente » s'ils n'ont pas répondu), et un contact retrouvé par son seul nom aussi.
- Synchronisation CalDAV (#26) : fermée par défaut ; chacun crée sur « Synchroniser mon téléphone » un mot de passe de
  synchronisation, affiché une fois et révocable, le mot de passe Dolibarr ne l'ouvre plus (les appareils déjà
  connectés doivent recevoir ce nouveau mot de passe) ; hooks de la page de connexion appelés (double
  authentification, bannissement…), au plus 5 échecs par identifiant et 20 par adresse en 15 minutes ; refusée en
  http, sauf option pour une installation de test.
- Séries (#25) : « Cette date et les suivantes » et « Toute la série » vérifient les droits sur chaque date ; une date
  d'une autre personne que l'on ne peut pas modifier ou supprimer reste intacte et le bilan l'indique. Une série est
  limitée à son auteur, aussi pour les séries créées par DoliCal : un événement d'un autre auteur portant le même
  `recurid` n'en fait plus partie.
- Nouvelle entrée de menu : réactiver le module pour la voir.

## 1.1.0

- Plus aucune dépendance à Saturne ni à un autre module externe : le module ne demande que Agenda et Tiers, pour
  pouvoir rejoindre le cœur de Dolibarr.
- Style et scripts livrés tels quels (`css/dolical.css`, `js/dolical.js`, `js/modules/`), sans compilation.
- L'icône du menu du haut garde ses couleurs, comme dans la liste des modules (`css/dolical_menu.css`).
- Le compte-rendu redevient un texte : la dictée, le bloc médias et la médiathèque sont retirés ; les fichiers du
  rendez-vous restent ses pièces jointes.

## 1.0.0

- Calendrier d'équipe sur les événements natifs : vues Jour (une colonne par personne), Semaine, Équipe, Mois et Liste.
- Sélection de plusieurs agendas, par personne ou par groupe d'utilisateurs, mémorisée par navigateur.
- Glisser-déposer : déplacement, durée, passage d'une personne à une autre.
- Formulaire : participants internes et externes, tiers, projet, plusieurs documents liés, pièces jointes.
- Carte de l'événement : participants et réponses, facturation (devis, factures, reste à payer), pièces jointes.
- Bouton « Planifier dans l'agenda » sur les fiches des documents, tiers, projets et contacts.
- Invitations par e-mail : contact créé depuis une simple adresse, lien de réponse signé vers une page publique,
  fichier `.ics`, e-mail de modification, notification de l'organisateur, modèles d'e-mails Dolibarr.
- Annulation envoyée aux invités (suppression, participant retiré), relance manuelle et automatique des invités sans
  réponse, réponses visibles dans les vues, avertissement de conflit de disponibilité dans le formulaire.
- Rappels natifs dans le formulaire : interrupteur, délai, notification du navigateur et/ou e-mail, pour soi ou pour
  tous ; ils suivent l'événement déplacé.
- Événements récurrents : séries natives (`recurid`), modification et suppression de « cet événement », « celui-ci et
  les suivants » ou « tous », un seul e-mail par série pour les invités (`RRULE`, fuseau, exceptions).
- Compte-rendu après le rendez-vous : proposé sur la carte et dans le calendrier, écrit ou dicté (mémo vocal rédigé
  par le module IA), photos, documents, médiathèque et glisser-déposer via le bloc médias de Saturne.
- Synchronisation CalDAV dans les deux sens (DAVx⁵, iPhone, Mac, Thunderbird), agendas de collègues en lecture
  seule, page « Synchroniser mon téléphone ».
