from pathlib import Path
from bs4 import BeautifulSoup
for key in ['929d350c7cc7','9f9613cd227a','7be28712bbdf']:
 s=BeautifulSoup(Path('outputs/pesolens-research/'+key+'.raw').read_text(encoding='utf-8'),'lxml');print('SOURCE',key)
 rows=[[c.get_text(' ',strip=True) for c in tr.find_all(['td','th'],recursive=False)] for tr in s.select('tr')]
 for i,row in enumerate(rows):
  if i<16 or any(x in ' '.join(row).lower() for x in ['unemployment','gross domestic','employment rate','growth rate','october','november','december','source:','date updated']): print(i,row[:40])
