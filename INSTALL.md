# Installation — EMC-Mediatheque

## 1. Prerequis

- Git
- Docker Desktop
- Docker Compose

## 2. Recuperer le projet

```bash
git clone https://github.com/Laila2345/EMC-Mediatheque.git
cd EMC-Mediatheque
```

## 3. Configurer l'environnement

Copier le fichier exemple :

```powershell
Copy-Item .env.example .env
```

(sous Linux ou macOS : `cp .env.example .env`)

Les valeurs de `.env.example` fonctionnent telles quelles en local. Pour un usage réel, remplacer au minimum `APP_SECRET` et les mots de passe MySQL.

## 4. Lancer l'application (une seule commande)

```bash
docker compose up -d --build
```

Au démarrage, le conteneur de l'application fait automatiquement, dans cet ordre (script `docker/php/entrypoint.sh`) :

1. installation des dépendances PHP si le dossier `vendor/` est absent ;
2. application des migrations Doctrine ;
3. chargement des données de démonstration **si la base ne contient encore aucun compte** (une base existante n'est jamais vidée) ;
4. démarrage d'Apache.

Le premier démarrage peut prendre plusieurs minutes (téléchargement des images et des dépendances). Pour suivre l'avancement :

```bash
docker compose logs -f app
```

L'application est prête quand le journal affiche `apache2 -D FOREGROUND` ou une ligne Apache équivalente.

La même commande démarre aussi :

- `mailpit` : boîte de réception de développement qui capture les emails envoyés (réservation disponible) ;
- `scheduler` : lance toutes les heures la tâche `app:circulation:update` (retards, réservations expirées, file d'attente).

## 5. Commandes manuelles (facultatif)

Les étapes automatiques peuvent aussi être lancées à la main :

```bash
docker compose exec app composer install
docker compose exec app php bin/console doctrine:migrations:migrate --no-interaction
docker compose exec app php bin/console doctrine:fixtures:load --no-interaction
```

Attention : `doctrine:fixtures:load` vide la base avant de la remplir.

## 6. Repartir d'une base neuve

```bash
docker compose down -v
docker compose up -d --build
```

## 7. Accéder à l'application

Ouvrir dans le navigateur :

- application : http://localhost:8000 (connexion : http://localhost:8000/login)
- emails envoyés par l'application (Mailpit) : http://localhost:8025

## 8. Comptes de démonstration

| Rôle | E-mail | Mot de passe |
|---|---|---|
| Administrateur | admin@example.com | Mediatheque2026!Admin |
| Bibliothécaire | bibliothecaire@example.com | Biblio2026!Demo |
| Membre | membre001@example.com | Membre2026!Demo |

Les mots de passe correspondent aux variables DEMO_* configurées dans le fichier .env.

## 9. Lancer les tests

Les tests unitaires n'ont pas besoin de base. Le test d'intégration des prêts simultanés utilise une base MySQL de test (`mediatheque_test`), créée automatiquement au premier démarrage du conteneur MySQL par `docker/mysql/init/01-create-test-database.sh`.

```bash
docker compose exec app php bin/phpunit
```

Si le projet avait déjà été installé avant l'ajout de ce script, la base de test n'existe pas encore : recréer le volume MySQL (les données de démonstration sont rechargées automatiquement au redémarrage) :

```bash
docker compose down -v
docker compose up -d --build
```

## 10. Arrêter l'application

```bash
docker compose down
```

Pour arrêter les conteneurs sans supprimer les données MySQL, ne pas ajouter l'option -v.

## 11. Dépannage courant

| Problème | Cause probable | Solution |
|---|---|---|
| `Environment variable not found: "DEFAULT_URI"` | `.env` créé à partir d'un ancien `.env.example` | Ajouter `DEFAULT_URI=http://localhost:8000` dans `.env` |
| `DEMO_..._PASSWORD doit être définie` au chargement des données | Mots de passe de démonstration vides dans `.env` | Renseigner les trois variables `DEMO_*` (voir `.env.example`), puis `docker compose restart app` |
| Le test d'intégration échoue avec `Access denied` ou `Unknown database 'mediatheque_test'` | Volume MySQL créé avant le script de la base de test | `docker compose down -v` puis `docker compose up -d --build` |
| `SQLSTATE[HY000] [2002] Connection refused` | MySQL pas encore prêt | Attendre que `docker compose ps` affiche `healthy`, puis relancer |
| L'application ne répond pas juste après `docker compose up` | Premier démarrage en cours (dépendances, migrations, données) | Suivre `docker compose logs -f app` et attendre la fin |
