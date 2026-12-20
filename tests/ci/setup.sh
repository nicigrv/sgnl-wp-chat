#!/usr/bin/env bash
# Frische WordPress-Installation für die Tests (GitHub Actions).
# Aufruf: tests/ci/setup.sh <chat-plugin> <sgnl-core> <theme>
set -euo pipefail
CHAT_SRC=$(realpath "$1")
CORE_SRC=$(realpath "$2")
THEME_SRC=$(realpath "$3")
WP=${WP_DIR:-/tmp/wp}

mkdir -p "$WP" && cd "$WP"
wp core download --locale=de_DE --skip-content --force
mkdir -p wp-content/plugins wp-content/themes wp-content/uploads wp-content/mu-plugins
wp config create --dbname=wordpress --dbuser=root --dbpass=root --dbhost=127.0.0.1 --locale=de_DE --force --extra-php <<'PHP'
define( 'WP_DEBUG', true );
define( 'WP_DEBUG_LOG', '/tmp/wp-debug.log' );
define( 'WP_DEBUG_DISPLAY', false );
define( 'AUTOMATIC_UPDATER_DISABLED', true );
define( 'DISABLE_WP_CRON', true );
PHP
wp core install --url=http://127.0.0.1:8080 --title="SG Neptun Test" --admin_user=admin --admin_password=admin --admin_email=test@example.org --skip-email
wp language core activate de_DE || true
wp option update timezone_string Europe/Berlin
wp rewrite structure '/%postname%/'

rsync -a --exclude .git "$THEME_SRC/" wp-content/themes/sgnl-neptun/
rsync -a --exclude .git --exclude node_modules "$CORE_SRC/" wp-content/plugins/sgnl-core/
rsync -a --exclude .git --exclude node_modules "$CHAT_SRC/" wp-content/plugins/sgnl-chat/
# Nur für Tests: KI-Antworten und E-Mails simulieren
cp "$CHAT_SRC/tests/ci/mu-test.php" wp-content/mu-plugins/sgnl-chat-test.php
wp theme activate sgnl-neptun
wp plugin activate sgnl-core sgnl-chat
wp core version --extra
wp plugin list --fields=name,status,version
