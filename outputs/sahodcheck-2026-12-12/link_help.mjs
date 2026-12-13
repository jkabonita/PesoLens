import { Workbook } from '@oai/artifact-tool';
const wb=Workbook.create();wb.worksheets.add('Links');
console.log(wb.help('range hyperlink',{include:'index,examples,notes',maxChars:2200}).ndjson);
