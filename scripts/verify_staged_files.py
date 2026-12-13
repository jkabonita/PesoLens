"""Fail before publication if private files or credential-shaped bytes are staged."""
from pathlib import Path
import json
import hashlib
import re
import subprocess

ROOT=Path(__file__).resolve().parents[1]
files=subprocess.check_output(['git','ls-files','-z'],cwd=ROOT).decode().split('\0')
secrets=[]
environment=ROOT/'apps/laravel/.env'
if environment.exists():
 for line in environment.read_text(encoding='utf-8').splitlines():
  name,separator,value=line.partition('=')
  value=value.strip().strip('"').strip("'")
  if separator and (name.endswith('_API_KEY') or name == 'APP_KEY') and len(value)>20:
   secrets.append(value.encode())
violations=[];total=0;count=0;identities=[];image_hashes={}
for filename in files:
 if not filename:continue
 path=Path(filename)
 if (path.name.startswith('.env') and path.name!='.env.example') or '.sqlite' in path.name or any(part in {'vendor','node_modules','.venv'} for part in path.parts):
  violations.append({'path':filename,'reason':'private/runtime file'})
 if '/storage/' in filename and path.name!='.gitignore':
  violations.append({'path':filename,'reason':'private storage'})
 content=subprocess.check_output(['git','show',':'+filename],cwd=ROOT)
 if filename=='apps/laravel/resources/data/brandmarks.json':identities=json.loads(content)
 if filename.startswith('apps/laravel/public/assets/institutions/'):
  image_hashes[filename]=hashlib.sha256(content).hexdigest()
 total+=len(content);count+=1
 if len(content)>50_000_000:violations.append({'path':filename,'reason':'oversized file'})
 if any(value in content for value in secrets) or re.search(rb'(?:llx-[A-Za-z0-9_-]{25,}|sk_live_[A-Za-z0-9]{25,}|gsk_[A-Za-z0-9]{25,}|xai-[A-Za-z0-9]{25,}|gh[pousr]_[A-Za-z0-9]{30,}|github_pat_[A-Za-z0-9_]{40,})',content):
  violations.append({'path':filename,'reason':'credential-shaped content'})
for identity in identities:
 filename='apps/laravel/public'+identity['url']
 if image_hashes.get(filename)!=identity.get('sha256'):
  violations.append({'path':filename,'reason':'identity image missing or staged hash differs from catalog'})
print(json.dumps({'staged_file_count':count,'total_bytes':total,'verified_identity_images':len(identities),'violations':violations}))
raise SystemExit(1 if violations else 0)
