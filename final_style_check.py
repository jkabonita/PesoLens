from pathlib import Path
import runpy,zipfile,json,sys
ROOT=Path(__file__).parent;OUT=ROOT/'outputs'/'sahodcheck-2026-12-12'
SKILL=Path('C:/Users/aboni/.codex/plugins/cache/openai-primary-runtime/spreadsheets/26.1209.12334/skills/spreadsheets/container_tools')
book=OUT/'SahodCheck_PH_Regional_Data.xlsx'
with zipfile.ZipFile(book) as z:
 parts={n:z.read(n) for n in z.namelist()}
 changes=runpy.run_path(str(SKILL/'print_layout.py'))['print_parts'](z,outputs=['Summary'],inputs=['Rates','History','CPI','Thresholds','Rice','Orders'],supports=['Coverage','Notes'])
 parts.update(changes)
with zipfile.ZipFile(book,'w',zipfile.ZIP_DEFLATED) as z:
 for n,b in parts.items():z.writestr(n,b)
roles=['--print-output','Summary']
for name in ['Rates','History','CPI','Thresholds','Rice','Orders']:roles+=['--print-input',name]
for name in ['Coverage','Notes']:roles+=['--print-support',name]
args=[str(SKILL/'check_style.py'),str(book),'--middle']+roles
for s in json.loads((OUT/'workbook_specs.json').read_text()):args+=['--title',s['name']+'!'+s['titleRange'],'--gutter',s['name']+'!A','--neutral-header',s['name']+'!B6:'+s['end']+'6']
sys.argv=args
runpy.run_path(str(SKILL/'check_style.py'),run_name='__main__')
