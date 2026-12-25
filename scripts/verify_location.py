"""Check the running PesoLens site in Chromium with simulated location responses."""

import os

from playwright.sync_api import expect, sync_playwright


BASE = os.environ.get('PESOLENS_BASE_URL', 'http://127.0.0.1:8000').rstrip('/')
PLACE = {'region': 'V', 'region_name': 'Bicol Region', 'city': 'Naga', 'message': 'Confirm your workplace region.'}


def check_location(browser, mode):
    context = browser.new_context(
        viewport={'width': 1440 if mode == 'allow' else 390, 'height': 844},
        geolocation={'latitude': 13.62147, 'longitude': 123.18235},
        permissions=['geolocation'] if mode == 'allow' else [],
    )
    page = context.new_page()
    requests = []
    errors = []
    page.on('pageerror', lambda error: errors.append(str(error)))

    def respond(route):
        request = route.request
        assert request.method == 'POST' and request.headers.get('x-csrf-token')
        requests.append((request.url.split('/')[-1], request.post_data_json))
        if mode == 'limited':
            route.fulfill(status=429, headers={'Retry-After': '600'}, json={})
        else:
            route.fulfill(json=PLACE)

    page.route('**/tools/location/*', respond)
    if mode != 'allow':
        page.add_init_script("""
            navigator.permissions.query = async () => ({state: 'prompt'});
            navigator.geolocation.getCurrentPosition = (accept, reject) => {
                sessionStorage.prompts = Number(sessionStorage.prompts || 0) + 1;
                reject({code: 1});
            };
        """)

    page.goto(BASE + '/location')
    region = page.locator('#location-region')
    status = page.locator('#location-status')
    expect(page.locator('#auto-location')).to_have_count(0)
    expected = 'limit reached' if mode == 'limited' else ('Nominatim' if mode == 'allow' else 'IPWhois')
    expect(status).to_contain_text(expected)
    assert page.evaluate('document.documentElement.scrollWidth <= innerWidth')
    page.reload()
    expect(status).to_contain_text(expected)
    if mode != 'allow':
        assert page.evaluate('sessionStorage.prompts') == '1'
    if mode != 'limited':
        expect(region).to_have_value('V')
        expect(page.locator('#region-link')).to_have_attribute('href', '/wages?region=V#calculator')

    region.select_option('VII')
    page.reload()
    expect(region).to_have_value('VII')
    page.locator('#clear-location').click()
    page.reload()
    expect(status).to_contain_text('Location is off')
    assert requests == ([('device', {'latitude': 13.62, 'longitude': 123.18})] if mode == 'allow' else [('ip', {})])
    assert not errors, errors
    context.close()


if __name__ == '__main__':
    with sync_playwright() as playwright:
        chromium = playwright.chromium.launch()
        for mode in ('allow', 'decline', 'limited'):
            check_location(chromium, mode)
            print(f'{mode} passed')
        chromium.close()
