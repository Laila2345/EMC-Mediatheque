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

Sur une base neuve uniquement, exécuter les commandes dans cet ordre :

```bash
docker compose exec app php bin/console doctrine:fixtures:load --group=default --no-interaction

docker compose exec app php bin/console doctrine:fixtures:load --group=admin --append --no-interaction

docker compose exec app php bin/console doctrine:fixtures:load --group=librarian --append --no-interaction

docker compose exec app php bin/console doctrine:fixtures:load --group=demo_accounts --append --no-interaction
```

Attention : le chargement du groupe default sans --append peut supprimer les données déjà présentes dans la base. Ne pas relancer cette étape sur une base contenant des données à conserver.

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

## 10. Arrêter l'application

```bash
docker compose down
```

Pour arrêter les conteneurs sans supprimer les données MySQL, ne pas ajouter l'option -v.