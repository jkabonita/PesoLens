<div class="savings-heading"><h2>Explore the public source library.</h2><p>Official institutions and publishers behind the modules. Coverage depends on retrievable, validated records; a listed institution does not imply every dataset is imported.</p></div><div class="tax-source-grid">
@foreach([
['NWPC','https://nwpc.dole.gov.ph/','Regional wage orders and category coverage'],
['PSA','https://openstat.psa.gov.ph/','Regional CPI, poverty thresholds and retail prices'],
['BSP','https://www.bsp.gov.ph/','Reference FX, transfer fees, bank directory and monetary statistics'],
['DBM','https://www.dbm.gov.ph/index.php/budget','Proposed and enacted budget documents'],
['Senate','https://budget-transparency-portal.senate.gov.ph/','Budget-stage evidence; automated access currently blocked'],
['DOE','https://doe.gov.ph/','Oil-monitor reports and energy announcements'],
['BIR','https://www.bir.gov.ph/WithHoldingTax','TRAIN withholding tables and annual adjustment guidance'],
['SSS','https://www.sss.gov.ph/','Contribution schedules and circulars'],
['PhilHealth','https://www.philhealth.gov.ph/','Premium contribution advisories'],
['Pag-IBIG','https://www.pagibigfund.gov.ph/','Fund-salary rules; direct circular currently challenged'],
['Bureau of the Treasury','https://www.treasury.gov.ph/','Treasury-bill auctions and national debt; yields not yet imported'],
['GMA News','https://www.gmanetwork.com/news/money/','Daily publisher headlines and dated fuel reports'],
['Philstar','https://www.philstar.com/business','Daily business headlines'],
['BusinessWorld','https://bworldonline.com/','Daily economic and business headlines'],
['ABS-CBN','https://www.abs-cbn.com/business','Configured daily feed; currently blocks retrieval'],
['Inquirer Business','https://business.inquirer.net/','Business feed; individual reports may restrict access']
] as [$name,$url,$description])<article class="tax-source">@include('money.institution-logo',['institutionName'=>$name])<h3>{{ $name }}</h3><p>{{ $description }}</p><a href="{{ $url }}" target="_blank" rel="noopener">Open institution ↗</a></article>@endforeach</div>
