#!/usr/bin/env bash
set -euo pipefail
mode="${1:-all}"
case "$mode" in all|weekly|daily|context|fx|news|crypto|brandmarks) ;; *) echo 'Unknown refresh mode'; exit 1 ;; esac
cd apps/laravel
php artisan pesolens:initialize --no-interaction
failed=0
refresh() {
  if ! php artisan "$@" --no-interaction; then
    echo "Refresh failed: $*; continuing independent sections with saved data retained." >&2
    failed=1
  fi
}
if [[ "$mode" == all || "$mode" == weekly ]]; then
  refresh sahod:refresh
  refresh pesolens:refresh
fi
if [[ "$mode" == all || "$mode" == fx ]]; then refresh pesolens:refresh --fx; fi
if [[ "$mode" == all || "$mode" == news ]]; then refresh pesolens:refresh --news; fi
if [[ "$mode" == all || "$mode" == crypto ]]; then refresh pesolens:refresh --crypto; fi
if [[ "$mode" == daily ]]; then refresh pesolens:refresh --daily; fi
if [[ "$mode" == all || "$mode" == daily || "$mode" == context ]]; then refresh pesolens:refresh --context; fi
if [[ "$mode" == all || "$mode" == brandmarks ]]; then refresh pesolens:refresh-brandmarks; fi
if [[ "$failed" != 0 ]]; then exit 1; fi
if [[ "$mode" == crypto || "$mode" == news || "$mode" == daily || "$mode" == context ]]; then exit 0; fi
php artisan pesolens:export --no-interaction
cd ../..
python scripts/validate_public_data.py
