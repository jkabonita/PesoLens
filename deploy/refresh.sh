#!/bin/sh
# Only the temporary GitLab-backed service runs ingestion locally.
if [ "${PESOLENS_HOSTED_REFRESH:-false}" != true ]; then
    exit 0
fi
while true; do
    php artisan pesolens:hosted-refresh --no-interaction
    sleep 45
done
