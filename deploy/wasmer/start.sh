#!/bin/bash
set -euo pipefail
mkdir -p /data/storage/app/private /data/storage/framework/{sessions,views,cache/data} /data/storage/logs /data/brandmarks/assets
cd /app/apps/laravel
exec phpix -S 0.0.0.0:8080 -t public
