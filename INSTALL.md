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

Ouvrir `.env` et renseigner les variables suivantes :

```dotenv
APP_ENV=dev
APP_SECRET=remplacer_par_une_cle_secrete_longue
DEFAULT_URI=http://localhost:8000
MYSQL_VERSION=8.0
MYSQL_DATABASE=mediatheque
MYSQL_USER=app
MYSQL_PASSWORD=MediathequeDb2026!
MYSQL_ROOT_PASSWORD=RootMediatheque2026!
DEMO_ADMIN_PASSWORD=Mediatheque2026!Admin
DEMO_LIBRARIAN_PASSWORD=Biblio2026!Demo
DEMO_MEMBER_PASSWORD=Membre2026!Demo
```

Conserver les autres paramètres de `.env.example`.
Utiliser le même MYSQL_PASSWORD que celui indiqué dans DATABASE_URL si cette variable est conservée dans le fichier.

## 4. Construire et démarrer les conteneurs

```bash
docker compose up -d --build
```

Vérifier leur état :

```bash
docker compose ps
```

## 5. Installer les dépendances PHP

```bash
docker compose exec app composer install
```

## 6. Créer la structure de la base de données

```bash
docker compose exec app php bin/console doctrine:migrations:migrate --no-interaction
```

## 7. Charger les données de démonstration

Une seule commande charge toutes les données (médiathèques, catalogue, adhérents, comptes de démonstration) :

```bash
docker compose exec app php bin/console doctrine:fixtures:load --no-interaction
```

Attention : cette commande vide la base avant de la remplir. Ne pas la relancer sur une base contenant des données à conserver.

## 8. Accéder à l'application

Ouvrir dans le navigateur :

http://localhost:8000/login

## 9. Comptes de démonstration

| Rôle | E-mail | Mot de passe |
|---|---|---|
| Administrateur | admin@example.com | Mediatheque2026!Admin |
| Bibliothécaire | bibliothecaire@example.com | Biblio2026!Demo |
| Membre | membre001@example.com | Membre2026!Demo |

Les mots de passe correspondent aux variables DEMO_* configurées dans le fichier .env.

## 10. Lancer les tests

Les tests unitaires n'ont pas besoin de base. Le test d'intégration des prêts simultanés utilise une base MySQL de test (`mediatheque_test`), créée automatiquement au premier démarrage du conteneur MySQL par `docker/mysql/init/01-create-test-database.sh`.

```bash
docker compose exec app php bin/phpunit
```

Si le projet avait déjà été installé avant l'ajout de ce script, la base de test n'existe pas encore : recréer le volume MySQL (les données de démonstration seront à recharger, étapes 6 et 7) :

```bash
docker compose down -v
docker compose up -d --build
```

## 11. Arrêter l'application

```bash
docker compose down
```

Pour arrêter les conteneurs sans supprimer les données MySQL, ne pas ajouter l'option -v.

## 12. Dépannage courant

| Problème | Cause probable | Solution |
|---|---|---|
| `Environment variable not found: "DEFAULT_URI"` | `.env` créé à partir d'un ancien `.env.example` | Ajouter `DEFAULT_URI=http://localhost:8000` dans `.env` |
| `DEMO_..._PASSWORD doit être définie` au chargement des données | Mots de passe de démonstration vides dans `.env` | Renseigner les trois variables `DEMO_*` (étape 3) |
| Le test d'intégration échoue avec `Access denied` ou `Unknown database 'mediatheque_test'` | Volume MySQL créé avant le script de la base de test | `docker compose down -v` puis `docker compose up -d --build` |
| `SQLSTATE[HY000] [2002] Connection refused` | MySQL pas encore prêt | Attendre que `docker compose ps` affiche `healthy`, puis relancer |
