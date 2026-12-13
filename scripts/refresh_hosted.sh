#!/usr/bin/env bash
set -euo pipefail
mode="${1:-all}"
case "$mode" in all|weekly|fx|news|crypto|brandmarks) ;; *) echo 'Unknown refresh mode'; exit 1 ;; esac
cd apps/laravel
php artisan pesolens:initialize --no-interaction
if [[ "$mode" == all || "$mode" == weekly ]]; then
  php artisan sahod:refresh --no-interaction
  php artisan pesolens:refresh --no-interaction
fi
if [[ "$mode" == all || "$mode" == fx ]]; then php artisan pesolens:refresh --fx --no-interaction; fi
if [[ "$mode" == all || "$mode" == news ]]; then php artisan pesolens:refresh --news --no-interaction; fi
if [[ "$mode" == all || "$mode" == crypto ]]; then php artisan pesolens:refresh --crypto --no-interaction; fi
if [[ "$mode" == all || "$mode" == brandmarks ]]; then php artisan pesolens:refresh-brandmarks --no-interaction; fi
if [[ "$mode" == crypto || "$mode" == news ]]; then exit 0; fi
php artisan pesolens:export --no-interaction
cd ../..
python scripts/validate_public_data.py
