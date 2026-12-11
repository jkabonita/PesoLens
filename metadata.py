from research_sources import *
for name,tid in [('poverty','0011F3DF010'),('food','0051F3DF030')]:
 u='https://openstat.psa.gov.ph/PXWeb/api/v1/en/DB/1F/FY/'+tid+'.px'
 try:
  m=json.loads(fetch(u,name+'_metadata.json'))
  print(name,json.dumps(m))
 except Exception as e:print(name,str(e))
