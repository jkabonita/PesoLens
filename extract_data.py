from research_sources import *
from pypdf import PdfReader
from io import BytesIO
SOURCES={
 'wage_history':'https://nwpc.dole.gov.ph/wp-content/uploads/2026/11/2-Summary-of-DMWR-per-Wage-Order-by-Region_Non-Agriculture-1989-to-Nov_6_2026.pdf',
 'current_wages':'https://nwpc.dole.gov.ph/wp-content/uploads/2026/11/4-Summary-of-Current-Regl-MWRs-Non-Agri-and-Agri-by-Region-November-6_2026.pdf',
 'latest_matrix':'https://nwpc.dole.gov.ph/wp-content/uploads/2026/11/Latest-Wage-Orders-Matrix-2026-2027-As-of-30-November-2026.pdf',
 'region_i_25':'https://nwpc.dole.gov.ph/wp-content/uploads/2026/11/Wage-Order-No.-I-ILOCOS-REGION-25.pdf',
}
def extract(item):
    name,url=item
    try:
        data=fetch(url,name+'.pdf'); reader=PdfReader(BytesIO(data))
        pages=[p.extract_text(extraction_mode='layout') for p in reader.pages]
        (RAW/(name+'.txt')).write_text('\n\n'.join('PAGE '+str(i+1)+'\n'+p for i,p in enumerate(pages)),encoding='utf8')
        return {'name':name,'pages':len(pages),'characters':sum(map(len,pages))}
    except Exception as e:return {'name':name,'error':str(e)}
if __name__=='__main__':
    for r in ThreadPoolExecutor(max_workers=4).map(extract,SOURCES.items()):print(json.dumps(r))
    (RAW/'source_registry.json').write_text(json.dumps(SOURCES,indent=2))
