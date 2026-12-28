#!/bin/sh
# =============================================================================
# Salepoint — app container entrypoint (production image).
#
# One container, one process tree, one port: php-fpm (127.0.0.1:9000) behind
# nginx (:8091). The edge is the host's nginx plus Cloudflare in front of it
# (docker/nginx/salepoint.conf) — the container never holds a public port.
# =============================================================================
set -e

# var/ is not a volume: the cache is rebuilt by the deploy, the logs go to the
# container log. It must be writable by the php-fpm user (www-data).
mkdir -p /app/symfony/var/cache /app/symfony/var/log
chown -R www-data:www-data /app/symfony/var

# The two upload trees ARE named volumes (salepoint_uploads, salepoint_logos).
# Docker copies the image's directories into a fresh volume with their
# ownership; make sure the top level stays writable by www-data.
chown www-data:www-data \
    /app/symfony/public/assets/upload \
    /app/symfony/public/assets/img/logo \
    2>/dev/null || true

php-fpm -D
exec nginx -g 'daemon off;'
