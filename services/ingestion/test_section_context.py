import json
from types import SimpleNamespace

import pytest

from section_context import parse_context, collect_context, SOURCES


def test_context_keeps_approved_links_without_inventing_financial_values():
    source = SOURCES[0]
    html = '<title>Wage orders</title><meta name="description" content="Official wage guidance"><a href="/wage-orders/">Regional wage orders</a><a href="https://evil.example/wage">Wage trap</a><a href="http://nwpc.dole.gov.ph/old">Wage insecure</a>'
    row = parse_context(html, source)
    assert row['sections'] == ['wages', 'location']
    assert row['links'] == [{'title': 'Regional wage orders', 'url': 'https://nwpc.dole.gov.ph/wage-orders/'}]
    assert row['published_at'] is None and 'value' not in row
    assert row['description'] == 'Official wage guidance'


def test_markdown_recovery_only_uses_explicit_approved_links():
    source = SOURCES[0]
    row = parse_context('[Current wage orders](https://nwpc.dole.gov.ph/orders/) [Wage fraud](https://evil.example/)', source, markdown=True)
    assert len(row['links']) == 1 and not row['description']
    with pytest.raises(ValueError): parse_context('Wage PHP 999 has no source link.', source, markdown=True)


def test_context_falls_back_after_direct_and_rendered_parser_failure(monkeypatch):
    import section_context
    source = SOURCES[0]; monkeypatch.setattr(section_context, 'SOURCES', [source])
    class Fetcher:
        checks = []
        fallback = SimpleNamespace(enabled=True, get=lambda *args: ('[Current wage orders](https://nwpc.dole.gov.ph/orders/)', '2026-12-13T00:00:00+00:00', False))
        def get(self, *args, **kwargs): return '<html>unusable layout</html>'
        def render(self, *args, **kwargs): raise ValueError('provider unavailable')
        def invalid(self, *args): pass
    f = Fetcher(); records = []; collect_context(f, records)
    assert len(records) == 1 and records[0]['retrieval_method'] == 'llamaparse-fast'
    assert f.checks[0]['status'] == 'ok'


def test_every_section_has_registered_context():
    assert set().union(*(set(s['sections']) for s in SOURCES)) == {'wages','economy','exchange','budgets','banks','fuel','news','crypto','taxes','location'}


def test_context_prioritizes_content_and_labels_generic_markdown_links():
    source = SOURCES[2]
    content = '<nav><a href="/bank">Bank navigation</a></nav><main><p>' + 'Statistics ' * 15 + '</p><a href="/rates and prices">Exchange rate statistics</a></main>'
    row = parse_context(content.encode(), source)
    assert row['title'] == source['name']
    assert row['links'][0]['url'] == 'https://www.bsp.gov.ph/rates%20and%20prices'
    mari = next(s for s in SOURCES if s['name'].startswith('MariBank'))
    row = parse_context('### Interest Earnings\n\n[Learn More](https://www.maribank.ph/help-center/article/10034)', mari, markdown=True)
    assert row['links'][0]['title'] == 'Interest Earnings: Learn More'
