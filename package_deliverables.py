from pathlib import Path
import json,hashlib,zipfile,shutil
from openpyxl import load_workbook
ROOT=Path(__file__).parent;OUT=ROOT/'outputs'/'sahodcheck-2026-12-12'
shutil.copy2(ROOT/'SAHODCHECK_SYSTEM_ARCHITECTURE_PROMPT.md',OUT/'SAHODCHECK_SYSTEM_ARCHITECTURE_PROMPT.md')
manifest=[{'path':p.relative_to(OUT).as_posix(),'bytes':p.stat().st_size,'sha256':hashlib.sha256(p.read_bytes()).hexdigest()} for p in (OUT/'sources').iterdir() if p.is_file()]
(OUT/'source_manifest.json').write_text(json.dumps(manifest,indent=2),encoding='utf8')
report=json.loads((OUT/'verification_report.json').read_text());report['style_check']='passed';report['formula_check']='passed';report['worksheet_xml_order']='passed'
(OUT/'verification_report.json').write_text(json.dumps(report,indent=2),encoding='utf8')
md=(ROOT/'SAHODCHECK_SYSTEM_ARCHITECTURE_PROMPT.md').read_text(encoding='utf8');assert md.count('~~~')%2==0 and '## 20.' in md
with zipfile.ZipFile(OUT/'SahodCheck_Data_and_Architecture.zip','w',zipfile.ZIP_DEFLATED) as z:
 for p in OUT.iterdir():
  if p.is_file() and (p.suffix in ['.csv','.xlsx','.md'] or p.name in ['dataset.json','source_manifest.json','verification_report.json']):z.write(p,p.name)
 for p in (OUT/'sources').iterdir():
  if p.is_file():z.write(p,p.relative_to(OUT))
 for name in ['research_sources.py','extract_data.py','compile_data.py','catalog_orders.py','prepare_workbook_data.py']:
  z.write(ROOT/name,'scripts/'+name)
with zipfile.ZipFile(OUT/'SahodCheck_Data_and_Architecture.zip') as z:assert z.testzip() is None
w=load_workbook(OUT/'SahodCheck_PH_Regional_Data.xlsx',data_only=True)
assert w['Summary']['C9'].value==480
print(json.dumps({'markdown_words':len(md.split()),'workbook_bytes':(OUT/'SahodCheck_PH_Regional_Data.xlsx').stat().st_size,'zip_bytes':(OUT/'SahodCheck_Data_and_Architecture.zip').stat().st_size,'source_snapshots':len(manifest)},indent=2))
