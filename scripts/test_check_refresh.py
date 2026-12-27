import io
import json
import sys
from pathlib import Path

import pytest

sys.path.insert(0, str(Path(__file__).parent))
import check_refresh


@pytest.fixture(autouse=True)
def private_api_token(monkeypatch):
    monkeypatch.setenv('PESOLENS_API_TOKEN', 'test-server-token-' * 4)


def response(states, enabled=True):
    return io.BytesIO(json.dumps({'enabled': enabled, 'jobs': {key: {'state': state} for key, state in states.items()}}).encode())


def test_daily_check_waits_for_all_related_modes_and_authenticates_private_status(monkeypatch):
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
    assert all(request.full_url == 'https://example.test/api/v1/refresh-status' and 0 < timeout <= 30 for request, timeout in calls)
    assert all(request.get_header('Authorization') == 'Bearer ' + 'test-server-token-' * 4 for request, _ in calls)


def test_failed_news_does_not_abandon_inflight_jobs_or_hide_failure(monkeypatch, capsys):
    monkeypatch.setenv('DEPLOYMENT_URL', 'https://example.test')
    jobs = {key: 'ok' for key in check_refresh.JOBS}
    replies = iter([response({**jobs, 'news': 'failed', 'crypto': state}) for state in ('running', 'ok')])
    monkeypatch.setattr(check_refresh, 'urlopen', lambda *a, **kw: next(replies))
    monkeypatch.setattr(check_refresh.time, 'sleep', lambda seconds: None)
    with pytest.raises(SystemExit, match='Source refresh failed: news'):
        check_refresh.check('all', wait=120)
    assert len(capsys.readouterr().out.splitlines()) == 2


def test_default_wait_covers_news_recovery_after_feed_lock_expires(monkeypatch):
    monkeypatch.setenv('DEPLOYMENT_URL', 'https://example.test')
    elapsed = 0

    def advance(seconds):
        nonlocal elapsed
        elapsed += seconds

    def fetch(*args, **kwargs):
        state = 'retrying' if elapsed < 2400 else 'running' if elapsed < 2550 else 'ok'
        return response({'news': state})

    monkeypatch.setattr(check_refresh.time, 'monotonic', lambda: elapsed)
    monkeypatch.setattr(check_refresh.time, 'sleep', advance)
    monkeypatch.setattr(check_refresh, 'urlopen', fetch)
    check_refresh.check('news')
    assert elapsed == 2550
    with pytest.raises(SystemExit, match='Wait must be between'):
        check_refresh.check('news', wait=3001)


def test_hosted_schedule_still_selects_mode_without_arguments(monkeypatch):
    monkeypatch.setenv('DEPLOYMENT_URL', 'https://example.test')
    monkeypatch.setenv('CI_PIPELINE_SCHEDULE_DESCRIPTION', 'News and confirmed fuel reports')
    monkeypatch.setattr(check_refresh, 'urlopen', lambda *a, **kw: response({'news': 'ok'}))
    check_refresh.check()


def test_all_jobs_are_checked_after_waking_a_sleeping_service(monkeypatch):
    monkeypatch.setenv('DEPLOYMENT_URL', 'https://example.test')
    replies = iter([response({key: ('retrying' if key == 'daily' else 'ok') for key in check_refresh.JOBS}),
                    response({key: 'ok' for key in check_refresh.JOBS})])
    monkeypatch.setattr(check_refresh, 'urlopen', lambda *a, **kw: next(replies))
    monkeypatch.setattr(check_refresh.time, 'sleep', lambda seconds: None)
    check_refresh.check('all', wait=120)
    with pytest.raises(StopIteration):
        next(replies)


@pytest.mark.parametrize('payload', [[], {}, {'enabled': 'true', 'jobs': {}},
                                     {'enabled': True, 'jobs': {}},
                                     {'enabled': True, 'jobs': {'news': {'state': 'unknown'}}}])
def test_incomplete_or_invalid_status_cannot_pass(monkeypatch, payload):
    monkeypatch.setenv('DEPLOYMENT_URL', 'https://example.test')
    monkeypatch.setattr(check_refresh, 'urlopen', lambda *a, **kw: io.BytesIO(json.dumps(payload).encode()))
    with pytest.raises(SystemExit, match='Invalid'):
        check_refresh.check('news', wait=0)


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


def test_missing_api_credential_fails_before_network_access(monkeypatch):
    monkeypatch.setenv('DEPLOYMENT_URL', 'https://example.test')
    monkeypatch.delenv('PESOLENS_API_TOKEN')
    monkeypatch.setattr(check_refresh, 'urlopen', lambda *a, **kw: pytest.fail('Unexpected network access'))
    with pytest.raises(SystemExit, match='PESOLENS_API_TOKEN'):
        check_refresh.check('news', wait=0)


def test_invalid_api_credential_fails_without_retry_or_secret_output(monkeypatch):
    from urllib.error import HTTPError
    monkeypatch.setenv('DEPLOYMENT_URL', 'https://example.test')
    def denied(*args, **kwargs):
        raise HTTPError('https://example.test/api/v1/refresh-status', 404, 'Not found', {}, None)
    monkeypatch.setattr(check_refresh, 'urlopen', denied)
    monkeypatch.setattr(check_refresh.time, 'sleep', lambda seconds: pytest.fail('Should not retry denied credentials'))
    with pytest.raises(SystemExit, match='Private status access denied'):
        check_refresh.check('news', wait=120)


def test_status_credential_is_not_forwarded_on_redirect(monkeypatch):
    from urllib.request import HTTPRedirectHandler
    monkeypatch.setenv('DEPLOYMENT_URL', 'https://example.test')
    def fetch(request, timeout):
        assert request.get_header('Authorization') == 'Bearer ' + 'test-server-token-' * 4
        redirected = HTTPRedirectHandler().redirect_request(request, None, 302, 'Found', {}, 'https://other.test/status')
        assert redirected.get_header('Authorization') is None
        return response({'news': 'ok'})
    monkeypatch.setattr(check_refresh, 'urlopen', fetch)
    check_refresh.check('news', wait=0)
