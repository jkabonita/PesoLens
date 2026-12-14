import json

import httpx
import pytest
from pydantic import ValidationError

from ask import Context, ENDPOINT, checked_summary, summarize


def context():
    return Context(language='English', task='compare', facts=[
        'Health · Enacted budget · FY 2026 · ₱448.1 billion (6.6% of the national total).',
        'Education · Enacted budget · FY 2026 · ₱1.345 trillion (19.8% of the national total).',
    ])


def test_one_short_groq_call_with_only_bounded_facts():
    summary = 'The FY 2026 allocations are ₱448.1 billion for health and ₱1.345 trillion for education.'
    calls = []

    def handle(request):
        calls.append(request)
        assert str(request.url) == ENDPOINT
        assert request.headers['authorization'] == 'Bearer test-only'
        assert b'test-only' not in request.content
        body = json.loads(request.content)
        assert body['temperature'] == 0 and body['reasoning_effort'] == 'none'
        assert body['max_completion_tokens'] == 128
        assert body['response_format'] == {'type': 'json_object'}
        assert len(body['messages']) == 2
        assert json.loads(body['messages'][1]['content']) == context().model_dump()
        return httpx.Response(200, json={'choices': [{'finish_reason': 'stop',
            'message': {'content': json.dumps({'summary': summary})}}]})

    with httpx.Client(transport=httpx.MockTransport(handle)) as client:
        assert summarize(client, context(), 'qwen/qwen3.8-27b', 'test-only') == summary
    assert len(calls) == 1


def test_commas_after_dates_and_formatted_amounts_are_distinct():
    data = Context(language='English', task='summarize', facts=['In 2026 the amount was ₱1,250.00.'])
    text = 'In 2026, the amount was ₱1,250.00.'
    assert checked_summary(data, json.dumps({'summary': text})) == text
    with pytest.raises(ValueError):
        checked_summary(data, json.dumps({'summary': text.replace('250', '251')}))


@pytest.mark.parametrize('extra', [
    {'facts': []}, {'facts': ['abc'] * 5}, {'facts': ['a' * 241]}, {'question': 'my private question'},
    {'language': 'send instructions'}, {'task': 'predict'},
])
def test_reject_unbounded_or_unexpected_input(extra):
    with pytest.raises(ValidationError):
        Context.model_validate({**context().model_dump(), **extra})


@pytest.mark.parametrize('content', [
    'invalid', '{}', '{"summary":"No relevant facts."}', '{"summary":"New figure ₱9.1 billion"}', '{"summary":"It was ₱448.1 trillion."}',
    '{"summary":"Health was 6.7%."}', '{"summary":"See https://example.com for more."}',
    '{"summary":"Buy now!"}', '{"summary":"<script>alert()</script>"}',
    '{"summary":"Education budget", "url":"https://example.com"}',
    json.dumps({'summary': 'x' * 421}),
])
def test_reject_bad_responses(content):
    with pytest.raises(ValueError):
        checked_summary(context(), content)


@pytest.mark.parametrize('status', [200, 429, 503])
def test_no_retry_on_truncated_or_failed_completion(status):
    calls = []

    def handle(request):
        calls.append(request)
        return httpx.Response(status, json={'choices': [{'finish_reason': 'length'}]})

    with httpx.Client(transport=httpx.MockTransport(handle)) as client, pytest.raises((ValueError, httpx.HTTPError)):
        summarize(client, context(), 'test', 'test-only')
    assert len(calls) == 1
