# Décisions de conception — Réseau de médiathèques

**Date : 2 décembre 2026**

## 1. Deux éditions d'un même roman sont-elles la même œuvre ?

**Décision : oui, si elles représentent le même contenu intellectuel.**

Une œuvre représente le contenu intellectuel indépendamment de sa publication. Plusieurs éditions peuvent donc être rattachées à une même œuvre.

Chaque édition possède ses propres informations : ISBN, éditeur, année de publication, langue et format.

Une adaptation qui constitue une nouvelle création intellectuelle sera représentée comme une œuvre distincte.

**Justification :** cette séparation évite de dupliquer les œuvres dans le catalogue et permet de regrouper les différentes éditions d'un même contenu.

## 2. Un adhérent peut-il réserver un document disponible uniquement dans l'autre site ?

**Décision : oui.**

Le réseau possède un catalogue commun. Un adhérent peut réserver une édition et choisir son site de retrait.

Si un exemplaire est disponible uniquement dans l'autre médiathèque, un transfert intersite peut être organisé vers le site de retrait.

**Justification :** cette règle permet de mutualiser les collections des deux établissements et d'améliorer le service aux adhérents.

## 3. Combien de temps un document réservé reste-t-il mis de côté ?

**Décision : 48 heures après la notification de disponibilité à l'adhérent.**

À l'expiration de ce délai, la réservation passe au statut expiré. Le prochain adhérent de la file d'attente peut alors être servi.

**Justification :** ce délai laisse à l'adhérent le temps de venir récupérer le document tout en évitant de bloquer inutilement les exemplaires.

## 4. Comment représenter les auteurs multiples, les traducteurs et les illustrateurs ?

**Décision : utiliser une entité Contributor et des associations portant un rôle.**

Une œuvre peut être associée à plusieurs contributeurs. Les rôles possibles comprennent notamment auteur, traducteur et illustrateur.

Les crédits propres à une édition peuvent également être enregistrés au niveau de cette édition.

**Justification :** cette conception permet de représenter les collaborations et les différents rôles sans limiter le catalogue à un seul auteur.

## 5. Que faire lorsque Open Library renvoie des données incomplètes ou différentes du catalogue ?

**Décision : utiliser Open Library comme source de préremplissage, avec validation humaine.**

- Les informations absentes restent non renseignées jusqu'à leur vérification.
- Les données déjà présentes dans le catalogue ne sont pas écrasées automatiquement.
- Le bibliothécaire peut comparer les informations et choisir de les compléter ou de les corriger.
- Les identifiants externes utiles sont conservés pour retrouver la fiche source.

**Justification :** les données externes peuvent être incomplètes ou différentes de celles validées par le réseau. La validation humaine protège la qualité et la cohérence du catalogue.

## 6. Règles complémentaires

- Les réservations sont traitées dans l'ordre chronologique.
- Une prolongation est autorisée uniquement si aucune réservation en attente ne concerne l'édition.
- Un exemplaire ne peut avoir qu'un seul emprunt actif à la fois.
- Les pénalités et les transferts sont historisés.
- Les règles de prêt dépendent de la formule d'abonnement applicable au moment de l'emprunt.

## 7. Corrections après le retour d'évaluation (4 décembre 2026)

### 7.1 Prêts simultanés du même exemplaire

**Constat :** la règle « un seul emprunt actif par exemplaire » n'était vérifiée que sur l'objet chargé en mémoire, avant la transaction et sans verrou. Deux demandes de prêt arrivant en même temps lisaient toutes les deux le statut `DISPONIBLE` et créaient deux prêts.

**Décision : verrou pessimiste sur l'exemplaire dans la transaction de prêt.**

- `LoanManager::createLoan()` ouvre la transaction, puis relit l'exemplaire avec `refresh($copy, LockMode::PESSIMISTIC_WRITE)` (`SELECT ... FOR UPDATE`).
- Le statut est revérifié sur cette lecture verrouillée. La seconde demande attend la fin de la première, voit `LOUE` et est refusée.
- La vérification rapide avant la transaction est conservée pour renvoyer immédiatement une erreur dans les cas simples.

**Pourquoi un verrou pessimiste plutôt qu'optimiste :** un prêt est une opération courte et les conflits sur un même exemplaire sont rares. Le verrou garantit un refus clair (« Exemplaire indisponible. ») au lieu d'une exception de version à traduire, et ne demande pas de modifier le schéma.

**Preuve :** `tests/Integration/ConcurrentLoanTest.php`, sur une vraie base MySQL, avec deux connexions indépendantes qui lisent toutes les deux l'exemplaire `DISPONIBLE` avant le premier prêt. Ce test échoue sur la version précédente du code (deux prêts créés) et passe avec le verrou (un seul prêt actif).

### 7.2 Installation

- `DEFAULT_URI`, lue par `config/packages/routing.yaml`, manquait dans `.env.example` : les commandes console échouaient sur une installation neuve. Variable ajoutée à `.env.example` et à `compose.yaml`.
- `--group=default` ne chargeait aucune donnée : aucune fixture n'appartenait à ce groupe. Toutes les fixtures sont désormais dans le groupe `default`, et `DemoAccountsFixtures` déclare ses dépendances. Une seule commande charge toutes les données.
- Une base `mediatheque_test` est créée au premier démarrage de MySQL pour les tests d'intégration.

## 8. Circulation dans l'interface et file d'attente (5 décembre 2026)

### 8.1 Toutes les opérations de circulation passent par LoanManager

**Constat :** les règles étaient testées dans `LoanManager`, mais l'interface ne les appelait pas toutes. Un emprunt créé depuis le back-office EasyAdmin était enregistré directement, sans vérifier l'abonnement, la limite d'emprunts, la disponibilité ni le verrou ; la prolongation et la déclaration perdu/abîmé n'avaient pas d'écran.

**Décision :**

- l'espace bibliothécaire propose « Nouvel emprunt », « Prolonger », « Perdu » et « Abîmé », qui appellent `LoanManager` ;
- dans EasyAdmin, les emprunts et réservations sont en lecture seule (création, modification et suppression désactivées) ;
- les adhérents réservent une édition et annulent leurs réservations depuis leur espace.

**Justification :** une règle métier n'est garantie que si elle ne peut pas être contournée. Un seul point d'entrée pour la circulation évite qu'un écran oublie une vérification.

### 8.2 Priorité au réservant notifié

**Constat :** au retour, le premier réservant était bien notifié, mais n'importe quel adhérent pouvait encore emprunter l'exemplaire mis de côté.

**Décision :** lors d'un emprunt, les réservations notifiées et non expirées de l'édition sont relues en base, dans la transaction. Si le nombre d'exemplaires disponibles ne dépasse pas le nombre de mises de côté pour d'autres adhérents, l'emprunt est refusé. Si l'emprunteur est lui-même le réservant notifié, sa réservation passe au statut `HONOREE`. Une réservation annulée alors qu'elle était notifiée libère l'exemplaire pour le suivant de la file.

**Hypothèse :** la mise de côté porte sur l'édition, pas sur un exemplaire précis. Avec plusieurs exemplaires disponibles, les adhérents non réservants peuvent emprunter les exemplaires en surplus.

### 8.3 Exemplaire perdu ou abîmé pendant un emprunt

**Décision :** au retour d'un emprunt dont l'exemplaire a été déclaré perdu ou abîmé, l'emprunt est clôturé mais l'exemplaire garde son statut et ne sert pas la file de réservations.

### 8.4 Installation en une commande

**Décision :** un script de démarrage (`docker/php/entrypoint.sh`) installe les dépendances, applique les migrations et charge les données de démonstration uniquement si la base ne contient aucun compte. `docker compose up -d --build` suffit après la copie de `.env.example`.

**Justification :** l'énoncé demande une installation en une seule commande, et une base existante ne doit jamais être vidée par un simple redémarrage.

## 9. Compléments du 5 décembre 2026 (suite)

### 9.1 Une mise de côté par exemplaire disponible

**Constat :** en vérifiant l'application, une réservation est restée « en attente » alors que deux exemplaires étaient libres : seul le premier de la file était servi.

**Décision :** à la réservation et lors de la tâche planifiée, autant de réservations sont notifiées qu'il y a d'exemplaires disponibles, dans l'ordre d'arrivée.

### 9.2 Transferts entre médiathèques

**Décision :** `TransferManager` gère le cycle DEMANDE → EN_TRANSIT → RECU (annulation possible tant que l'exemplaire n'est pas expédié). Pendant le transit, l'exemplaire a le statut `EN_TRANSIT` et ne peut pas être prêté. À la réception, il rejoint le site de destination et sert la file de réservations. L'écran propose les réservations « à retirer » dont le site de retrait n'a aucun exemplaire disponible ni en route.

**Hypothèse :** le délai de 48 h court dès la notification, même si un transfert est nécessaire. Un délai qui ne démarre qu'à l'arrivée de l'exemplaire serait une évolution possible.

### 9.3 Amendes réglées au comptoir

**Décision :** le bibliothécaire encaisse une amende (statut `PAYEE`, date de paiement enregistrée). Une amende impayée n'empêche pas d'emprunter : le sujet ne l'impose pas, et ce choix évite de bloquer un adhérent pour quelques dirhams. La règle pourrait être ajoutée dans `LoanManager::createLoan`.

### 9.4 Tâche planifiée et emails

**Décision :** la commande `app:circulation:update` passe les emprunts échus en retard, fait expirer les mises de côté et sert la file. Le service `scheduler` de `compose.yaml` la lance toutes les heures (un cron jouerait ce rôle en production). Quand une réservation est notifiée, `ReservationNotifier` envoie un email ; un échec d'envoi est journalisé sans bloquer la circulation. En développement, Mailpit capture les emails (http://localhost:8025).
