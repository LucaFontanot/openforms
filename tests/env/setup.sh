#!/bin/bash
# Builds the isolated test site. Safe to run repeatedly.
set -euo pipefail
cd "$(dirname "$0")"
docker compose up -d
wp() { docker compose exec -T cli wp "$@" </dev/null; }
until docker compose exec -T cli test -f /var/www/html/wp-config.php </dev/null; do sleep 1; done
docker compose exec -T cli sh -c 'mkdir -p wp-content/mu-plugins && cp wp-content/plugins/liberonda-forms/tests/env/mail.php wp-content/mu-plugins/lbf-mail.php' </dev/null
if ! wp core is-installed 2>/dev/null; then
	# Local-only credentials for the throwaway site.
	for _ in $(seq 30); do
		wp core install --url="http://localhost:${LIBERONDA_FORMS_PORT:-8150}" --title="Liberonda Forms test" --admin_user=admin --admin_password=admin --admin_email=admin@example.test --skip-email && break
		sleep 2
	done
fi
# Another WordPress than that of the image: the images with PHP 7.4 stop at 6.1.
if [ -n "${LIBERONDA_FORMS_WP_VERSION:-}" ] && [ "$(wp core version)" != "$LIBERONDA_FORMS_WP_VERSION" ]; then
	wp core update --version="$LIBERONDA_FORMS_WP_VERSION" --force
	wp core update-db
fi
wp rewrite structure '/%postname%/' --hard
for theme in twentytwentyfive twentytwentyone; do
	wp theme is-installed "$theme" || wp theme install "$theme" || echo "skip $theme"
done
wp theme activate twentytwentyfive || true
wp plugin activate liberonda-forms
echo "Site ready: http://localhost:${LIBERONDA_FORMS_PORT:-8150}  mail: http://localhost:${LIBERONDA_FORMS_MAIL_PORT:-8151}"
