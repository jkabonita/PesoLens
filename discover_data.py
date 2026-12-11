from research_sources import *
urls={
 'poverty_api':'https://openstat.psa.gov.ph/PXWeb/api/v1/en/DB/2M/PI',
 'psa_poverty_api':'https://openstat.psa.gov.ph/PXWeb/api/v1/en/DB/1C',
 'openstat_db':'https://openstat.psa.gov.ph/PXWeb/api/v1/en/DB',
 'xai_pricing':'https://docs.x.ai/docs/models',
 'nir_page':'https://nwpc.dole.gov.ph/region-nir/',
 'poverty_page':'https://openstat.psa.gov.ph/Database/Income-and-Consumption/Poverty',
}
def run(item):
 name,url=item
 try:
  b=fetch(url,name+'.txt');return name,b.decode()[:16000]
 except Exception as e:return name,str(e)
for r in ThreadPoolExecutor(max_workers=4).map(run,urls.items()):print(json.dumps(r))
