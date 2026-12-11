"""Trigger the app's Render deployment using an encrypted GitHub Actions secret."""
import json
import os
from urllib.error import HTTPError, URLError
from urllib.parse import urlsplit
from urllib.request import Request, urlopen

hook = os.environ.get('RENDER_DEPLOY_HOOK_URL', '')
if not hook:
    raise SystemExit('Configure the encrypted repository secret RENDER_DEPLOY_HOOK_URL from this Render service Settings > Deploy Hook.')
target = urlsplit(hook)
if target.scheme != 'https' or target.hostname != 'api.render.com' or not target.path.startswith('/deploy/srv-'):
    raise SystemExit('The deploy hook must be an official HTTPS Render service deploy hook.')
try:
    with urlopen(Request(hook, data=b'', method='POST'), timeout=30) as response:
        result = json.load(response)
except HTTPError as error:
    raise SystemExit('Render deploy hook returned HTTP '+str(error.code)) from None
except URLError:
    raise SystemExit('Render deploy hook could not be reached.') from None
print(json.dumps({'render_deploy': result.get('deploy', {}).get('id', result.get('id')), 'status': 'requested'}))
