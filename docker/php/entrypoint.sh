#!/bin/sh
# Démarrage du conteneur de l'application : une seule commande (docker compose up)
# suffit pour obtenir une application prête à l'emploi.
#  1. dépendances PHP installées si le dossier vendor/ est absent ;
#  2. migrations Doctrine appliquées ;
#  3. données de démonstration chargées si la base ne contient encore aucun compte
#     (une base existante n'est jamais vidée) ;
#  4. lancement d'Apache.
set -e
cd /var/www/html

if [ ! -f vendor/autoload_runtime.php ]; then
    echo "[entrypoint] Installation des dépendances PHP (premier démarrage)..."
    composer install --no-interaction --prefer-dist
fi

echo "[entrypoint] Application des migrations..."
php bin/console doctrine:migrations:migrate --no-interaction --allow-no-migration

USERS=$(php -r '
    $url = parse_url(getenv("DATABASE_URL"));
    $dsn = sprintf("mysql:host=%s;port=%d;dbname=%s", $url["host"], $url["port"] ?? 3306, ltrim($url["path"], "/"));
    $pdo = new PDO($dsn, urldecode($url["user"]), urldecode($url["pass"] ?? ""));
    echo (int) $pdo->query("SELECT COUNT(*) FROM `user`")->fetchColumn();
' 2>/dev/null || echo "?")

if [ "$USERS" = "0" ]; then
    echo "[entrypoint] Base vide : chargement des données de démonstration..."
    php bin/console doctrine:fixtures:load --no-interaction \
        || echo "[entrypoint] ATTENTION : échec du chargement des données (voir INSTALL.md, Dépannage)."
else
    echo "[entrypoint] Base déjà remplie ($USERS comptes) : données conservées."
fi

# Le cache peut avoir été créé par root pendant les étapes précédentes.
chown -R www-data:www-data var 2>/dev/null || true

exec "$@"
