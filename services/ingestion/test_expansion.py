import json
from types import SimpleNamespace
import pytest
import expansion
from refresh import reserve_llm_attempt


def test_bank_matrix_preserves_column_order_notes_and_currency(monkeypatch):
    rows=[['Name of BSP institution'],['header'],[None,'DIGITAL BANKS','','','',''],['Example Bank1','','FREE','₱15.00','₱20.00','₱25.00'],['Dollar Bank','','$1.00','**','₱0.00','*']]
    rows.extend([[f'Bank {chr(65+n//26)}{chr(65+n%26)}','','FREE','₱9.00','FREE','₱25.00'] for n in range(70)])
    page=SimpleNamespace(extract_text=lambda:'As of 31 October 2026\n1 [Example Bank] First 20 transfers/month.\nPage 1',extract_tables=lambda:[rows])
    class Document:
        pages=[page]
        def __enter__(self):return self
        def __exit__(self,*args):pass
    monkeypatch.setattr(expansion.pdfplumber,'open',lambda _:Document())
    result=expansion.parse_fees(b'')
    row=result[0]
    assert (row['pesonet_personal'],row['instapay_personal'],row['pesonet_corporate'],row['instapay_corporate'])==('FREE','₱15.00','₱20.00','₱25.00')
    assert row['source_date']=='2026-10-31' and row['category']=='Digital bank'
    assert 'First 20 transfers/month' in row['conditions']
    assert result[1]['pesonet_personal']=='$1.00'
    rows[2][0]='Changed Bank';rows[2][2]='free maybe'
    with pytest.raises(ValueError):expansion.parse_fees(b'')


def test_headlines_require_allowed_https_publisher_and_use_publication_date():
    feed='''<rss version="2.0"><channel><title>Business</title>
      <item><title>Diesel price rollback seen next week</title><link>https://www.gmanetwork.com/news/one</link><pubDate>Fri, 11 Dec 2026 00:00:00 GMT</pubDate></item>
      <item><title>Untrusted headline with another destination</title><link>https://evil.example/one</link></item>
      <item><title>Future economic headline</title><link>https://www.gmanetwork.com/news/two</link><pubDate>Fri, 11 Dec 2099 00:00:00 GMT</pubDate></item>
      </channel></rss>'''
    rows=expansion.parse_feed(feed,{'www.gmanetwork.com'})
    assert len(rows)==1 and rows[0]['category']=='energy'
    assert rows[0]['published_at']=='2026-12-11T00:00:00+00:00'
    assert 'content' not in rows[0]


def test_confirmed_fuel_requires_date_three_products_and_unambiguous_direction():
    html='<h1>Oil firms announce fuel price rollback</h1><article>Effective December 8, 2026. Gasoline reduced by P1.00 per liter. Diesel reduced by P2.00 per liter. Kerosene reduced by P1.50 per liter.</article>'
    rows=expansion.parse_fuel_news(html,'2026-12-07T08:00:00+00:00')
    assert [r['value'] for r in rows]==[-1,-2,-1.5]
    assert {r['effective_date'] for r in rows}=={'2026-12-08'}
    for bad in [html.replace('announce','may announce'),html.replace('December 8, 2026','Tuesday'),html.replace('Kerosene reduced by P1.50 per liter.','')]:
        with pytest.raises(ValueError):expansion.parse_fuel_news(bad,'2026-12-07')


def test_llm_attempt_hash_is_normalized_persistent_and_changed_content_only(tmp_path):
    path=tmp_path/'attempts.json'
    assert reserve_llm_attempt(path,'Daily wage PHP 500','I','model') is True
    assert reserve_llm_attempt(path,'Daily  wage\nPHP 500','I','model') is False
    assert reserve_llm_attempt(path,'Daily wage PHP 510','I','model') is True
    assert len(json.loads(path.read_text()))==2


def test_rrp_keeps_year_month_units_and_excludes_future_cells():
    header='<tr><td>2026</td>'+''.join('<td>'+month+'</td>' for month in ['January','February','March','April','May','June','July','August','September','October','November','December'])+'</tr>'
    row='<tr><td>31</td>'+''.join('<td>5.50</td>' for _ in range(12))+'</tr>'
    rows=expansion.parse_rrp('Target Reverse Repurchase<table>'+header+row+'</table>')
    assert any(r['period']=='2026-01-31' for r in rows)
    assert not any(r['period']=='2026-02-31' or r['period']=='2026-12-31' for r in rows)
    assert all(r['unit']=='% per annum' for r in rows)


def test_forecast_headlines_remain_links_without_article_fetches(monkeypatch):
    monkeypatch.setattr(expansion,'FEEDS',[('GMA','https://data.gmanetwork.com/feed',{'www.gmanetwork.com'})])
    class Fetcher:
        def get(self,name,url,daily):
            assert url=='https://data.gmanetwork.com/feed'
            return '<rss><channel><item><title>Diesel rollback seen next week</title><link>https://www.gmanetwork.com/fuel</link><pubDate>Fri, 11 Dec 2026 00:00:00 GMT</pubDate></item></channel></rss>'
        def invalid(self,*args):pytest.fail('Forecast should remain a valid headline')
    records=[]
    expansion.collect_news(Fetcher(),records)
    assert len(records)==1 and records[0]['kind']=='news'


def test_gir_expands_year_headers_without_shifting_spacer_columns():
    months=''.join('<td>'+m+'</td>' for m in ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'])
    html='<p>in million US dollars</p><table><tr><td>Label</td><td colspan="12">2025</td><td></td><td colspan="12">2026</td></tr><tr><td></td>'+months+'<td></td>'+months+'</tr><tr><td>Gross International Reserves</td>'+('<td>100,000.0</td>'*12)+'<td></td>'+('<td>105,000.0</td>'*12)+'</tr></table>'
    rows=expansion.parse_gir(html)
    assert rows[0]['period']=='2025-01-01' and rows[0]['value']==100000
    assert next(r for r in rows if r['period']=='2026-01-01')['value']==105000
    assert rows[-1]['unit']=='USD million'
