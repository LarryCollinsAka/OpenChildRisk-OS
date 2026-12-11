// Run with Node.js against a seeded local Compose rehearsal with the alert demo enabled.
// Make playwright-core available to Node and install its Chromium browser beforehand.
// Usage: node infrastructure/verification/check-pilot-map.cjs https://localhost:18443

const assert = require('node:assert/strict')
const { test } = require('node:test')
const { chromium } = require('playwright-core')

const origin = new URL(process.argv[2] ?? 'https://localhost:18443')
assert.ok(
    ['http:', 'https:'].includes(origin.protocol) && ['localhost', '127.0.0.1', '[::1]'].includes(origin.hostname),
    'Use a local Compose rehearsal URL',
)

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

test('pilot map keeps country bounds when switching after panning and zooming', { timeout: 30000 }, async () => {
    const browser = await chromium.launch()
    try {
        const page = await browser.newPage({
            viewport: { width: 1440, height: 960 },
            ignoreHTTPSErrors: true,
        })
        await page.goto(new URL('/map-demo', origin).href, { waitUntil: 'domcontentloaded' })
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
        const alertLink = page.getByRole('link', { name: 'Run the simulated Nigeria alert' })
        const alertUrl = new URL(await alertLink.getAttribute('href'), origin)
        assert.equal(alertUrl.pathname, '/alert-demo')
        assert.equal(alertUrl.searchParams.get('country'), 'nigeria')
        assert.ok(await lga.inputValue())
        assert.equal(alertUrl.searchParams.get('district_id'), await lga.inputValue())

        await country.selectOption('CMR')
        await page.getByRole('link', { name: 'Run the simulated Cameroon alert' }).waitFor()
        await country.selectOption('NGA')
        assert.equal(await lga.inputValue(), '')
        assert.equal(new URL(await alertLink.getAttribute('href'), origin).searchParams.has('district_id'), false)
    } finally {
        await browser.close()
    }
})
