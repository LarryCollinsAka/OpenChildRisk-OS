// Run with Node.js against a seeded local Compose rehearsal with the alert demo enabled.
// Make playwright-core available to Node and install its Chromium browser beforehand.
// Usage: node infrastructure/verification/check-pilot-map.cjs https://localhost:18443 [--disabled]

const assert = require('node:assert/strict')
const { test } = require('node:test')
const { chromium } = require('playwright-core')

const origin = new URL(process.argv[2] ?? 'https://localhost:18443')
const mode = process.argv[3]
assert.ok(mode === undefined || mode === '--disabled', 'Use --disabled when the demo flag is off')
const demoDisabled = mode === '--disabled'
assert.ok(
    ['http:', 'https:'].includes(origin.protocol) && ['localhost', '127.0.0.1', '[::1]'].includes(origin.hostname),
    'Use a local Compose rehearsal URL',
)

// Exercise the browser's real URL and Referer construction without contacting OSM.
async function interceptTiles(page) {
    const requests = new Map()
    await page.route(url => /(^|\.)tile\.openstreetmap\.org$/i.test(url.hostname), async route => {
        const request = route.request()
        requests.set(request.url(), await request.headerValue('referer'))
        await route.fulfill({
            contentType: 'image/svg+xml',
            body: '<svg xmlns="http://www.w3.org/2000/svg" width="256" height="256"/>',
        })
    })

    return async function checkTiles() {
        const tile = page.locator('.leaflet-tile-pane img.leaflet-tile-loaded').first()
        await tile.waitFor({ state: 'attached', timeout: 5000 })
        const src = await tile.getAttribute('src')
        assert.match(src, /^https:\/\/tile\.openstreetmap\.org\/\d+\/\d+\/\d+\.png$/)
        assert.equal(requests.get(src), origin.origin + '/', 'tiles must send only the site origin')
        const credit = page.locator('.leaflet-control-attribution a[href="https://www.openstreetmap.org/copyright"]')
        assert.ok(await credit.isVisible(), 'missing visible OSM attribution')
        assert.equal(await credit.innerText(), 'OpenStreetMap contributors')
        requests.clear()
    }
}

async function pilotPinsInView(map) {
    return map.evaluate(element => {
        const viewport = element.getBoundingClientRect()
        const pins = [...element.querySelectorAll('.pilot-map-location')]
        const inView = pins.filter(pin => {
            const { x, y, width, height } = pin.getBoundingClientRect()
            const centerX = x + width / 2
            const centerY = y + height / 2
            return width > 0 && height > 0
                && centerX >= viewport.left && centerX <= viewport.right
                && centerY >= viewport.top && centerY <= viewport.bottom
        })
        return { total: pins.length, inView: inView.length }
    })
}

const testName = demoDisabled
    ? 'demo routes and links are unavailable when the feature flag is off'
    : 'pilot map keeps country bounds when switching after panning and zooming'

test(testName, { timeout: 30000 }, async () => {
    const browser = await chromium.launch()
    try {
        const page = await browser.newPage({
            viewport: { width: 1440, height: 960 },
            ignoreHTTPSErrors: true,
        })
        const checkTiles = await interceptTiles(page)
        if (demoDisabled) {
            const dashboard = await page.goto(new URL('/', origin).href, { waitUntil: 'domcontentloaded' })
            assert.equal(dashboard.status(), 200)
            await page.locator('.leaflet-container').waitFor()
            await checkTiles()
            assert.equal(await page.getByLabel(/^Country/).count(), 0)
            assert.equal(await page.getByRole('link', { name: /open (?:pilot map|alert) demo/i }).count(), 0)
            for (const path of ['/?country=nigeria', '/map-demo', '/map-demo?country=nigeria', '/alert-demo']) {
                const response = await page.goto(new URL(path, origin).href, { waitUntil: 'domcontentloaded' })
                assert.equal(response.status(), 404, path)
            }
            return
        }

        const scoringPosts = []
        page.on('request', request => {
            if (request.method() === 'POST' && ['/alert-demo/generate', '/api/alerts/generate'].includes(new URL(request.url()).pathname)) {
                scoringPosts.push(request.url())
            }
        })
        await page.goto(new URL('/', origin).href, { waitUntil: 'domcontentloaded' })
        await checkTiles()
        await page.getByRole('link', { name: 'Open pilot map demo' }).click()
        await page.waitForURL(new URL('/map-demo', origin).href)
        await checkTiles()
        const country = page.getByLabel(/^Country/)
        const map = page.locator('.leaflet-container')
        const mapPane = map.locator('.leaflet-map-pane')
        const zoomIn = map.getByRole('button', { name: 'Zoom in' })
        const zoomOut = map.getByRole('button', { name: 'Zoom out' })

        assert.equal(await country.inputValue(), 'CMR')
        await country.selectOption('NGA')
        assert.deepEqual(await pilotPinsInView(map), { total: 14, inView: 14 })

        // Check that zoom controls still change the requested tile zoom.
        const tileSelector = '.leaflet-tile-pane img'
        const tileZoom = await map.locator(tileSelector).first().evaluate(tile =>
            new URL(tile.src).pathname.split('/')[1])
        await zoomIn.click()
        await page.waitForFunction(({ selector, previousZoom }) =>
            [...document.querySelectorAll(selector)].some(tile =>
                new URL(tile.src).pathname.split('/')[1] !== previousZoom),
        { selector: tileSelector, previousZoom: tileZoom })
        await page.locator('.leaflet-zoom-anim').waitFor({ state: 'hidden' })
        await zoomOut.click()
        await page.locator('.leaflet-zoom-anim').waitFor({ state: 'hidden' })

        const { x, y, width, height } = await map.boundingBox()
        const centerX = x + width / 2
        const centerY = y + height / 2
        const beforePan = await mapPane.evaluate(pane => pane.style.transform)
        await page.mouse.move(centerX, centerY)
        await page.mouse.down()
        await page.mouse.move(centerX + 110, centerY + 45, { steps: 12 })
        await page.mouse.up()
        assert.notEqual(await mapPane.evaluate(pane => pane.style.transform), beforePan)

        // Switch both ways before any zoom animation completes, then check the settled viewport.
        await zoomIn.click()
        await country.selectOption('CMR')
        const cameroonPins = await pilotPinsInView(map)
        await country.selectOption('NGA')
        await page.locator('.leaflet-zoom-anim').waitFor({ state: 'hidden' })
        assert.deepEqual(
            await pilotPinsInView(map), { total: 14, inView: 14 },
            'All 14 Nigerian pilot markers should be visible after the zoom and country switch',
        )
        assert.ok(cameroonPins.total > 0)
        assert.equal(cameroonPins.inView, cameroonPins.total)

        const lga = page.getByLabel(/^Pilot LGA/)
        await lga.selectOption({ label: 'Jere' })
        const jereId = await lga.inputValue()
        assert.ok(jereId)
        await page.getByText('Jere · Borno State', { exact: true }).waitFor()
        await page.getByText(/GRID3 113.*11\.940512.*13\.183210/).waitFor()
        assert.equal(await page.getByRole('link', { name: /simulated.*alert/i }).count(), 0)
        await lga.selectOption('')
        await map.locator(`.pilot-map-location-${jereId}`).click()
        assert.equal(await lga.inputValue(), jereId)

        await country.selectOption('CMR')
        await page.getByRole('link', { name: 'Run the simulated Cameroon alert' }).waitFor()
        await country.selectOption('NGA')
        assert.equal(await lga.inputValue(), '')
        assert.equal(await page.getByRole('link', { name: /simulated.*alert/i }).count(), 0)
        assert.deepEqual(await lga.locator('optgroup').evaluateAll(groups =>
            groups.map(group => [group.label, group.children.length])),
        [['Borno', 3], ['Jigawa', 4], ['Kaduna', 4], ['Kano', 3]])

        await page.goto(new URL('/?country=nigeria', origin).href, { waitUntil: 'domcontentloaded' })
        await checkTiles()
        await page.getByText('Risk assessment and alerts are pending local validation.').waitFor()
        const dashboardLga = page.getByLabel('Find an LGA on the map')
        assert.equal(await dashboardLga.locator('optgroup').count(), 4)
        assert.equal(await dashboardLga.locator('optgroup option').count(), 14)
        await dashboardLga.selectOption({ label: 'Jere' })
        const details = page.locator('section[aria-live="polite"]')
        await details.getByText('Jere · Borno State').waitFor()
        assert.equal(await page.getByRole('button', { name: 'Jere', exact: true }).getAttribute('aria-pressed'), 'true')
        const popup = page.locator('.leaflet-popup')
        await popup.getByText('GRID3 113').waitFor()
        assert.equal(await popup.getByText(/risk|children|severity/i).count(), 0)
        assert.equal(await page.getByRole('link', { name: 'Open alert demo' }).count(), 0)

        await page.getByRole('button', { name: 'Dala', exact: true }).click()
        await details.getByText('Dala · Kano State').waitFor()
        assert.equal(await dashboardLga.locator('option:checked').innerText(), 'Dala')
        await country.selectOption('cameroon')
        await page.getByRole('link', { name: 'Open alert demo' }).waitFor()
        assert.equal(await dashboardLga.count(), 0)
        await country.selectOption('nigeria')
        await dashboardLga.waitFor()
        assert.equal(await dashboardLga.inputValue(), '')

        await page.goto(new URL('/map-demo?country=nigeria&district_id=invalid', origin).href, { waitUntil: 'domcontentloaded' })
        assert.equal(await lga.inputValue(), '')
        const blocked = await page.goto(new URL('/alert-demo?country=nigeria&district_id=invalid', origin).href, { waitUntil: 'domcontentloaded' })
        assert.equal(blocked.status(), 404)
        assert.deepEqual(scoringPosts, [])
    } finally {
        await browser.close()
    }
})
