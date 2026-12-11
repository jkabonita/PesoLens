from pathlib import Path
import sys
sys.path.insert(0,str(Path(__file__).parent))
import pytest
from refresh import validate_proposals,wage_section,px_rows


def test_extracts_only_daily_section():
    html='<nav>CURRENT DAILY MINIMUM WAGE RATES</nav><h2>CURRENT DAILY MINIMUM WAGE RATES</h2><p>Wage Order TEST Daily 500</p><h2>MINIMUM WAGE RATES FOR DOMESTIC WORKERS</h2><p>Monthly 7000</p>'
    assert 'Monthly 7000' not in wage_section(html)
    assert 'Daily 500' in wage_section(html)


def test_ungrounded_llm_numbers_and_quotes_are_rejected():
    row={'category':'Non-agriculture','wage_order':'TEST-1','effective_date':'2026-12-14','daily_min_php':545,'daily_max_php':545,'evidence_quote':'Non-agriculture PHP 545.00 on December 14, 2026'}
    assert len(validate_proposals([row],row['evidence_quote']))==1
    with pytest.raises(ValueError):validate_proposals([row],'Unrelated source text')
    row['daily_min_php']=600;row['daily_max_php']=600
    with pytest.raises(ValueError):validate_proposals([row],row['evidence_quote'])


def test_zero_and_inverted_wages_are_rejected():
    row={'category':'Agriculture','wage_order':'TEST-1','effective_date':'2026-12-14','daily_min_php':0,'daily_max_php':500,'evidence_quote':'Agriculture 0.00 and 500.00'}
    with pytest.raises(ValueError):validate_proposals([row],row['evidence_quote'])
    row['daily_min_php']=600
    with pytest.raises(ValueError):validate_proposals([row],row['evidence_quote'])


def test_partial_currency_number_match_is_not_evidence():
    row={'category':'Agriculture','wage_order':'TEST-1','effective_date':'2026-12-14','daily_min_php':45,'daily_max_php':45,'evidence_quote':'Agriculture PHP 545.00 per day'}
    with pytest.raises(ValueError):validate_proposals([row],row['evidence_quote'])


def test_psa_price_geography_uses_the_controlled_aliases():
    from refresh import region_code
    assert region_code('..I - Ilocos Region')=='I'
    assert region_code('..XIII - Caraga')=='CARAGA'
    assert region_code('..Region I (Ilocos Region)')=='I'
    assert region_code('....Ilocos Norte') is None
