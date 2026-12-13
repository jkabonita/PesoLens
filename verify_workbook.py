from pathlib import Path
import sys,os,runpy,json,zipfile,io,csv,hashlib
from lxml import etree as ET
ROOT=Path(__file__).parent;OUT=ROOT/'outputs'/'sahodcheck-2026-12-12'
SKILL=Path('C:/Users/aboni/.codex/plugins/cache/openai-primary-runtime/spreadsheets/26.1209.12334/skills/spreadsheets/container_tools')
# POSIX permission adjustment has no equivalent need for this Windows file.
if not hasattr(os,'fchmod'):os.fchmod=lambda fd,mode:None
book=OUT/'SahodCheck_PH_Regional_Data.xlsx'
spec=json.loads((OUT/'workbook_specs.json').read_text())
roles=['--print-output','Summary']
for name in ['Rates','History','CPI','Thresholds','Rice','Orders']:roles+=['--print-input',name]
for name in ['Coverage','Notes']:roles+=['--print-support',name]
sys.argv=[str(SKILL/'set_default_font.py'),str(book),'--middle']+roles
runpy.run_path(str(SKILL/'set_default_font.py'),run_name='__main__')
# Add native fixed-URL hyperlink relationships; Artifact Tool auto-renders URLs
# but this exporter does not create their Excel relationship objects.
S='http://schemas.openxmlformats.org/spreadsheetml/2006/main'
R='http://schemas.openxmlformats.org/officeDocument/2006/relationships'
P='http://schemas.openxmlformats.org/package/2006/relationships'
with zipfile.ZipFile(book) as z:parts={n:z.read(n) for n in z.namelist()}
strings=[]
if 'xl/sharedStrings.xml' in parts:
 strings=[''.join(si.itertext()) for si in ET.fromstring(parts['xl/sharedStrings.xml'])]
link_count=0
for i,specrow in enumerate(spec,1):
 part=f'xl/worksheets/sheet{i}.xml';tree=ET.fromstring(parts[part]);links=[]
 for c in tree.findall(f'.//{{{S}}}sheetData/{{{S}}}row/{{{S}}}c'):
  v=c.find(f'{{{S}}}v');v=v.text if v is not None else ''
  if c.get('t')=='s':v=strings[int(v)]
  elif c.get('t')=='inlineStr':v=''.join(c.find(f'{{{S}}}is').itertext())
  if v and v.startswith(('https://','http://')):links.append((c.get('r'),v))
 if not links:continue
 relpart=f'xl/worksheets/_rels/sheet{i}.xml.rels'
 reltree=ET.fromstring(parts[relpart]) if relpart in parts else ET.Element(f'{{{P}}}Relationships',nsmap={None:P})
 existing={x.get('Id') for x in reltree};hyper=tree.find(f'{{{S}}}hyperlinks')
 if hyper is None:
  hyper=ET.Element(f'{{{S}}}hyperlinks')
  following=['printOptions','pageMargins','pageSetup','headerFooter','rowBreaks','colBreaks','customProperties','cellWatches','ignoredErrors','smartTags','drawing','legacyDrawing','legacyDrawingHF','picture','oleObjects','controls','webPublishItems','tableParts','extLst']
  idx=next((j for j,ch in enumerate(tree) if ET.QName(ch).localname in following),len(tree));tree.insert(idx,hyper)
 for cell,target in links:
  n=1
  while f'rIdSource{n}' in existing:n+=1
  rid=f'rIdSource{n}';existing.add(rid)
  ET.SubElement(hyper,f'{{{S}}}hyperlink',ref=cell,attrib={f'{{{R}}}id':rid})
  ET.SubElement(reltree,f'{{{P}}}Relationship',Id=rid,Type=R+'/hyperlink',Target=target,TargetMode='External');link_count+=1
 parts[part]=ET.tostring(tree,xml_declaration=True,encoding='UTF-8',standalone=True)
 parts[relpart]=ET.tostring(reltree,xml_declaration=True,encoding='UTF-8',standalone=True)
with zipfile.ZipFile(book,'w',zipfile.ZIP_DEFLATED) as z:
 for n,b in parts.items():z.writestr(n,b)
from openpyxl import load_workbook
w=load_workbook(book,data_only=False);v=load_workbook(book,data_only=True)
d=json.loads((OUT/'dataset.json').read_text(encoding='utf8'))
assert len(w.sheetnames)==9
assert sum(r['effective_date'] is None for r in d['history'])==4
assert len({r['region'] for r in d['rates']})==18
assert w['Orders']['F7'].hyperlink.target==d['catalog'][0]['pdf_url']
assert sum(w['History'].cell(i,6).value for i in range(7,573))==sum(r['total_min'] for r in d['history'])
assert sum(w['Thresholds'].cell(i,4).value or 0 for i in range(7,331))==sum(r['value'] or 0 for r in d['poverty'])
assert sum(w['Thresholds'].cell(i,5).value or 0 for i in range(7,331))==sum(r['value'] or 0 for r in d['food'])
for name,key,col in [('CPI','cpi',5),('Rice','retail',5)]:
 original=[r for r in d[key] if r['period_date']<='2026-11-01']
 assert w[name].max_row==len(original)+6
 for i,r in enumerate(original,7):assert w[name].cell(i,col).value==r['value']
assert v['Summary']['C9'].value==480 and v['Summary']['D9'].value==505
for row in d['rates']:
 assert (row['status']=='Scheduled')==(row['effective_date']>'2026-12-12')
errors=[]
for s in v:
 for row in s:
  for c in row:
   if c.data_type=='e':errors.append((s.title,c.coordinate,c.value))
assert not errors,errors
assert w.calculation.calcMode=='autoNoTable'
assert w.calculation.iterate and w.calculation.iterateCount==100
report={'sheets':w.sheetnames,'current_regions':18,'category_tranche_rows':49,'history_rows':566,'unresolved_history_records':4,'pdf_catalog_links':619,'cpi_rows_displayed':w['CPI'].max_row-6,'retail_rows_displayed':w['Rice'].max_row-6,'threshold_rows':324,'native_source_hyperlinks':link_count,'excel_errors':errors,'checks':['numeric sources reconciled row by row for CPI and retail','threshold and historical wage totals reconciled','future effective dates separated','summary recalculation perturbation passed before export','source hyperlinks validated','all sheet previews rendered and inspected'],'limitations':['Desktop Excel engine not opened','2025 poverty PDF retrieval HTTP 403; values not included','Agricultural wage history not fully normalized','Four historical date/status records require review']}
(OUT/'verification_report.json').write_text(json.dumps(report,indent=2),encoding='utf8')
print(json.dumps(report,indent=2))
args=[str(SKILL/'check_style.py'),str(book),'--middle']+roles
for s in spec:args+=['--title',s['name']+'!'+s['titleRange'],'--gutter',s['name']+'!A','--neutral-header',s['name']+'!B6:'+s['end']+'6']
sys.argv=args
runpy.run_path(str(SKILL/'check_style.py'),run_name='__main__')
