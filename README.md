# DoliCal

Agenda d'équipe pour Dolibarr. Il s'appuie **sur les événements natifs** de l'agenda Dolibarr : tout ce que l'on voit
et modifie reste visible dans l'agenda standard. Tables ajoutées : le nom et la couleur des agendas d'équipe, les blocs des interventions. Il ne
dépend d'aucun module externe, pour pouvoir rejoindre le cœur de Dolibarr.

## Ce que fait le module

- **Plusieurs agendas en même temps** : on coche les personnes (ou un groupe d'utilisateurs entier) dans la colonne de
  gauche, chacune avec sa couleur (celle de sa fiche utilisateur, sinon une couleur stable). La palette au bout de la
  ligne change la couleur d'une personne pour soi seulement : les autres gardent les leurs, et le téléphone synchronisé
  la reprend.
- **Cinq vues** :
  - *Jour* : une colonne par personne, côte à côte ;
  - *Semaine* : les sept jours, tous les agendas superposés ; un rendez-vous de plusieurs personnes affichées y
    apparaît une fois pour chacune (sauf celles qui l'ont refusé), côte à côte, à sa couleur ;
  - *Équipe* : une ligne par personne, les jours de la semaine en colonnes ;
  - *Mois* : 3 événements par jour (nombre réglable dans la configuration), les suivants sous « N de plus » ;
  - *Liste* (deux semaines, pratique sur téléphone).
- **Glisser-déposer** : déplacer un événement dans le temps, l'étirer par le bas, ou le faire passer de la colonne d'une
  personne à celle d'une autre (vues Jour et Équipe). Sur téléphone, un appui long sur l'événement le soulève, puis il
  suit le doigt ; relâché sans bouger, il ouvre le menu de l'événement (celui du clic droit). Près du haut ou du bas,
  le calendrier défile tout seul. Une barre apparaît à gauche et à droite : le pointeur qui y reste 1,5 s (réglable dans
  la configuration) fait passer au jour, à la semaine ou au mois précédent ou suivant. Il en va de même pour un élément
  glissé depuis une autre page ou une autre fenêtre.
- **Création en un clic** sur un créneau vide, ou en faisant glisser la souris pour choisir les horaires (vues Jour et
  Semaine, au quart d'heure) ou plusieurs jours (vue Mois, bande « Toute la journée »), et bouton « Planifier dans
  l'agenda » sur les fiches devis, commande,
  facture, contrat, intervention, ticket, expédition, documents fournisseurs, tiers, projet et contact : le formulaire
  s'ouvre déjà rempli.
- **Formulaire complet** : organisateur, collègues invités, contacts externes, tiers, projet, plusieurs documents liés
  (devis, commandes, factures, contrats, tickets…), description mise en forme et pièces jointes (glisser-déposer).
- **Filtres** dans la colonne de gauche : événements automatiques, état, type. Avec ReedCRM, « Masquer les relances
  ReedCRM » retire les relances de devis et de factures que sa todo place dans l'agenda : le choix est celui de la
  personne, gardé par le serveur, et son téléphone synchronisé le suit.
- **Carte au clic** sur un événement : organisateur, dates et durée, lieu (copie, carte), participants avec leur réponse
  (acceptée, peut-être, refusée, en attente), copie des e-mails et e-mail groupé, tiers, projet, **facturation** (devis
  et factures, montant, reste à payer, retard de paiement), autres éléments liés, pièces jointes (dépôt direct sur la
  carte), description, auteur. Réponse à l'invitation, passage à « réalisé », duplication, suppression.

## Interventions à planifier

Les prestations des devis, posées dans l'agenda.

- **Sous une ligne de service d'un devis**, le bouton « Planifier l'intervention » ouvre une fenêtre, sans quitter le
  devis : les blocs à poser d'un côté, la semaine de l'autre. Un clic sur un créneau pose le bloc choisi, ou on l'y fait
  glisser : l'événement est créé tout de suite (devis et service en titre, tiers et projet du devis, devis lié), pour les
  intervenants choisis à gauche. Un créneau déjà pris, ou passé, demande confirmation.
- **La date est déjà au calendrier** : un clic sur l'événement existant (ou le bloc déposé dessus) y cale l'intervention,
  sans créer d'autre événement. Il garde son titre, sa description et ses participants, il est lié au devis, et reçoit le
  tiers et le projet du devis s'il n'en a pas. Plus court que l'intervention, il garde ses horaires (le reste redevient à
  poser) ou s'allonge. « Poser un événement à part » crée quand même un événement séparé. « Détacher l'intervention » le
  laisse dans l'agenda.
- **Seuls les services qui indiquent une durée** sur leur fiche (en minutes, heures ou jours) ont le bouton : un service
  sans durée, ou vendu au mois ou à l'année, n'est pas une intervention.
- **Plusieurs intervenants à la fois** : on en choisit autant qu'il faut. Le bloc devient un seul événement, dans l'agenda
  de chacun ; il compte pour un bloc de la ligne. La semaine montre leurs agendas ensemble, chaque événement au nom et à la
  couleur de sa personne, et un créneau où l'un d'eux est pris demande confirmation.
- **Un bloc par unité de quantité** (2,5 en demande 3), de la durée indiquée sur la fiche du service.
- **Une fois posé**, un bloc se déplace (au doigt : le maintenir un instant). Un clic dessus ouvre sa fiche : date, heure,
  intervenants, « Couper en deux », « Retirer du calendrier » (il redevient à poser). « Annuler » revient sur le dernier
  geste.
- **Couper** : un bloc posé se coupe à l'heure où l'on clique, en deux événements indépendants. Les ciseaux d'un bloc à
  poser le partagent en parts égales, que l'on peut recoller. Un bloc plus long que la journée du calendrier doit
  être coupé avant d'être posé.
- **Tout part du devis** : le calendrier n'a pas de bouton pour planifier. Le clic droit sur une intervention déjà posée
  la coupe ou la remet à planifier.
- Un événement supprimé, depuis n'importe où, redevient à planifier.
- Une ligne de devis supprimée, ou dont la quantité baisse, retire du calendrier ses interventions à venir. Un événement
  qui existait avant son intervention y reste.
- **Réglages** : la date des premiers devis. À l'activation, celle de ReedCRM et ses dates d'intervention sont reprises.

## Agendas d'équipe

Un agenda qui n'appartient à personne : réunions d'équipe, salons, congés de l'équipe, salle de réunion…

- **Créés** sur la page *DoliCal > Agendas d'équipe* (roue dentée de la section dans la colonne de gauche) : un nom et
  une couleur, renommés ou recolorés sur place. Les supprimer supprime leurs événements, après confirmation.
- **Dans le calendrier**, en tête de la liste des agendas : cochés, colorés pour soi et affichés comme celui d'un
  collègue (une colonne dans les vues Jour et Équipe). Un clic dans leur colonne crée l'événement dans l'agenda ; dans le
  formulaire, le champ « Agenda » propose les personnes et les agendas d'équipe. Glisser un événement de la colonne
  d'une personne à celle d'un agenda d'équipe l'y range, et inversement.
- **Un événement d'un agenda d'équipe n'a pas d'organisateur** : les personnes ajoutées en sont les participants, le
  voient dans leur propre agenda et reçoivent les invitations, envoyées au nom de celui qui les envoie.
- **Import** d'un agenda `.ics` dans un agenda d'équipe (bouton « Importer un .ics » de sa ligne, ou choix « Dans
  l'agenda de ») : un rendez-vous déjà présent dans l'agenda d'un collègue y est rangé plutôt que copié.
- **Téléphones** : à cocher avec les agendas des collègues sur la page de synchronisation, sans liste de rappels.
- **Prise de rendez-vous en ligne** : un agenda d'équipe peut bloquer les créneaux d'une personne.
- **Droits** : ceux des agendas des collègues. Le voient ceux qui ont « Lire les actions des autres » ; le créent, le
  renomment et y écrivent ceux qui ont « Créer/modifier les actions pour les autres » ; le suppriment ceux qui ont aussi
  « Supprimer les actions pour les autres ».

## Invitations par e-mail

- Dans le formulaire, on choisit un contact ou on **tape une adresse e-mail** (« Jean Dupont <jean@exemple.fr> ») :
  le contact est retrouvé, ou créé et rattaché au tiers de l'événement.
- Rien ne part tout seul : ajouter un collègue ou un contact ne lui écrit pas. Le formulaire montre une case par
  personne pas encore invitée, aucune cochée : seules les personnes cochées reçoivent l'invitation. Pour celles qui
  l'ont déjà, l'interrupteur « Prévenir les invités de ce changement » (jamais activé d'office) envoie une
  « Modification » si la date, le lieu ou le lien de visio change, et l'annulation à celles qu'on retire.
  Bouton « Inviter » et envoi par personne sur la carte. Une même personne ne reçoit pas deux fois
  l'invitation ou la relance d'un événement en 10 minutes, et les envois sont limités par heure (voir *Limites*).
- L'e-mail contient un bouton vers une **page publique sans compte** (Oui / Peut-être / Non) et un fichier `.ics`
  pour l'ajouter à Outlook, Gmail ou Apple Calendrier. Le lien est signé avec la clé de l'instance, pour une personne
  et un événement : rien à stocker, impossible à deviner. Une fois l'événement passé, le `.ics` n'est plus proposé ;
  30 jours après (réglable), le lien n'est plus valable.
- La réponse s'enregistre dans le champ natif `answer_status`, l'organisateur reçoit un e-mail (réglable), au plus un
  toutes les 10 minutes pour une même personne qui changerait sa réponse.
- **Date changée après une réponse** : déplacer l'événement, en le glissant ou dans le formulaire, alors que des invités
  ont répondu ou reçu l'invitation ouvre une fenêtre qui les liste avec leur réponse. « Déplacer et prévenir » leur
  envoie la nouvelle date et remet leur réponse en attente, « Déplacer sans prévenir » la garde, « Annuler » laisse
  l'événement où il était. Le client d'un rendez-vous pris en ligne garde sa réponse : son e-mail lui propose d'annuler.
  Un déplacement fait depuis un téléphone synchronisé ne pose pas la question.
- **Annulation** : supprimer l'événement, ou en retirer une personne invitée avec « Prévenir les invités de ce
  changement » activé, envoie un e-mail « Annulé » et
  un `.ics` d'annulation qui retire l'événement de l'agenda des personnes invitées.
- **Relance** : bouton « Relancer (N) » sur la carte pour les invités sans réponse, et relance automatique optionnelle
  quelques jours avant (tâche planifiée « Relance des invités DoliCal », une seule fois par personne).
- **Réponses dans le calendrier** : un événement refusé est barré dans la colonne de la personne, « peut-être » est en
  pointillés, et chaque événement affiche le décompte ✓ / ? / ✗ / en attente.
- **Disponibilités** : le formulaire avertit quand un collègue invité est déjà pris sur le créneau.
- Chaque envoi et chaque réponse laissent un événement automatique natif (onglet Événements du tiers et du contact).
- Les textes sont modifiables dans *Configuration > E-mails > Modèles* (types « DoliCal – … »), sinon un texte par
  défaut traduit est utilisé.

## Rappels

- Interrupteur « Me rappeler l'événement » dans le formulaire, allumé par défaut (réglable) : délai en minutes, heures,
  jours ou semaines, par **notification du navigateur** et/ou **e-mail**, pour soi seul ou pour tous les participants
  internes.
- Ce sont les rappels natifs (`llx_actioncomm_reminder`) : la notification s'affiche sur toutes les pages de Dolibarr,
  l'e-mail part par la tâche planifiée native « SendEmailsReminders ». Ils suivent l'événement quand on le déplace.
- Le formulaire demande l'autorisation des notifications au navigateur, et prévient quand elles sont bloquées.

## Événements récurrents

- « Ne se répète pas », tous les jours, jours ouvrés, chaque semaine le lundi, toutes les deux semaines, chaque mois
  (le 2, ou le premier lundi), chaque année, jusqu'à une date. Les libellés suivent le jour choisi.
- Comme dans l'agenda natif, chaque date est un événement à part entière (ses propres réponses, son compte-rendu, ses
  pièces jointes), les dates d'une série partageant `recurid` ; la règle est écrite en syntaxe iCalendar dans
  `recurrule`, la fin dans `recurdateend`. Une série de l'agenda natif est relue.
- Modifier ou supprimer une date d'une série demande « Cet événement / Cet événement et les suivants / Tous les
  événements ». Changer la règle reconstruit les dates à venir, jamais celles déjà passées ; « et les suivants » coupe
  la série en deux. Glisser-déposer une date ne déplace qu'elle.
- Une série est l'œuvre d'un seul auteur : un événement d'un autre auteur portant le même `recurid` n'en fait pas
  partie, et les dates ajoutées par un collègue qui reconstruit la série restent de son auteur. Les droits sont
  vérifiés sur chaque date : une date attribuée à une autre personne, que l'on ne peut pas modifier ou supprimer,
  reste telle quelle et le bilan le signale.
- Les invités reçoivent **un seul e-mail pour toute la série** (`.ics` avec `RRULE` et fuseau horaire), une
  exception (`RECURRENCE-ID`) quand une seule date change, et leur réponse vaut pour toutes les dates à venir.
  Depuis l'e-mail d'une date déplacée seule, la réponse ne vaut que pour elle.

## Compte-rendu après le rendez-vous

- Une fois le rendez-vous terminé, sa carte demande « comment s'est-il passé ? », et le calendrier le propose dans un
  encart le jour même : **Écrire le compte-rendu**.
- Le texte est le champ complémentaire « Compte-rendu » de l'événement natif (visible aussi dans l'agenda de
  Dolibarr) ; l'événement peut être marqué réalisé au passage. Les photos et documents du rendez-vous sont ses
  pièces jointes, ajoutées depuis le formulaire ou la carte. L'écrivent ceux qui peuvent modifier l'événement, et les
  participants qui ont le droit « Écrire le compte-rendu ».

## Temps passé

- La fenêtre du compte-rendu a un bloc **Pointer le temps** : la durée (celle du rendez-vous, à ajuster), le projet et
  la tâche, les personnes. Chacune reçoit un **temps passé natif** de Dolibarr, donc visible et facturable depuis le
  projet. Il faut le droit natif de saisir du temps sur les tâches.
- Où va le temps :
  - sur le **projet du rendez-vous** s'il en a un : tâche « Interventions » quand le rendez-vous vient d'un devis signé,
    sinon tâche « Suivi commercial » (celle de ReedCRM quand il en a posé une) ;
  - sinon sur le projet **« Suivi commercial »** du tiers, créé au premier besoin, un seul par tiers. Le rendez-vous y
    est rangé.
- Le bloc est coché d'office pour le rendez-vous d'un tiers ou d'un projet. Il ne l'est pas pour une réunion interne, ni
  quand on reprend un compte-rendu déjà écrit sans temps.
- Le temps **suit le rendez-vous** : déplacé, allongé, supprimé, depuis le calendrier, un téléphone ou la fiche native.
  Une fois facturé, il ne bouge plus.
- Un temps déjà pointé par ReedCRM pour le même rendez-vous est repris, pas compté deux fois.
- **Temps et argent** (menu DoliCal) : par tiers et par projet, le temps passé dont le suivi commercial, le temps vendu
  (services des devis signés, selon la durée de leur fiche), le montant facturé HT et ce que rapporte une heure. La page
  liste aussi les rendez-vous terminés que l'on n'a pas pointés. Elle est réservée à qui peut voir tous les projets, tous
  les tiers et les factures.

## Synchronisation avec les téléphones (CalDAV)

- Fermée par défaut : un administrateur l'ouvre dans la configuration de DoliCal.
- Menu *Synchroniser mon téléphone* : l'adresse, l'identifiant, les étapes pour **DAVx⁵ (Android)**, **iPhone / iPad /
  Mac** et **Thunderbird**. Chacun y crée son **mot de passe de synchronisation** (affiché une fois, gardé haché dans
  son paramètre utilisateur `DOLICAL_CALDAV_PASSWORD`), le renouvelle ou désactive sa synchronisation. Le mot de passe
  Dolibarr n'ouvre pas CalDAV, et celui de synchronisation n'ouvre pas Dolibarr.
- **Connexion en un scan**, affichée une fois avec le mot de passe juste créé : un QR code pour **DAVx⁵**
  (`davx5://identifiant:motdepasse@serveur/…`, `caldav://` en http), qui s'ouvre avec la connexion remplie, et un QR code
  pour l'**iPhone / iPad**, lien d'un profil de configuration `.mobileconfig` (compte CalDAV complet : serveur,
  identifiant, mot de passe). Sur le téléphone lui-même, un bouton à la place du QR code, avant les valeurs à recopier.
  Le profil est servi par `public/caldavprofile.php`, sans session Dolibarr, **en HTTPS seulement**, **une seule fois** et
  pendant **10 minutes** ; un nouveau mot de passe ou la désactivation l'annulent. Entre-temps, le mot de passe attend
  dans le paramètre utilisateur `DOLICAL_CALDAV_PROFILE`, chiffré (AES-256-GCM) avec une clé que seul le lien porte.
  QR codes dessinés par la bibliothèque TCPDF livrée avec Dolibarr, sans service externe.
- Connexion protégée comme la page de connexion : hooks `beforeLoginAuthentication` et `afterLoginFailed` (modules de
  double authentification, de bannissement, de limitation), échecs dans les événements de sécurité, et au plus 5 échecs
  par identifiant et 20 par adresse en 15 minutes (réglable) : au-delà, même le bon mot de passe est refusé un moment.
- Refusée en http, sauf option « installation de test » de la configuration.
- Serveur CalDAV `dav/caldav.php`, sur la bibliothèque SabreDAV livrée avec Dolibarr. Dans les deux sens : créer,
  déplacer, renommer, supprimer un rendez-vous sur le téléphone met à jour l'événement natif ; accepter ou refuser
  une invitation remplit `answer_status` ; une alarme du téléphone devient un rappel, et inversement.
- Une répétition créée sur le téléphone devient une série native. Un rendez-vous refusé quitte le téléphone ;
  supprimer un rendez-vous dont on n'est qu'invité le refuse.
- Un rendez-vous d'un collègue dont on n'est qu'invité, sans le droit de modifier les événements des autres : le
  téléphone peut y répondre et y régler son alarme, mais un autre changement (titre, dates, lieu, disponibilité,
  description) est refusé (HTTP 403) et le téléphone le signale, comme dans le calendrier où le bouton « Modifier »
  n'apparaît pas.
- Les agendas de collègues choisis sur la page s'ajoutent, chacun avec sa couleur, avec les mêmes droits que dans le
  calendrier : modifiables avec le droit natif « Créer/modifier les événements des autres »
  (`agenda->allactions->create`), en lecture seule sinon. Un rendez-vous créé dans l'agenda d'un collègue lui
  appartient ; une suppression y demande le droit de supprimer ses événements (pas de refus à sa place) ; l'alarme du
  téléphone n'y devient pas un rappel (les rappels d'un collègue restent les siens).
- Déplacer un rendez-vous d'un agenda à l'autre sur le téléphone (PUT dans le nouveau puis DELETE dans l'ancien, ou
  MOVE) transfère l'événement natif, sans copie : la personne du nouvel agenda y participe (propriétaire si l'autre
  l'était), celle de l'ancien le quitte avec ses rappels. Le téléphone garde pour cela l'identifiant (`UID`) de
  l'événement ; les deux envois sont rapprochés pendant 15 minutes (fichier dans `documents/dolical/temp/caldav`).
  Un événement que Dolibarr connaît déjà, mis dans un agenda sous un autre nom de fichier (déplacé ainsi, ou copie
  qu'un autre calendrier du téléphone tenait d'une invitation ou d'un fichier importé), reste servi sous le nom que le
  téléphone lui a donné dans cet agenda : sinon le téléphone ne le retrouve pas et le retire. Ces noms sont retenus par
  personne et par agenda dans le paramètre utilisateur `DOLICAL_CALDAV_NAMES`.
- **Rappels du téléphone** : à côté de son agenda, une liste « Rappels de … » à son nom (`VTODO`) pour l'app Rappels
  de l'iPhone, Tasks.org ou jtx Board avec DAVx⁵. Chaque rappel est un événement natif du type « Rappel »
  (`AC_DOLICAL_TODO`, ajouté au dictionnaire des types à l'activation ou à la première synchronisation) : son échéance
  est la date de l'événement (aucune date sans échéance), coché il est réalisé (100 %), décoché à faire (0 %) ; la
  priorité et la description suivent, l'alerte devient un rappel de Dolibarr avant l'échéance. Seuls les événements de
  ce type vont dans la liste, ils quittent l'agenda ; les rappels réalisés depuis plus de 180 jours quittent la liste.
  Les listes des collègues dont l'agenda est synchronisé, avec les droits de leur agenda, seulement si la case
  « Ajouter aussi leurs listes de rappels » est cochée (paramètre utilisateur `DOLICAL_CALDAV_SHARED_REMINDERS`) :
  sinon le serveur ne les donne pas, même par leur adresse directe. Le téléphone ne crée pas d'autre liste
  (`MKCALENDAR` refusé) ; un rappel qui se répète sur le téléphone est gardé comme un seul rappel.
- Rien de nouveau n'est stocké : le nom de fichier et l'identifiant qu'un téléphone donne à un événement qu'il crée vont
  dans la référence externe de l'événement natif (`ref_ext = dav:<fichier>|<uid>`).
- Les rendez-vous des 180 derniers jours et tous ceux à venir, sans les événements automatiques ni les événements sans
  durée (note, e-mail consigné, signature, relance). Un événement sans durée créé sur le téléphone, importé ou qui fait
  partie d'une série reste. HTTPS indispensable en production (l'iPhone refuse un compte en http).
- Les relances de devis et de factures que la todo de ReedCRM place dans l'agenda quittent le téléphone d'une personne
  qui a coché « Masquer les relances ReedCRM » dans le calendrier, dans tous les agendas qu'elle synchronise ; le
  téléphone retire celles qu'il avait à la synchronisation suivante.

## Import d'un agenda (.ics)

- Menu *Importer un agenda* (et lien sous la liste des agendas du calendrier) : on envoie le fichier `.ics` exporté
  de **Nextcloud**, **Google Agenda**, **Outlook** ou **Thunderbird** ; la page rappelle où le trouver dans chacun.
- Les rendez-vous vont dans son propre agenda, ou dans celui d'un collègue avec le droit natif « créer les événements
  des autres ». Il faut le droit de créer des événements.
- Chaque rendez-vous est créé comme ceux d'un téléphone : alarme reprise en rappel, répétition transformée en série
  jusqu'à un an après aujourd'hui (au plus 366 dates, les plus récentes), dates supplémentaires (`RDATE`) comprises ;
  une date modifiée seule garde son titre, son lieu et sa description. Les rendez-vous annulés sont laissés de côté
  et aucun e-mail n'est envoyé. Statut « Non applicable » : un rendez-vous importé n'est ni à faire ni en retard.
- Une répétition plus fréquente que le jour (toutes les heures, plusieurs heures par jour…) n'est pas une série de
  l'agenda : le rendez-vous est gardé seul. Le fichier fait au plus 10 Mo et 5 000 rendez-vous (réglables).
- Ce que l'événement n'a pas de champ pour garder est ajouté sous sa description : titre ou lieu complet au-delà de
  128 caractères (`ActionComm::create()` les coupe), personnes introuvables ou sans adresse avec leur réponse,
  catégories, lien de visio absent de la description.
- Participants (organisateur compris), parmi les utilisateurs actifs et les contacts visibles : par leur e-mail (pour
  un utilisateur, le professionnel ou le personnel), sinon par leur nom — celui affiché par l'agenda, ou le
  « prenom.nom » de l'adresse — quand une seule personne le porte. Un nom d'un seul mot ne suffit pas.
- Réponses reprises : celle de la personne qui importe ou synchronise, et celle qu'un contact a donnée avec son
  adresse. Un collègue garde sa propre réponse (« en attente » s'il n'a pas répondu) : l'autre agenda ne répond pas
  pour lui, pas plus qu'un contact retrouvé par son seul nom.
- Tiers : celui qui a l'adresse d'un participant, sinon celui du premier contact retrouvé, sinon le seul tiers (e-mail
  ou site) du domaine des adresses extérieures, quand elles mènent toutes à lui. Les domaines des messageries grand
  public et ceux des utilisateurs de l'instance ne comptent pas.
- L'identifiant d'origine est gardé dans `ref_ext` (`dav:import-<personne>-<empreinte>.ics|<uid>`) : réimporter le
  même fichier ne recrée pas les rendez-vous déjà présents dans l'agenda de la personne, comme organisatrice ou
  participante. Qui peut modifier le rendez-vous lui ajoute (à toute la série) les participants et le tiers retrouvés
  depuis ; rien n'est retiré. Un simple invité le laisse tel quel.
- Le bilan liste les adresses de personnes introuvables : renseigner l'adresse sur la fiche puis réimporter les relie.
- Chaque import marque les événements qu'il crée (séries comprises) d'une même clé, dans le champ natif `import_key`.
  La page liste les 20 derniers imports dont il reste des événements (les siens et ceux faits dans son agenda ; tous
  avec le droit de supprimer les événements des autres) : *Supprimer cet import* efface d'un coup ses événements,
  comme la suppression native et sans prévenir les participants. Les participants ajoutés par une réimportation à des
  rendez-vous déjà présents ne sont pas retirés.

## L'adresse du calendrier

`dolicalindex.php` lit dans son adresse :

- `view` (`day`, `week`, `team`, `month`, `list`) et `users` (ids des personnes affichées, la clé négative d'un agenda
  d'équipe) : la vue et les personnes de cette ouverture (comme toujours, le navigateur les retient au prochain
  changement de vue, de filtre ou de personnes, pas à l'ouverture) ;
- `event=<id>` : le calendrier s'ouvre sur la période qui contient le début de l'événement, dans la vue qu'il aurait eue
  de toute façon (celle gardée par le navigateur, sinon la vue par défaut ; sur un téléphone la Semaine et l'Équipe
  deviennent la liste ; `view` l'emporte sur tout cela, téléphone compris). Les vues Jour et Semaine montrent son heure,
  le mois son mois, la liste les deux semaines de son jour. La date n'est pas gardée par le navigateur, et l'ouverture
  ne change ni la vue ni les personnes qu'il retient ;
- `card=0` : ne pas ouvrir la carte de l'événement (ouverte par défaut, accrochée à son bloc dans la grille, au centre
  quand il n'y est pas dessiné) ;
- `highlight=1` : estomper tous les autres événements, les siens restant normaux (tous ses blocs, il peut être dessiné
  dans plusieurs colonnes). Cela dure jusqu'au prochain clic dans le calendrier, ou jusqu'à un changement de période, de
  vue ou de personnes, et survit au rafraîchissement discret toutes les 2 minutes.

Quand l'événement est dans l'agenda de quelqu'un qui n'est pas affiché, une note au-dessus du calendrier le dit, avec un
bouton qui affiche cet agenda (comme une case cochée, le navigateur le garde) ; la carte s'ouvre tout de suite, au
centre, puis se pose sur le bloc une fois l'agenda affiché. La note ne nomme que des agendas que l'utilisateur peut
afficher ; quand l'événement n'est dans aucun d'eux, elle le dit sans nom (« aucun agenda que vous pouvez afficher »),
et la page ne reçoit le nom de personne d'autre. Une note le dit aussi quand l'événement tombe un week-end masqué par le
réglage, ou quand un filtre le masque. Dans le mois, un événement derrière « N de plus » n'est pas masqué par un filtre
: le « N de plus » de son jour est entouré. Un événement qui n'existe pas, que l'utilisateur ne peut pas lire, ou dont
un module refuse la carte (le crochet `doActions` du contexte `dolicalevent`, interrogé avec la vue `card` comme le fait
`ajax/event.php`), ne donne à la page aucune date ni aucun agenda : elle se comporte comme avant (la carte essaie, «
introuvable »). Ouvert depuis un mail de la messagerie (`inboxctx`) dont le mail contient des dates, le calendrier garde
la date du mail ; sans date dans le mail, il va à l'événement.

`card` et `highlight` ne sont lus que par cette page, jamais par le calendrier d'une autre page (voir plus bas).

## La liste des résultats de la recherche

Un réglage de la page de configuration (« Liste des résultats de la recherche », `DOLICAL_SEARCH_LIST`, désactivé par
défaut) ajoute, sous le champ de recherche du calendrier, la liste des événements qui correspondent. Le champ continue de
filtrer la période affichée, comme toujours ; sans le réglage, la page, sa configuration et la recherche sont ceux
d'avant, aucun script ni point d'accès de la liste n'est chargé.

- Deux groupes : les événements des agendas affichés (cochés), puis ceux des autres agendas que l'utilisateur peut
  afficher, agendas d'équipe compris. Un événement d'un agenda affiché n'est pas répété dans le second groupe.
- La liste cherche d'abord dans une fenêtre autour d'aujourd'hui : par défaut 12 mois avant et 12 mois après (réglage
  « Fenêtre de la liste de recherche », `DOLICAL_SEARCH_LIST_MONTHS`, de 1 à 120 mois, lu avec 12 par défaut, sans
  réactivation). Les bornes sont des intervalles sur `datep`, qui reste indexé. Un bouton « Chercher dans tout
  l'historique » en bas de la liste refait la même recherche sur toutes les dates ; il n'apparaît que lorsqu'il peut
  changer quelque chose (un groupe a moins de 20 événements et pas de ligne « il y en a d'autres » dans la fenêtre),
  se choisit aux flèches et à Entrée comme une ligne, et disparaît ensuite ; un nouveau texte repart de la fenêtre.
  À 0, la liste cherche toutes les dates d'un coup et le bouton n'existe pas (plus lent sur un grand agenda).
  `ajax/eventsearch.php` prend `scope` (`window` par défaut, `all` : valeur fixe). Un événement encore en cours,
  commencé avant la fenêtre de plus que le plus long événement, n'est trouvé que par le bouton.
- Dans chaque groupe, les événements à venir du plus proche au plus lointain, puis les passés du plus récent au plus
  ancien, 20 au plus, avec une ligne « Il y en a d'autres : précisez la recherche ». Un événement est à venir tant qu'il
  n'est pas fini. Chaque ligne donne la date et l'heure (ou « Toute la journée »), le titre, le tiers, et les agendas avec
  leur couleur.
- Un clic, ou Entrée après les flèches haut et bas (Échap ferme la liste), va à l'événement comme `?event=&highlight=1`
  (`calendar.gotoEvent()`) : sa date dans la vue courante, les autres événements estompés, sa carte ouverte. Un événement
  du second groupe passe par la note et son bouton d'affichage de l'agenda.
- La recherche de la liste commence à 2 caractères et lit 100 caractères au plus ; le champ filtre la période comme
  toujours, quelle que soit la longueur. Un événement en cours, commencé il y a plus longtemps que le plus long
  événement (`DOLICAL_LONGEST_EVENT_DAYS`), est rangé avec les passés.
- Mêmes champs et mêmes règles d'accès que la recherche de la période : titre, lieu, tiers, projet ; un événement privé
  d'un autre ne correspond jamais sur ce qu'il cache ; les filtres de la colonne de gauche (événements automatiques,
  relances, état, type) s'appliquent à la liste. `dolical_search_events()` interroge `dolical_fetch_events()` par pages
  de SQL (tri et limite en SQL), donc toute règle d'accès ajoutée à celui-ci vaut pour la liste.
- `ajax/eventsearch.php` ne rend, pour chaque événement, que ce que le calendrier en montre et ce dont
  `calendar.gotoEvent()` a besoin ; les agendas que l'utilisateur ne peut pas afficher n'y sont pas nommés. Il répond 404
  tant que le réglage est coupé.

## Un événement seul, dans une fenêtre

`view/dolical_event.php` montre un événement sans le calendrier : son formulaire (`action=create` avec les mêmes
paramètres que le calendrier : `socid`, `projectid`, `contactids`, `elements`, `start`, `end`, `allday` ; ou
`action=edit&id=`) ou sa fiche (`id=`). Seule, la page revient au calendrier après l'enregistrement ou à la fermeture.

Ouverte dans la fenêtre d'une autre page du même site (iframe), elle la prévient par `postMessage` (même origine) :
`{source: 'inbox-panel', action}` avec `title` (titre de la fenêtre), `dirty` (saisie non enregistrée, `on` et
`text`), `done` (enregistré ou supprimé, `message` à afficher) ou `close`.

**Volet agenda d'une messagerie** : une application qui offre le hook `inboxAgendaProvider` (contexte `inbox`) reçoit
de DoliCal les adresses de cette page pour créer un rendez-vous (tiers, contacts, projet et documents reconnus sur le
mail ouvert) et ouvrir un rendez-vous, et celle du calendrier pour tout voir. Rien n'est appelé sans cette application.

**Un rendez-vous en un clic depuis un mail** : quand le mail ouvert propose un rendez-vous, `js/dolical_inbox.js` ajoute une
ligne au-dessus de son texte (`module_parts['inboxcss']` pour ses styles). `ajax/mailline.php` lit les dates à venir du
mail avec le jeton à usage unique donné par la messagerie, et dit pour chacune si l'utilisateur est libre. La ligne
s'affiche si une date a une heure, ou si le mail parle d'un rendez-vous ; jamais pour une invitation, une lettre
d'information, ni dans les envoyés, brouillons, indésirables et la corbeille. Un clic sur une date (`action=plan`) crée
l'événement dans l'agenda de l'utilisateur ; une date sans heure ouvre le calendrier ce jour-là. Aucun contact n'est créé
et personne n'est prévenu : « Confirmer par mail » ouvre une réponse à relire. Un mail déjà lié à un événement à venir
l'affiche à la place des dates. « Annuler » n'est proposé que pour un rendez-vous calé depuis la page ouverte.

**Tout l'agenda depuis un mail** : DoliCal donne aussi à la messagerie un script (`module_parts['inboxjs']`,
`js/dolical_inbox.js`, sans jQuery). Quand DoliCal est l'agenda de son volet, le bouton « Ouvrir tout l'agenda » ouvre
le calendrier dans une fenêtre de la messagerie, avec le jeton du mail ouvert (`inboxctx`) et ce qu'elle y a reconnu
(`socid`, `contactids`, `projectid`, `elements`). Le calendrier s'ouvre sur la date à venir la plus proche écrite dans
le mail (vue Semaine, ou Jour sur un téléphone). Ses dates sont rappelées dans un bandeau au-dessus du calendrier et
hachurées dans la grille, derrière les événements : un créneau déjà pris se voit. Un clic sur une date, ou sur un autre
créneau, ouvre un nouvel événement rempli depuis le mail : titre, correspondants, Message-ID, tiers et documents. Sans
mail ouvert, le calendrier s'ouvre sur aujourd'hui. Quand DoliCal n'est pas l'agenda de la messagerie pour cet
utilisateur, le bouton garde son comportement.

**Ce que la messagerie sait faire** : ses hooks reçoivent `capabilities`, la liste de ce qu'elle sait faire. DoliCal
s'y adapte, jamais à son numéro de version ; une messagerie plus ancienne n'en donne aucun et garde le fonctionnement
d'avant :

- `agenda_create` : son « Créer > Événement » ouvre déjà cette page et relie le rendez-vous enregistré au mail ;
  l'action « Planifier un rendez-vous » n'est plus proposée, ce serait un second bouton pour la même chose ;
- `widgets` : le widget « Rendez-vous » (hook `inboxWidgets`) prend la place du bloc du même nom dans le bandeau.

**Planifier un rendez-vous depuis un mail** : avec le hook `inboxMailActions`, le mail ouvert reçoit l'action
« Planifier un rendez-vous ». Elle ouvre cette page avec le sujet du mail en titre (sans « Re: », « TR: »…), ses
correspondants en contacts (le contact de l'adresse s'il existe et qu'on peut le voir, sinon un nouveau contact
proposé, créé à l'enregistrement) et le Message-ID du mail gardé sur l'événement (`email_msgid`). L'adresse porte
seulement un jeton du mail (`inboxctx`, à usage unique) : la page lit le sujet, les adresses et le Message-ID auprès
de la messagerie, avec les droits de l'utilisateur, puis les passe au formulaire par POST. Ils ne sont écrits ni dans
l'adresse, ni dans l'historique du navigateur, ni dans les journaux du serveur web. Une messagerie sans ce jeton les
donne après le `#` de l'adresse, que le navigateur n'envoie jamais au serveur. La même page, ouverte par le
« Créer > Événement » de la messagerie, reçoit le jeton de la même façon.

**Invitations lues dans la messagerie** : avec le hook `inboxInviteEvent`, une invitation envoyée par DoliCal à un
utilisateur déjà participant est reconnue par son identifiant (`dolical-<entité>-<id>@<hôte>`, une série, ou
l'identifiant choisi par un téléphone) et par son organisateur. La messagerie affiche « Déjà dans votre agenda » au
lieu de proposer un ajout en double ; la réponse donnée depuis le mail est enregistrée comme par le lien de
l'invitation (réponse native, trace, organisateur prévenu).

**Rendez-vous avec le tiers du mail** : avec le hook `inboxMailPanels`, le bandeau du mail montre un bloc
« Rendez-vous » quand le tiers reconnu en a : le prochain, le dernier, et « Compte-rendu attendu » quand le dernier,
fini depuis moins de 30 jours, n'en a pas (le bouton ouvre sa fiche pour l'écrire). Seulement les rendez-vous que
l'utilisateur peut lire ; aucun bloc sans rendez-vous. Résumé lu par `ajax/meetings.php` (lecture seule).

**Widget « Rendez-vous »** : avec le hook `inboxWidgets`, la messagerie qui sait placer des widgets propose le même
résumé en widget (modèle « action » : une ligne par rendez-vous avec son jour et son titre, qui ouvre sa fiche, et le
bouton « Écrire le compte-rendu » quand il est attendu). Il s'affiche de lui-même, comme le bloc, et le remplace dans
les dispositions qui le contenaient ; absent quand le mail n'a pas de tiers ou pas de rendez-vous avec lui. Lu par
`ajax/meetings.php?format=widget`.

## Prise de rendez-vous en ligne

Une page publique, sans compte, où un client prend rendez-vous dans l'agenda d'une personne de l'entreprise : **un
lien par personne** (`public/booking.php?entity=<entité>&p=<clé>`). La clé est signée avec la clé de l'instance,
comme les liens d'invitation : l'identifiant de l'utilisateur n'apparaît nulle part, et le lien d'un collègue ne se
devine pas à partir du sien. Retirer une personne des personnes proposées ferme son lien. Quand le module Saturne est
activé, chaque lien a aussi son **lien court** (`saturne/s/?code`, créé une fois puis réutilisé, raccourci encore avec
`SATURNE_SHORT_URL_ROOT`). La page publique n'a pas l'en-tête de Dolibarr : le logo de la société s'il y en a un, rien
sinon (de même pour la page de réponse aux invitations). La page sans personne ne liste personne pour l'instant
(constante cachée `DOLICAL_BOOKING_HUB` à 1 pour afficher la liste des personnes proposées).

**Configuration** (onglet « Prise de rendez-vous en ligne ») : fermée par défaut. Elle garde ce qui vaut pour toute
l'entreprise :

- *Page publique et personnes* : ouverture de la page, personnes proposées, et un bouton vers la page de chacune ;
- *Sécurité* : adresses e-mail bloquées, code anti-robot, rendez-vous à venir par adresse e-mail, réservations par
  heure et par connexion ;
- *Avancé* : modèle du titre de l'événement, page de redirection après réservation, modèles d'e-mails.

**Réglages de chaque personne**, sur « Ma page de prise de rendez-vous » (sous la liste des agendas), sur le modèle des
rendez-vous de Nextcloud ; un administrateur règle celle d'un collègue depuis la configuration (bouton « Régler sa
page », ou le crayon à côté de son lien) :

- **Les sections** :
  - *Agendas et planification* : modèle hebdomadaire, types de rendez-vous (nom mis en forme, en texte simple dans le titre
    de l'événement et les e-mails, durée, lien de visio ou non, texte de détail mis en forme, affiché dans son bouton
    puis sur sa page), durée par défaut d'un créneau, tampons
    avant et après un rendez-vous, préavis minimum (2 heures par défaut), réservable jusqu'à N semaines (4 par
    défaut ; 5 semaines un lundi : jusqu'au lundi 35 jours plus tard, compris), agendas qui bloquent aussi les
    créneaux ;
  - *Informations de contact* : titre de la page, e-mail de l'organisateur, lieu, téléphone, présentation,
    photo Dolibarr ou Gravatar de la personne à la place de ses initiales (désactivé par défaut) ;
  - *E-mails et notifications* : e-mails au client (confirmation, annulation), e-mails à la personne (réservation,
    annulation), texte en plus de la confirmation, description en plus du `.ics` ;
  - *Paramètres du formulaire* : titre des créneaux, champ « Téléphone » (facultatif, obligatoire ou masqué), case de
    consentement (RGPD) ;
  - *Rappels* : rappels au client et leur texte en plus ;
  - *Visioconférence* : lien de visio, ou une salle Jitsi par rendez-vous.
- **Modèle hebdomadaire, propre à chaque personne** : les créneaux qu'elle propose chaque jour, posés dans une semaine
  type comme sur Nextcloud. Chacun règle le sien depuis « Ma page de prise de rendez-vous » ; l'administrateur règle
  celui d'un collègue depuis la page de celui-ci, ou l'icône calendrier à côté de son lien dans la configuration :
  - glisser dans une journée crée un créneau, un clic en crée un de la durée par défaut ;
  - un créneau se déplace (aussi vers un autre jour) et s'étire à la souris ; clic ou clic droit pour changer ses
    heures ou le supprimer ;
  - le menu « … » d'une journée ajoute une série de créneaux (début, durée, nombre), copie la journée vers d'autres
    jours ou la vide ;
  - deux créneaux d'un même jour ne se chevauchent pas.

Tant qu'une personne n'a pas enregistré le sien, elle a les créneaux communs d'avant (le modèle commun à tous, ou à
défaut les jours cochés et plages horaires découpés à la durée choisie, ou du lundi au vendredi 9 h – 12 h, 14 h –
18 h). L'ancienne adresse `admin/booking_template.php` ouvre son propre modèle.

Ces réglages étaient communs à tous avant. **Tant qu'une personne n'a pas enregistré les siens, les communs d'avant
valent pour elle** et s'affichent sur sa page ; une fois enregistrés, tous ses réglages sont les siens, même laissés
vides. La présentation se met en forme dans l'éditeur WYSIWYG de Dolibarr (gras, couleurs, listes, liens ; nettoyée de
tout script à l'enregistrement et à l'affichage). Les emojis sont gardés, même sur une base en latin1 : ils sont
enregistrés en entités numériques.

- **Le client** choisit un créneau libre de la semaine (semaines suivantes en flèches), puis donne son nom, son e-mail
  et, selon les réglages de la personne, son téléphone, sa société, un message et son consentement.
- **Créneaux libres** : les créneaux du modèle hebdomadaire, après le préavis et jusqu'au nombre de semaines choisi.
  Sont écartés les créneaux pris, tampons compris, par un événement de la personne (organisatrice ou invitée, sauf si
  elle l'a refusé ; les événements automatiques ne comptent pas), ses congés validés (module Congés) et les jours
  fériés du pays de l'entreprise. Un événement marqué *disponible* qui dure une journée ou plus ne bloque pas (journée
  de télétravail, tâche étalée sur des semaines) ; plus court, il bloque même marqué disponible.
- **Le rendez-vous** est un événement natif de type « Rendez-vous », de la durée de son créneau, dans l'agenda de la
  personne, avec le rappel par défaut, son lieu et le titre de la configuration. Le client devient un contact (retrouvé
  par son e-mail, sinon créé et rattaché au tiers du domaine de son adresse quand il n'y en a qu'un), participant avec
  la réponse « acceptée » ; ses coordonnées, son message et le texte du consentement accepté sont dans la description.
- **E-mails** : le client reçoit la confirmation avec le `.ics` et un lien signé (comme celui d'une invitation) pour
  revoir ou **annuler** son rendez-vous ; la personne reçoit « Nouveau rendez-vous », avec la réponse directe au
  client. Le client répond à l'e-mail de l'organisateur choisi par la personne, à défaut au sien. Le texte
  de la confirmation est modifiable (modèle « DoliCal – Confirmation d'un rendez-vous pris en ligne »,
  `__DOLICAL_ANSWER_LINK__` étant le lien du client). Déplacer ou supprimer le rendez-vous dans le calendrier prévient
  le client comme un invité, sous le titre de sa page et avec le lien de son rendez-vous.
- **Rappels au client** : 1 semaine, 2 jours, 1 jour, 2 heures, 1 heure avant (aucun par défaut). La tâche planifiée
  « Rappels des rendez-vous en ligne » (toutes les 15 minutes, module Travaux planifiés) envoie au client un e-mail
  avec la date, la visio et le lien pour annuler. Un rappel dont l'heure était passée quand le rendez-vous a été pris
  n'est pas envoyé ; plusieurs dus d'un coup (tâche arrêtée un moment) n'en font qu'un. Modèle modifiable « DoliCal –
  Rappel d'un rendez-vous pris en ligne » ; chaque envoi laisse une trace `AC_DOLICAL_BOOKREMIND` sur le rendez-vous.
- **Visio** : le lien de la personne (« Ma page de prise de rendez-vous »), ou une salle Jitsi nouvelle par rendez-vous
  (au nom de la page et de la date, suivie d'une partie aléatoire) quand elle le demande. Il est mis sur chaque rendez-vous pris et envoyé dans la confirmation (« Rejoindre la
  visio », et dans le `.ics`). Pour un seul rendez-vous, le champ « Lien de visio » du formulaire le change :
  enregistré avec « Prévenir les invités de ce changement » activé, le client reçoit l'e-mail « Lien de la visio ».
- **Annulation par le client** : l'événement est supprimé, le créneau se libère, la personne est prévenue, le client
  reçoit le `.ics` qui retire le rendez-vous de son agenda, et une trace reste dans l'historique du contact.
- **Protections** :
  - deux visiteurs sur le même créneau : le second est renvoyé aux créneaux ;
  - un double envoi rend le même rendez-vous ;
  - formulaire signé, refusé s'il est renvoyé en moins de 2 secondes ou après 2 heures, champ piège pour les robots ;
  - adresses bloquées, rendez-vous à venir par adresse e-mail et réservations par heure et par adresse IP limités ;
  - code anti-robot de Dolibarr en option.


## Où sont stockées les données

| Donnée | Stockage natif |
| --- | --- |
| Événement | `llx_actioncomm` |
| Collègues et contacts invités, réponses | `llx_actioncomm_resources` (`user`, `socpeople`, `answer_status`) |
| Agendas d'équipe | table `llx_dolical_agenda` (nom, couleur) |
| Blocs des interventions | table `llx_dolical_intervention` (ligne du devis, durée, événement) ; chaque bloc posé est un événement natif lié au devis |
| Événement d'un agenda d'équipe | `llx_actioncomm_resources` (`dolical_agenda`, id de l'agenda) ; `fk_user_action` vide |
| Premier document lié | `llx_actioncomm.fk_element` / `elementtype` (onglet *Événements* du document) |
| Autres documents liés | `llx_element_element` (type `action`) |
| Pièces jointes | `documents/agenda/<id>` + index ECM |
| Rappels | `llx_actioncomm_reminder` |
| Série | `llx_actioncomm.recurid`, `recurrule`, `recurdateend` |
| Compte-rendu | champ complémentaire `dolical_report` de l'événement |
| Temps d'un rendez-vous | `llx_element_time` (tâche de projet), relié par la table `llx_dolical_event_time` (événement, personne, temps) |
| Projet « Suivi commercial » d'un tiers | `llx_projet.ref_ext` = `DOLICAL_COMMERCIAL` |
| Lien de visio | champ complémentaire `dolical_visio` de l'événement (le lieu natif ne tient que 128 caractères) |
| Événement créé sur un téléphone | `llx_actioncomm.ref_ext` : `dav:` + nom du fichier + `\|` + identifiant |
| Import d'un agenda (.ics) | `llx_actioncomm.import_key` : même clé pour tous les événements d'un import |
| Rendez-vous pris en ligne | `llx_actioncomm.ref_ext` = `dolical-booking` ; le client est un contact natif |
| Réglages de la page d'une personne | paramètres utilisateur `DOLICAL_BOOKING_*` ; sans eux, les constantes du même nom d'avant, communes à tous. Textes en entités numériques pour les emojis |
| Modèle hebdomadaire des créneaux | paramètre utilisateur `DOLICAL_BOOKING_SLOTS` : `{"<jour ISO>": [[début en minutes, durée en minutes], …]}` (`{}` : aucun créneau) ; sans lui, la constante du même nom d'avant |
| Agendas qui bloquent les créneaux | paramètre utilisateur `DOLICAL_BOOKING_AGENDAS` : ids d'utilisateurs séparés par des virgules, un agenda d'équipe par l'opposé de son id ; sans lui, la constante et le paramètre utilisateur `DOLICAL_BOOKING_CONFLICT_USERS` d'avant |
| Réglages communs de la prise de rendez-vous | constantes `DOLICAL_BOOKING_*` de l'entité |
| Lien court d'une page (avec Saturne) | table de Saturne `llx_saturne_object_redirection` |
| Réservations récentes par adresse IP | `documents/dolical/temp/booking/` (quelques octets, oubliés après une heure) |
| Agendas de collègues synchronisés | paramètre utilisateur `DOLICAL_CALDAV_SHARED` (un agenda d'équipe par l'opposé de son id) |
| Rappels du téléphone (`VTODO`) | événements natifs du type `AC_DOLICAL_TODO` (`llx_c_actioncomm`) |
| Couleurs choisies pour les autres | paramètre utilisateur `DOLICAL_COLORS` (`{"id": "rrggbb"}`, un agenda d'équipe par l'opposé de son id) |
| Relances ReedCRM masquées | paramètre utilisateur `DOLICAL_HIDE_RELAUNCHES` (`1`) ; les relances sont les événements de code `AC_REEDCRM_PROPAL_RELAUNCH` et `AC_REEDCRM_INVOICE_RELAUNCH` |

## Droits

Ceux du module Agenda : lire / créer / supprimer *mes* événements ou *ceux de tous*. Le module ajoute « Consulter
DoliCal », l'accès à sa page de configuration, et « Écrire le compte-rendu » : un participant qui ne peut pas modifier
l'événement écrit son compte-rendu et y joint des fichiers avec ce droit (donné d'office aux nouveaux utilisateurs ;
réactiver le module pour le voir, puis l'accorder aux utilisateurs existants qui en ont besoin).

Sur la carte d'un événement, l'e-mail et le téléphone d'un contact ne s'affichent qu'avec le droit de lire ce contact,
ceux d'un utilisateur avec le droit de lire les utilisateurs, comme sur leurs fiches natives.

## Limites

Constantes facultatives (*Configuration > Divers*), 0 pour lever une limite :

| Constante | Par défaut | Rôle |
| --- | --- | --- |
| `DOLICAL_MAIL_RESEND_DELAY` | 10 | Minutes avant de renvoyer une invitation ou une relance à la même personne |
| `DOLICAL_MAIL_MAX_PER_EVENT` | 50 | E-mails par heure qu'une personne envoie pour un même événement |
| `DOLICAL_MAIL_MAX_PER_USER` | 200 | E-mails par heure qu'une personne envoie depuis le calendrier, tous événements confondus |
| `DOLICAL_ANSWER_MAIL_DELAY` | 10 | Minutes entre deux e-mails à l'organisateur pour les réponses d'une même personne |
| `DOLICAL_INVITATION_VALIDITY` | 30 | Jours pendant lesquels le lien d'invitation reste lisible après l'événement |
| `DOLICAL_IMPORT_MAX_SIZE` | 10240 | Taille maximale d'un fichier importé, en Ko (dans la limite du serveur) |
| `DOLICAL_IMPORT_MAX_EVENTS` | 5000 | Rendez-vous lus au plus dans un fichier importé |
| `DOLICAL_IMPORT_TIME_LIMIT` | 600 | Durée maximale d'un import ou de sa suppression, en secondes |
| `DOLICAL_CALDAV_MAX_FAILS_LOGIN` | 5 | Échecs de connexion CalDAV permis par identifiant dans la fenêtre |
| `DOLICAL_CALDAV_MAX_FAILS_IP` | 20 | Échecs de connexion CalDAV permis par adresse IP dans la fenêtre |
| `DOLICAL_CALDAV_FAIL_WINDOW` | 15 | Fenêtre des échecs CalDAV, en minutes |
| `DOLICAL_BOOKING_HUB` | 0 | 1 : la page de prise de rendez-vous sans personne liste les personnes proposées |

## Pour les autres modules

DoliCal donne aux autres modules les points d'entrée de l'agenda de Dolibarr, sous deux contextes à lui. Un module les
déclare dans `module_parts['hooks']` de son descripteur (puis se réactive, Dolibarr ne relisant les contextes qu'à
l'activation).

| Contexte | Pages | Hooks |
| --- | --- | --- |
| `dolicalcalendar` | `dolicalindex.php`, `ajax/events.php`, `ajax/eventsearch.php` | `addHtmlHeader`, `printFieldListFrom`, `printFieldListWhere`, `completeDolicalEvents` |
| `dolicalevent` | `view/dolical_event.php`, `ajax/event.php` | `addHtmlHeader`, `doActions`, `formObjectOptions`, `addMoreActionsButtons` |

- **Scripts et styles** : `addHtmlHeader` sur le calendrier et sur la page d'un événement seul.
- **Événements lus** : `printFieldListFrom` et `printFieldListWhere` complètent la requête du calendrier comme dans
  l'agenda de Dolibarr (`llx_actioncomm as a`), la condition commençant par ` AND ` ; une jointure ne doit pas
  multiplier les lignes. Paramètres : `start` et `end` (timestamps), `userIds`, `filters`. Pour la liste des résultats de
  la recherche (`ajax/eventsearch.php`), il n'y a pas de période : `start` et `end` valent tous deux la date à partir de
  laquelle la page est lue, et `page` donne `direction` (`upcoming` ou `past`) et `from` ; `page` est absent du
  calendrier.
- **Événements complétés** : `completeDolicalEvents` reçoit dans `$parameters['events']`, par référence, les événements
  indexés par leur id. `cssClass` ajoute des classes CSS à l'événement dans toutes les vues (noms simples : lettres,
  chiffres, `-` et `_`) ; les autres clés arrivent telles quelles au navigateur.
- **Actions** : `doActions` passe avant toute vue et toute action de `ajax/event.php` (`$action` vaut `save`, `move`,
  `delete`…, vide pour une vue ; `$object` est l'événement, neuf quand il n'existe pas encore). Un retour négatif arrête
  avec l'erreur du module ; un retour positif veut dire que le module a répondu seul, et son `results` part en JSON :
  un module y ajoute ses propres actions, envoyées en POST avec le jeton (`window.dolical.util.post`). Ce qui suit
  l'enregistrement passe par les triggers de l'événement (`ACTIONCOMM_CREATE`, `ACTIONCOMM_MODIFY`).
- **Formulaire** : `formObjectOptions` (`$parameters['view']` vaut `form`, `$action` vaut `create` ou `edit`) affiche
  ses champs après ceux de DoliCal ; ils partent avec le formulaire.
- **Fiche** : `formObjectOptions` (`view` vaut `card`, `$action` vaut `view`) affiche ce qu'il veut avant le pied de la
  fiche ; `addMoreActionsButtons` ajoute ses actions au menu « … » : des liens, ou des boutons de classe
  `dolical-card__action` avec un `data-action` à lui, que la fiche ne traite pas.
- **Événements jQuery** sur `document` : `dolical:loaded` (événements du calendrier chargés), `dolical:changed` (un
  événement enregistré, déplacé ou supprimé, avec son id quand il y en a un), `dolical:formopen` (formulaire affiché,
  avec sa fenêtre et ses paramètres d'ouverture), `dolical:cardopen` (fiche affichée, avec l'id et la fiche).

## Le calendrier dans la page d'un autre module

Une page d'un autre module affiche le calendrier où elle veut, à la place d'une iframe :

```php
dol_include_once('/dolical/lib/dolical_event.lib.php');

$assets = dolical_calendar_assets();
llxHeader('', $title, '', '', 0, 0, $assets['js'], $assets['css']);
// La page : une liste, une fiche…
dolical_print_calendar($user, ['height' => '720px', 'view' => 'week', 'users' => [$user->id]]);
llxFooter();
```

- Options, toutes facultatives : `height` (hauteur CSS en `px`, `vh`, `dvh`, `em` ou `rem`, `80vh` par défaut), `view`
  (`day`, `week`, `team`, `month` ou `list`), `users` (ids des personnes affichées, parmi celles que l'utilisateur peut
  voir).
- Sans le module, sans les droits de lecture du calendrier ou pour un utilisateur externe, rien n'est affiché : la
  fonction rend `false` et la page continue sans lui.
- Le calendrier ne lit rien de l'adresse, dont les paramètres sont ceux de la page (`?view=`, `?users=`, `?event=`,
  `?action=create`, `socid`…). Ses choix (vue, personnes, filtres) sont gardés à part de ceux de la page de DoliCal.
- Les touches restent à la page : elles vont au calendrier après un clic dessus, et reviennent à la page après un clic
  ailleurs.
- La page ne reçoit pas le contexte `dolicalcalendar`, qui ferait passer les hooks de lecture des événements dans ses
  propres requêtes. Ces hooks restent appelés par `ajax/events.php`, et ceux de `dolicalevent` par `ajax/event.php`.

## Déposer dans le calendrier un élément venu d'ailleurs

Un élément glissé depuis la page qui affiche le calendrier, ou depuis une autre fenêtre du même navigateur (double
écran), devient un rendez-vous. Déposé sur une case, il ouvre le formulaire d'un nouvel événement à l'heure et pour la
personne de la case, rempli de ce qu'il apporte. Il porte ses données sous le type `application/x-dolical-event`, en
JSON :

```js
row.addEventListener('dragstart', function(event) {
  event.dataTransfer.setData('application/x-dolical-event', JSON.stringify({
    label: 'Intervention chez Dupont',
    type_code: 'AC_RDV',
    duration: 90,
    users: [3, 7],
    socid: 12,
    projectid: 4,
    contactids: [25],
    elements: ['ticket:45'],
    location: '12 rue des Lilas, Lyon',
    note: 'Apporter le devis',
    extra: {mymodule_row: 45}
  }));
  // The duration, readable while it passes over the calendar
  event.dataTransfer.setData('application/x-dolical-duration-90', '90');
});
```

- Pendant le survol, le créneau sous le pointeur est dessiné comme la sélection d'un nouvel événement. Le navigateur ne
  montre alors que les types des données, pas leur contenu : pour que le créneau ait la durée de l'élément, l'élément
  ajoute le type `application/x-dolical-duration-<minutes>` (par exemple
  `event.dataTransfer.setData('application/x-dolical-duration-90', '90')`), sinon c'est la durée par défaut. Le pointeur
  et l'image glissée couvrant le créneau, son heure de début s'affiche aussi dans la colonne des heures, et son jour (ou
  sa personne) dans l'en-tête. Le créneau commençant au pointeur et descendant, une petite image placée au-dessus
  du pointeur (`setDragImage()`) le laisse voir, mieux qu'une ligne entière de liste.
- Toutes les clés sont facultatives. `duration` en minutes, sinon la durée par défaut ; `users` : les collègues invités,
  le propriétaire étant la personne de la colonne ; `elements` : les documents liés, en `type:id` ; `type_code` quand
  les types d'événements sont utilisés. Le formulaire les vérifie comme une saisie : un tiers, un projet, un contact
  ou un document que l'utilisateur ne peut pas voir est écarté, comme un collègue qu'il ne peut pas afficher.
- `extra` : les données du module, rendues à son hook `formObjectOptions` (`$parameters['extra']`) pour ses champs.
  Elles viennent du navigateur : le module les vérifie.
- Avant l'ouverture du formulaire, l'événement jQuery `dolical:drop` (paramètres du formulaire, élément) laisse un
  module les changer, ou refuser le dépôt par `preventDefault()` : pas de formulaire, et la page de l'élément reçoit
  `dropcancelled` comme pour un formulaire fermé.
- Une fois le formulaire enregistré ou fermé, la page de l'élément est prévenue par un message du canal
  `BroadcastChannel('dolical')` : `{type: 'dropsaved', id, item}` ou `{type: 'dropcancelled', id: 0, item}`. Le canal le
  livre dans une autre fenêtre comme dans la page du calendrier : l'écouter suffit dans les deux cas. Dans la page du
  calendrier, les événements jQuery `dolical:dropsaved` (id de l'événement, élément) et `dolical:dropcancelled`
  (0, élément) disent la même chose : une page écoute l'un ou l'autre, pas les deux.
- Le calendrier annonce aussi chacun de ses changements sur ce canal (`{type: 'changed', id}`) : un autre calendrier
  ouvert se recharge.

Les données d'un glisser-déposer ne passent d'une fenêtre à l'autre qu'à l'intérieur d'un même navigateur.

## Prérequis

Dolibarr 23 ou 24, modules Agenda et Tiers. Aucun module externe.

## Style et scripts

Le style est dans `css/dolical.css`, les scripts dans `js/dolical.js` et `js/modules/`. Ils sont chargés tels quels,
sans compilation ; leur adresse porte la date du fichier, les navigateurs reprennent donc une version modifiée.
