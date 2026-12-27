"""Check scheduled work using a server-to-server API credential."""
import argparse
import json
import os
import time
from urllib.request import Request, urlopen
from urllib.error import HTTPError


JOBS = ('weekly', 'daily', 'fx', 'news', 'crypto', 'context', 'fuel')
MODES = ('all', *JOBS)
MAX_WAIT = 3000  # Allow the 40-minute feed lock to expire and a recovery pass to finish.


def check(mode=None, wait=MAX_WAIT):
    mode = mode or os.environ.get('CI_PIPELINE_SCHEDULE_DESCRIPTION', '').split(' ')[0].lower()
    modes = list(JOBS) if mode == 'all' else ([mode, 'context', 'fuel'] if mode == 'daily' else [mode])
    if mode not in MODES:
        raise SystemExit('Unknown refresh schedule: ' + mode)
    if not 0 <= wait <= MAX_WAIT:
        raise SystemExit(f'Wait must be between 0 and {MAX_WAIT} seconds')
    url = os.environ.get('DEPLOYMENT_URL', '').rstrip('/')
    if not url.startswith('https://'):
        raise SystemExit('DEPLOYMENT_URL must be an HTTPS URL')
    token = os.environ.get('PESOLENS_API_TOKEN', '')
    if len(token) < 32:
        raise SystemExit('PESOLENS_API_TOKEN must contain at least 32 characters for private status access')
    request = Request(url + '/api/v1/refresh-status', headers={'Accept': 'application/json'})
    # Never forward the credential if the deployment URL redirects to another origin.
    request.add_unredirected_header('Authorization', 'Bearer ' + token)
    deadline = time.monotonic() + wait
    while True:
        try:
            with urlopen(request, timeout=min(30, max(1, deadline - time.monotonic()))) as response:
                data = json.load(response)
        except HTTPError as exc:
            if exc.code in (401, 403, 404):
                raise SystemExit('Private status access denied. Check the server and runner API credentials.') from None
            print('Waiting for the web service:', type(exc).__name__, flush=True)
        except (OSError, ValueError) as exc:
            print('Waiting for the web service:', type(exc).__name__, flush=True)
        else:
            if not isinstance(data, dict) or not isinstance(data.get('enabled'), bool) or not isinstance(data.get('jobs'), dict):
                raise SystemExit('Invalid private refresh status response')
            if not data['enabled']:
                raise SystemExit('Hosted refresh is disabled')
            states = [data['jobs'].get(key) for key in modes]
            if any(not isinstance(job, dict) or job.get('state') not in ('pending', 'running', 'retrying', 'ok', 'failed') for job in states):
                raise SystemExit('Invalid or missing scheduled job status')
            jobs = dict(zip(modes, states))
            print({key: {field: job.get(field) for field in ('due', 'state', 'last_success')}
                   for key, job in jobs.items()}, flush=True)
            if all(job['state'] == 'ok' for job in states):
                return
            failed = [key for key, job in jobs.items() if job['state'] == 'failed']
            if failed and all(job['state'] in ('ok', 'failed') for job in states):
                raise SystemExit('Source refresh failed: ' + ', '.join(failed) + '. Check Render logs and /sources.')
        remaining = deadline - time.monotonic()
        if remaining <= 0:
            break
        time.sleep(min(25, remaining))
    raise SystemExit('Timed out waiting for the scheduled refresh')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--mode', choices=MODES, help='Defaults to the hosted schedule description')
    parser.add_argument('--wait', type=int, default=MAX_WAIT, help=f'Maximum polling time in seconds, 0 to {MAX_WAIT}')
    args = parser.parse_args()
    check(args.mode, args.wait)
