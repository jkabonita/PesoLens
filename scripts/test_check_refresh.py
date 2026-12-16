import io
import json
import sys
from pathlib import Path

import pytest

sys.path.insert(0, str(Path(__file__).parent))
import check_refresh


def response(states, enabled=True):
    return io.BytesIO(json.dumps({'enabled': enabled, 'jobs': {key: {'state': state} for key, state in states.items()}}).encode())


def test_daily_check_waits_for_all_related_modes_and_uses_only_public_status(monkeypatch):
    monkeypatch.setenv('DEPLOYMENT_URL', 'https://example.test/')
    replies = iter([response({'daily': 'ok', 'context': 'running', 'fuel': 'ok'}),
                    response({'daily': 'ok', 'context': 'ok', 'fuel': 'ok'})])
    calls = []
    def fetch(url, timeout):
        calls.append((url, timeout))
        return next(replies)
    monkeypatch.setattr(check_refresh, 'urlopen', fetch)
    monkeypatch.setattr(check_refresh.time, 'sleep', lambda seconds: None)
    check_refresh.check('daily', wait=120)
    assert len(calls) == 2
    assert all(url == 'https://example.test/api/v1/refresh-status' and 0 < timeout <= 30 for url, timeout in calls)


def test_gitlab_schedule_still_selects_mode_without_arguments(monkeypatch):
    monkeypatch.setenv('DEPLOYMENT_URL', 'https://example.test')
    monkeypatch.setenv('CI_PIPELINE_SCHEDULE_DESCRIPTION', 'News and confirmed fuel reports')
    monkeypatch.setattr(check_refresh, 'urlopen', lambda *a, **kw: response({'news': 'ok'}))
    check_refresh.check()


@pytest.mark.parametrize('mode', ['context', 'fuel'])
def test_manual_checks_support_individual_daily_components(monkeypatch, mode):
    monkeypatch.setenv('DEPLOYMENT_URL', 'https://example.test')
    monkeypatch.setattr(check_refresh, 'urlopen', lambda *a, **kw: response({mode: 'ok'}))
    check_refresh.check(mode, wait=0)


@pytest.mark.parametrize('state,enabled,message', [
    ('failed', True, 'Source refresh failed'),
    ('pending', False, 'Hosted refresh is disabled'),
    ('pending', True, 'Timed out'),
])
def test_failed_disabled_or_pending_sources_do_not_report_success(monkeypatch, state, enabled, message):
    monkeypatch.setenv('DEPLOYMENT_URL', 'https://example.test')
    monkeypatch.setattr(check_refresh, 'urlopen', lambda *a, **kw: response({'news': state}, enabled))
    monkeypatch.setattr(check_refresh.time, 'sleep', lambda seconds: pytest.fail('Check exceeded its wait budget'))
    with pytest.raises(SystemExit, match=message):
        check_refresh.check('news', wait=0)


@pytest.mark.parametrize('failure', [OSError('Unavailable'), ValueError('Invalid JSON')])
def test_network_or_json_failure_stays_within_wait_budget(monkeypatch, failure):
    monkeypatch.setenv('DEPLOYMENT_URL', 'https://example.test')
    def fetch(*a, **kw):
        raise failure
    monkeypatch.setattr(check_refresh, 'urlopen', fetch)
    with pytest.raises(SystemExit, match='Timed out'):
        check_refresh.check('news', wait=0)
