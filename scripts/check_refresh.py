"""Check scheduled work without sending database credentials to the runner."""
import argparse
import json
import os
import time
from urllib.request import urlopen


MODES = ('weekly', 'daily', 'fx', 'news', 'crypto', 'context', 'fuel')


def check(mode=None, wait=2400):
    mode = mode or os.environ.get('CI_PIPELINE_SCHEDULE_DESCRIPTION', '').split(' ')[0].lower()
    modes = [mode, 'context', 'fuel'] if mode == 'daily' else [mode]
    if mode not in MODES:
        raise SystemExit('Unknown refresh schedule: ' + mode)
    if not 0 <= wait <= 2400:
        raise SystemExit('Wait must be between 0 and 2400 seconds')
    url = os.environ.get('DEPLOYMENT_URL', '').rstrip('/')
    if not url.startswith('https://'):
        raise SystemExit('DEPLOYMENT_URL must be an HTTPS URL')
    deadline = time.monotonic() + wait
    while True:
        try:
            with urlopen(url + '/api/v1/refresh-status', timeout=min(30, max(1, deadline - time.monotonic()))) as response:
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
        remaining = deadline - time.monotonic()
        if remaining <= 0:
            break
        time.sleep(min(25, remaining))
    raise SystemExit('Timed out waiting for the scheduled refresh')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--mode', choices=MODES, help='Defaults to the GitLab schedule description')
    parser.add_argument('--wait', type=int, default=2400, help='Maximum polling time in seconds, 0 to 2400')
    args = parser.parse_args()
    check(args.mode, args.wait)
