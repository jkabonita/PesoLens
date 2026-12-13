from research_sources import *
for name,path in [('retail','2M/2018NEW/0042M4ARN01.px')]:
 m=json.loads(fetch('https://openstat.psa.gov.ph/PXWeb/api/v1/en/DB/'+path,name+'_metadata.json'))
 print(name,[(v['code'],len(v['values']),list(zip(v['values'],v['valueTexts']))[:24]) for v in m['variables']])
