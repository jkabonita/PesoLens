#!/bin/sh
if [ "${PESOLENS_REFRESH_CHECK_ONLY:-false}" = true ]; then
    exec php artisan pesolens:hosted-refresh --check --no-interaction
fi
# The GitHub-backed Render service runs ingestion locally inside the web container.
if [ "${PESOLENS_HOSTED_REFRESH:-false}" != true ]; then
    exit 0
fi
while true; do
    php artisan pesolens:hosted-refresh --no-interaction
    sleep 45
done
