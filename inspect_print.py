from pathlib import Path
import runpy,zipfile,difflib
from lxml import etree as ET
p=Path('C:/Users/aboni/.codex/plugins/cache/openai-primary-runtime/spreadsheets/26.1209.12334/skills/spreadsheets/container_tools/print_layout.py')
f=runpy.run_path(str(p))['print_parts']
with zipfile.ZipFile('outputs/sahodcheck-2026-12-12/SahodCheck_PH_Regional_Data.xlsx') as z:
 d=f(z,outputs=['Summary'],inputs=['Rates','History','CPI','Thresholds','Rice','Orders'],supports=['Coverage','Notes'])
 a=ET.tostring(ET.fromstring(z.read('xl/workbook.xml')),pretty_print=True).decode();b=ET.tostring(ET.fromstring(d['xl/workbook.xml']),pretty_print=True).decode()
 print(''.join(difflib.unified_diff(a.splitlines(True),b.splitlines(True))))
