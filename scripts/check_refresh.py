"""Check scheduled work without sending database credentials to the runner."""
import json
import os
import time
from urllib.request import urlopen


def check():
    mode = os.environ.get('CI_PIPELINE_SCHEDULE_DESCRIPTION', '').split(' ')[0].lower()
    modes = [mode, 'context', 'fuel'] if mode == 'daily' else [mode]
    if mode not in ('weekly', 'daily', 'fx', 'news', 'crypto'):
        raise SystemExit('Unknown refresh schedule: ' + mode)
    deadline = time.monotonic() + 2400
    while time.monotonic() < deadline:
        try:
            with urlopen(os.environ['DEPLOYMENT_URL'] + '/api/v1/refresh-status', timeout=90) as response:
                data = json.load(response)
        except (OSError, ValueError) as exc:
            print('Waiting for the web service:', type(exc).__name__, flush=True)
        else:
            if not data['enabled']:
                raise SystemExit('Hosted refresh is disabled')
            states = [data['jobs'][key] for key in modes]
            print(dict(zip(modes, states)), flush=True)
            if all(job['state'] == 'ok' for job in states):
                return
            if any(job['state'] == 'failed' for job in states):
                raise SystemExit('Source refresh failed. Check Render logs and /sources.')
        time.sleep(25)
    raise SystemExit('Timed out waiting for the scheduled refresh')


if __name__ == '__main__':
    check()
