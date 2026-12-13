import fs from 'node:fs/promises';
import { Workbook, SpreadsheetFile } from '@oai/artifact-tool';
const dir=new URL('.',import.meta.url).pathname.replace(/^\/([A-Za-z]:)/,'$1');
const data=JSON.parse(await fs.readFile(new URL('dataset.json',import.meta.url),'utf8'));
const wb=Workbook.create();
const specs=[];
function col(n){let s='';for(;n>0;n=Math.floor((n-1)/26))s=String.fromCharCode(65+(n-1)%26)+s;return s;}
function sheet(name,title,headers,rows,widths,sourceCols=[]){
 const sh=wb.worksheets.add(name),end=col(headers.length+1),last=6+rows.length;
 sh.showGridLines=false;
 const area=sh.getRange('B2:'+end+Math.max(last,8));
 area.format.font={name:'Helvetica Neue',size:10,color:'#202A33'};
 area.format.verticalAlignment='center';area.format.rowHeight=14;
 sh.getRange('A:A').format.columnWidth=2.83203125;
 sh.getRange('B2').values=[[title]];sh.getRange('B2').format.font.size=14;
 sh.getRange('B2:'+end+'2').format.borders={bottom:{style:'thin',color:'#C1D0DA'}};
 sh.getRange('B3').values=[[name]];sh.getRange('B3').format.font.color='#586875';
 sh.getRange('B6:'+end+'6').values=[headers];
 sh.getRange('B6:'+end+'6').format={fill:'#F2F2F2',font:{name:'Helvetica Neue',size:10,bold:true,color:'#233B50'},horizontalAlignment:'center',verticalAlignment:'center',wrapText:true,rowHeight:28};
 if(rows.length)sh.getRange('B7:'+end+last).values=rows;
 widths.forEach((w,i)=>sh.getRange(col(i+2)+':'+col(i+2)).format.columnWidth=w);
 sh.freezePanes.freezeRows(6);sh.freezePanes.freezeColumns(2);
 if(rows.length){let tab=sh.tables.add('B6:'+end+last,true,name+'Data');tab.style='TableStyleLight1';tab.showFilterButton=true;}
 specs.push({name,titleRange:'B2:'+end+'2',end,last,sourceCols});
 return sh;
}
const order=['NCR','CAR','I','II','III','IV-A','IV-B','V','VI','NIR','VII','VIII','IX','X','XI','XII','CARAGA','BARMM'];
const summary=sheet('Summary','Regional daily wage bounds at 12 December 2026',['Region','Lower (PHP/day)','Upper (PHP/day)','Coverage note'],order.map(r=>[r,null,null,r==='NIR'?'Province determines Region VI or VII order':'Across listed private-sector categories']),[16,20,20,62]);
summary.getRange('B5').values=[['Category bounds are not average earnings. Scheduled increases appear on Rates.']];
const rates=sheet('Rates','Current rates and announced future tranches',['Region','Wage order','Effective date','Category / coverage','Lower PHP/day','Upper PHP/day','Status','Coverage note','', 'NWPC source'],data.rates.map(r=>[r.region,r.wage_order,new Date(r.effective_date+'T00:00:00Z'),r.category,r.daily_min_php,r.daily_max_php,r.status,r.note,'',r.source_url]),[12,29,16,72,18,18,29,90,3,40],[10]);
rates.getRange('D7:D55').setNumberFormat('yyyy-mm-dd');rates.getRange('F7:G55').setNumberFormat('"₱"#,##0.00');rates.getRange('E7:E55').format.wrapText=true;rates.getRange('E7:E55').format.rowHeight=28;
rates.getRange('H7:H55').conditionalFormats.add('containsText',{text:'Scheduled',format:{fill:'#FFF1CC',font:{color:'#8A5B00'}}});
order.forEach((reg,i)=>{const idx=data.rates.map((r,j)=>r.region===reg&&r.status.startsWith('Effective')?j+7:null).filter(Boolean);summary.getRange('C'+(i+7)).formulas=[['=MIN('+idx.map(n=>'Rates!F'+n).join(',')+')']];summary.getRange('D'+(i+7)).formulas=[['=MAX('+idx.map(n=>'Rates!G'+n).join(',')+')']];});
summary.getRange('C7:D24').setNumberFormat('"₱"#,##0');summary.getRange('C7:D24').format.horizontalAlignment='right';
const hs=sheet('History','NWPC non-agriculture wage history, 1989–2026',['Region (source)','Order (source)','Effective date','Effective text (source)','Lower PHP/day','Upper PHP/day','Basic wage (source)','Allowance (source)','Review status','PDF page','Record ID','','NWPC source','Original PDF row'],data.history.map(r=>[r.region_source,r.order_source,r.effective_date?new Date(r.effective_date+'T00:00:00Z'):null,r.effective_source,r.total_min,r.total_max,r.basic_source,r.allowance_source,r.review,r.source_page,r.id,'',r.source_url,r.raw_line]),[18,24,16,43,18,18,26,23,68,12,24,3,40,130],[13]);
hs.getRange('D7:D572').setNumberFormat('yyyy-mm-dd');hs.getRange('F7:G572').setNumberFormat('"₱"#,##0.00');
const cpiRows=data.cpi.filter(r=>r.period_date<='2026-11-01').map(r=>[r.Geolocation.replace(/^\.+/,''),r['Commodity Description'],new Date(r.period_date+'T00:00:00Z'),r.value,r.value_source,'2018=100','All-income households','',r.source_url]);
const cpi=sheet('CPI','Monthly all-items and food CPI, January 2018–November 2026',['PSA geography','Commodity','Month','CPI index','Source value','Index base','Population','','PSA API source'],cpiRows,[52,23,16,16,25,16,26,3,40],[9]);
cpi.getRange('D7:D'+(6+cpiRows.length)).setNumberFormat('yyyy-mm');cpi.getRange('E7:E'+(6+cpiRows.length)).setNumberFormat('0.0');
const thRows=data.poverty.map((r,i)=>[r.Geolocation.replace(/^\.+/,''),Number(r.Year),r.value,data.food[i].value,r.value_source,data.food[i].value_source,'Annual per capita, PHP','',r.source_url,data.food[i].source_url]);
const th=sheet('Thresholds','Observed annual per-capita poverty and food thresholds',['PSA geography (published)','Year','Poverty PHP/person/year','Food PHP/person/year','Poverty source value','Food source value','Unit','','Poverty API source','Food API source'],thRows,[54,12,29,27,25,23,30,3,40,40],[9,10]);
th.getRange('D7:E330').setNumberFormat('"₱"#,##0');
const riceRows=data.retail.filter(r=>r.period_date<='2026-11-01').map(r=>[r.Geolocation.replace(/^\.+/,''),r.Commodity,new Date(r.period_date+'T00:00:00Z'),r.value,r.value_source,'PHP per 1 kg','',r.source_url]);
const rice=sheet('Rice','Monthly rice retail prices, January 2018–November 2026',['PSA geography','Rice specification','Month','Retail PHP/kg','Source value','Unit','','PSA API source'],riceRows,[49,34,16,20,20,20,3,40],[8]);
rice.getRange('D7:D'+(6+riceRows.length)).setNumberFormat('yyyy-mm');rice.getRange('E7:E'+(6+riceRows.length)).setNumberFormat('"₱"#,##0.00');
sheet('Orders','PDF links discovered on all NWPC regional pages',['Region','Document classification','Retrieved','','NWPC PDF','Regional page'],data.catalog.map(r=>[r.region,r.document_kind,new Date(r.retrieved_date+'T00:00:00Z'),'',r.pdf_url,r.source_page]),[14,60,16,3,80,45],[5,6]);
const os=wb.worksheets.getItem('Orders');os.getRange('D7:D625').setNumberFormat('yyyy-mm-dd');
sheet('Coverage','Regional coverage and historical gaps',['Region','PDF links','Rate rows','History rows','Coverage note','','Regional page'],data.coverage.map(r=>[r.region,r.catalog_links,r.current_category_rows,r.history_rows,r.note,'',r.regional_page]),[14,14,15,16,110,3,45],[7]);
const notes=[
 ['Compilation date','12 December 2026; Asia/Manila and Asia/Singapore have the same UTC offset.'],
 ['Current bounds','Summary links to effective category rows on Rates. It excludes scheduled tranches.'],
 ['Wage source scope','History is the published NWPC NON-AGRICULTURE range summary. It is not complete agricultural history.'],
 ['Wage history status','566 extracted rows. Four unresolved dates/intervals remain visible and must be reviewed before analysis.'],
 ['NCR litigation','WO NCR-27 is flagged in NWPC sources. Never select it solely because its number is higher than another order.'],
 ['Future Region I','I (ILOCOS REGION)-25 first tranche: 14 December 2026; smaller establishments/agriculture second tranche: 20 May 2027.'],
 ['Future Region II','First tranche: 16 December 2026; second tranche: 1 May 2027.'],
 ['NIR','Negros Occidental/Bacolod: Region VI order. Negros Oriental/Siquijor: Region VII Class B. NIR placeholder PHP 000.00 is not a wage.'],
 ['Geographic revisions','PSA tables may reconstruct past years on newer boundaries. Retain each table geography vintage.'],
 ['Sulu','PSA source membership and wage-board jurisdiction require explicit dated mapping; do not infer private-sector coverage.'],
 ['CPI unit','CPI is an index of price change. It cannot rank absolute regional price levels. Food uses the FOOD component, not all-items.'],
 ['CPI coverage','2018=100; all-income households. National and AONCR aggregates are included with all 18 regions. Missing symbols are retained.'],
 ['Threshold coverage','OpenSTAT observations for 2018, 2021, 2023; 108 geographic entries x 3 years. Not current 2026 prices.'],
 ['2025 release gap','PSA 2025 poverty report was discovered, but download returned HTTP 403. Its numeric tables are not included here.'],
 ['Missing observations','Blank numeric cells represent unavailable observations; source symbols are kept in adjacent source-value columns.'],
 ['Rice coverage','Two specifications: well-milled and regular-milled, 1 kg. Missing region/month observations remain blank.'],
 ['Other basket prices','A complete multi-item food basket is not compiled. Add other PSA retail tables before displaying a custom basket cost.'],
 ['PDF catalog','619 links are discovered PDF documents, including orders, rules, and advisories. This is not 619 distinct wage orders.'],
 ['Days needed for monthly food','Annual per-capita food threshold / 12 x household members / (daily wage x earners). Fractional workdays.'],
 ['Food threshold meaning','A minimum food-needs benchmark; poverty threshold also includes basic nonfood needs. Neither measures a comfortable living wage.'],
 ['Real wage formula','Nominal wage x comparison CPI / period CPI, using compatible series and geography.'],
 ['Inflation catch-up','Required wage = starting wage x ending CPI / starting CPI. Signed shortfall = required wage - actual wage.'],
 ['Annual alignment','Use calendar-day-weighted annual wage when comparing with annual thresholds or annual-average CPI.'],
 ['Household assumptions','Use explicit user settings for household size, earners, paid days; no automatic take-home tax or deduction assumptions.'],
 ['Source snapshots','Downloaded PDFs, API metadata, query bodies, responses, and SHA-256 manifest are provided alongside CSV exports.'],
 ['Verification limitation','Workbook export, formulas and data were checked programmatically and rendered; desktop Excel was not used.']
];
sheet('Notes','Definitions, methods and data limitations',['Topic','Meaning'],notes,[30,135]);
wb.worksheets.getItem('Notes').getRange('C7:C32').format.wrapText=true;wb.worksheets.getItem('Notes').getRange('B7:C32').format.rowHeight=30;
rates.getRange('F11').values=[[450]];
wb.recalculate();
if(summary.getRange('C9').values[0][0]!==450)throw new Error('Summary failed to update after source change');
rates.getRange('F11').values=[[480]];
wb.recalculate();
if(summary.getRange('C9').values[0][0]!==480)throw new Error('Summary source restoration failed');
console.log((await wb.inspect({kind:'table',range:'Summary!B6:E24',include:'values,formulas',tableMaxRows:20,tableMaxCols:4,maxChars:3500})).ndjson);
console.log((await wb.inspect({kind:'match',searchTerm:'#REF!|#DIV/0!|#VALUE!|#NAME\\?|#NUM!|#SPILL!',options:{useRegex:true,maxResults:20},summary:'formula errors'})).ndjson);
for(const spec of specs){
 const preview=await wb.render({sheetName:spec.name,range:spec.name==='Summary'?'B2:E24':'B2:'+col(Math.min(7,spec.end.charCodeAt(0)-64))+'13',scale:1.3,format:'png'});
 await fs.writeFile(new URL('preview-'+spec.name+'.png',import.meta.url),new Uint8Array(await preview.arrayBuffer()));
}
const output=await SpreadsheetFile.exportXlsx(wb);await output.save(new URL('SahodCheck_PH_Regional_Data.xlsx',import.meta.url).pathname.replace(/^\/([A-Za-z]:)/,'$1'));
await fs.writeFile(new URL('workbook_specs.json',import.meta.url),JSON.stringify(specs,null,2));
console.log('Workbook saved.');
