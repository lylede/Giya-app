"""Run against a disposable signed-in trip with >=2 unvisited, mapped churches.
Set GIYA_TEST_EMAIL, GIYA_TEST_PASSWORD, GIYA_TEST_TRIP_URL and optionally
GIYA_SCREENSHOTS_DIR. Requires Python Playwright. Never use a production trip.
"""
import math
import os
from pathlib import Path
from playwright.sync_api import sync_playwright

POSITION = {"latitude": 10.3, "longitude": 123.9}

def distance(stop):
    lat, lng = math.radians(float(stop['lat'])), math.radians(float(stop['lng']))
    base = math.radians(POSITION['latitude'])
    delta = math.radians(float(stop['lng']) - POSITION['longitude'])
    return 2 * math.asin(math.sqrt(math.sin((lat-base)/2)**2 + math.cos(base)*math.cos(lat)*math.sin(delta/2)**2))

def run():
    url = os.environ['GIYA_TEST_TRIP_URL']
    output = Path(os.environ.get('GIYA_SCREENSHOTS_DIR', '/tmp/browser/giya-order'))
    output.mkdir(parents=True, exist_ok=True)
    with sync_playwright() as p:
        browser = p.chromium.launch(headless=True)
        context = browser.new_context(service_workers='block', viewport={"width":1280,"height":1800}, geolocation=POSITION, permissions=['geolocation'])
        page = context.new_page()
        errors = []
        page.on('pageerror', lambda error: errors.append(str(error)))
        def expose_map(route):
            response = route.fetch()
            route.fulfill(response=response, body=response.text() + '\nGiyaLeaflet.pilgrimage=((fn)=>(cfg)=>{const instance=fn(cfg);window.__testMap=instance.map;return instance;})(GiyaLeaflet.pilgrimage);')
        page.route('**/giya-leaflet.js*', expose_map)
        page.goto(url.split('/plan/')[0] + '/login')
        page.locator('input[type=email]').fill(os.environ['GIYA_TEST_EMAIL'])
        page.locator('input[type=password]').fill(os.environ['GIYA_TEST_PASSWORD'])
        page.get_by_role('button', name='Sign In', exact=True).click()
        page.wait_for_url(lambda u: '/login' not in u)
        page.goto(url, wait_until='networkidle')
        page.wait_for_selector('.is-map-ready')
        if page.locator('.gt-root').count():
            page.locator('.gt-root button').filter(has_text='Skip').click()
        assert page.evaluate('Boolean(window.GiyaActive)'), 'Editor cannot reach the active controller'
        original = page.evaluate('window.GiyaActive.getStops()')
        todo = [s for s in original if not s['visited'] and s['lat'] is not None]
        assert len(todo) >= 2, 'Use a disposable trip with at least two mapped unvisited stops'
        document_requests = []
        page.on('request', lambda req: document_requests.append(req.url) if req.resource_type == 'document' else None)
        page.evaluate('window.__beforeMap=window.__testMap;window.__beforeCenter=window.__testMap.getCenter();window.__beforeZoom=window.__testMap.getZoom()')
        # Each mode must update the actual sidebar, current church and every map pin.
        for mode in ['nearest', 'farthest']:
            page.locator('#editStopsBtn').click()
            with page.expect_response(lambda r:'/stops/arrange' in r.url and r.request.method=='POST') as response:
                page.locator('[data-mode='+mode+']').click()
                assert page.locator('#esDone').is_disabled(), 'Done must wait for the saved order'
            data = response.value.json()
            assert data['ok']
            page.wait_for_function("document.querySelector('[data-mode="+mode+"]').getAttribute('aria-pressed')==='true'")
            saved = data['stops']
            pending = [s for s in saved if not s['visited']]
            expected_first = (min if mode=='nearest' else max)(todo, key=distance)['id']
            assert pending[0]['id'] == expected_first, mode+' did not start at the chosen distance'
            page.locator('#esDone').click()
            assert not page.locator('#editStopsModal').is_visible()
            assert page.evaluate('window.GiyaActive.getStops()') == saved
            assert page.locator('#currentName').inner_text() == pending[0]['name']
            rows = page.locator('#stopList .stop-item').all_inner_texts()
            assert len(rows)==len(saved)
            for row, stop in zip(rows, saved):
                assert stop['name'] in row, 'Sidebar church order is stale'
                if not stop['visited']: assert row.strip().split('\n')[0] == str(stop['order'])
            pins = page.evaluate(r'''() => {const out=[];window.__testMap.eachLayer(layer=>{if(layer instanceof L.Marker && layer.getElement()?.querySelector('.giya-numpin-body'))out.push({name:layer.getPopup().getContent().match(/<strong>(.*?)<\/strong>/)[1],number:layer.getElement().querySelector('.giya-numpin-body').textContent});});return out;}''')
            for stop in saved:
                if stop['lat'] is None or stop['lng'] is None: continue
                pin = next(pin for pin in pins if pin['name']==stop['name'])
                assert pin['number'] == ('✓' if stop['visited'] else str(stop['order'])), 'Map pin number is stale'
            endpoints = page.evaluate('''() => {const out=[];window.__testMap.eachLayer(layer=>{if(layer instanceof L.Polyline){const points=layer.getLatLngs();if(points.length>=2 && points[0].lat!=null)out.push([points[0].lat,points[0].lng,points[points.length-1].lat,points[points.length-1].lng]);}});return out;}''')
            mapped = [s for s in saved if s['lat'] is not None and s['lng'] is not None]
            for a,b in zip(mapped, mapped[1:]):
                expected = [float(a['lat']),float(a['lng']),float(b['lat']),float(b['lng'])]
                # The roads service snaps church coordinates to nearby streets.
                assert any(all(abs(x-y)<0.002 for x,y in zip(leg,expected)) for leg in endpoints), 'Route still follows the old order: '+str({'expected':expected,'actual':endpoints})
            assert page.evaluate('window.__beforeMap===window.__testMap && window.__beforeZoom===window.__testMap.getZoom() && window.__beforeCenter.equals(window.__testMap.getCenter())')
            assert not document_requests, 'Sorting reloaded the page'
            print(mode+': sidebar, current church, numbered pins, route and same map verified')
        page.screenshot(path=str(output/'desktop-applied.png'))
        # Read the saved order back after a genuine page load.
        page.reload(wait_until='networkidle')
        assert page.evaluate('window.GiyaActive.getStops()') == saved, 'Saved order did not persist'
        print('Saved order verified after reload')
        for width,height,label in [(1280,1800,'desktop'),(576,728,'compact'),(390,844,'mobile'),(320,740,'small-mobile')]:
            page.set_viewport_size({'width':width,'height':height})
            page.locator('#editStopsBtn').click()
            page.locator('#esSearch').blur()
            page.locator('.es-box').evaluate('(e)=>e.scrollTop=e.scrollHeight')
            toolbar = page.locator('.es-head').bounding_box()
            buttons = page.locator('#apArrange').bounding_box()
            assert toolbar and buttons and buttons['y'] >= toolbar['y']+toolbar['height'], 'Header overlaps sorting buttons'
            assert not page.evaluate('document.documentElement.scrollWidth>innerWidth')
            page.screenshot(path=str(output/(label+'-editor.png')))
            page.locator('#esDone').click()
            page.screenshot(path=str(output/(label+'-applied.png')))
            print(label+': buttons unobscured, no horizontal overflow')
        assert not errors, errors
        browser.close()

if __name__ == '__main__':
    run()
