#!/usr/bin/env bash
# Starts the demo and fills it: WordPress in Dutch, WooCommerce with three products, the plugin
# active with the settings from .env, and a customer to sign in with. Safe to run again.
set -euo pipefail
cd "$(dirname "$0")/.."

[ -f .env ] || cp .env.example .env
set -a; . ./.env; set +a

docker compose up -d --wait db wordpress

wp() { bin/wp "$@"; }

for _ in $(seq 1 60); do
    docker compose exec -T wordpress test -f /var/www/html/wp-config.php && break
    sleep 2
done

URL="http://localhost:${WP_PORT:-8088}"

if ! wp core is-installed 2>/dev/null; then
    wp core install --url="$URL" --title="Demowinkel" --admin_user=admin --admin_password=admin \
        --admin_email=admin@example.com --skip-email
fi

wp language core install nl_NL --activate || echo "Dutch language pack not installed (offline?), going on in English."
wp rewrite structure '/%postname%/'

wp plugin is-installed woocommerce || wp plugin install woocommerce
wp plugin activate woocommerce
# On a fresh install the first activation after WooCommerce's can pass without a word; try
# again, and stop if the plugin is still not active.
wp plugin activate vallonic-assistant
wp plugin is-active vallonic-assistant || wp plugin activate vallonic-assistant
wp plugin is-active vallonic-assistant || { echo "The plugin did not activate." >&2; exit 1; }

wp option update vallonic_assistant_settings "{\"property_id\":\"${PROPERTY_ID:-}\",\"enabled\":true}" --format=json
if [ -n "${IDENTITY_SECRET:-}" ]; then
    wp option update vallonic_assistant_identity_secret "$IDENTITY_SECRET"
fi

wp user get klant >/dev/null 2>&1 || wp user create klant klant@example.com --role=customer \
    --user_pass=klant --first_name=Kim --last_name=Klant

if [ "$(wp wc product list --user=admin --format=count)" = "0" ]; then
    wp wc product create --user=admin --name="Fietstas Waterdicht" --regular_price=49.95 --description="Waterdichte fietstas van 20 liter met reflecterende strepen."
    wp wc product create --user=admin --name="Fietsslot Ketting" --regular_price=34.50 --description="Kettingslot van 90 cm, ART 3."
    wp wc product create --user=admin --name="Fietspomp Mini" --regular_price=14.99 --description="Compacte pomp voor Presta en Schrader."
fi

echo
echo "Demo: $URL  (admin/admin, klant/klant)"
[ -n "${PROPERTY_ID:-}" ] || echo "No PROPERTY_ID in .env yet: the widget does not load until you set it and run bin/setup.sh again."
