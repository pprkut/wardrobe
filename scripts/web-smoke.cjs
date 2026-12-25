// SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
// SPDX-License-Identifier: AGPL-3.0-or-later

// Walks through the web UI in a headless browser (scripts/web-smoke.sh
// starts the server and makes the user). What the unit tests can't show:
// that the built app runs in Nextcloud's page, against the real API,
// without an error. Everything it enters is invented.

const zlib = require('node:zlib')
const { chromium } = require('playwright')

const base = process.env.WARDROBE_SMOKE_URL
const out = process.env.WARDROBE_SMOKE_OUT

/**
 * A PNG of one colour with a darker block in it, made here so that no
 * image has to be kept in the repository.
 *
 * @param {number} width its width
 * @param {number} height its height
 */
function picture(width, height) {
	const crc = (buffer) => zlib.crc32(buffer) >>> 0
	const chunk = (type, data) => {
		const body = Buffer.concat([Buffer.from(type), data])
		const head = Buffer.alloc(4)
		head.writeUInt32BE(data.length)
		const tail = Buffer.alloc(4)
		tail.writeUInt32BE(crc(body))
		return Buffer.concat([head, body, tail])
	}
	const header = Buffer.alloc(13)
	header.writeUInt32BE(width, 0)
	header.writeUInt32BE(height, 4)
	header.set([8, 2, 0, 0, 0], 8)
	const rows = Buffer.alloc((width * 3 + 1) * height)
	for (let y = 0; y < height; y++) {
		for (let x = 0; x < width; x++) {
			const inside = x > width * 0.25 && x < width * 0.75 && y > height * 0.15 && y < height * 0.85
			rows.set(inside ? [40, 90, 160] : [230, 230, 225], y * (width * 3 + 1) + 1 + x * 3)
		}
	}
	return Buffer.concat([
		Buffer.from([0x89, 0x50, 0x4e, 0x47, 0x0d, 0x0a, 0x1a, 0x0a]),
		chunk('IHDR', header),
		chunk('IDAT', zlib.deflateSync(rows)),
		chunk('IEND', Buffer.alloc(0)),
	])
}

/**
 *
 */
async function main() {
	const browser = await chromium.launch({ executablePath: process.env.WARDROBE_SMOKE_BROWSER || undefined })
	const page = await browser.newPage({ viewport: { width: 1280, height: 900 } })
	const problems = []
	page.on('console', (message) => {
		// Nextcloud can't draw a favicon without PHP's imagick: not ours.
		if (message.type() === 'error' && !message.location().url.includes('/apps/theming/favicon')) {
			problems.push(`console: ${message.text()} ${message.location().url}`)
		}
	})
	page.on('pageerror', (error) => problems.push(`page: ${error.message}`))
	page.on('response', (response) => {
		if (response.status() >= 400 && response.url().includes('/apps/wardrobe')) {
			problems.push(`${response.status()} ${response.url()}`)
		}
	})
	// The page scrolls within Nextcloud's frame, so a picture of all of it
	// needs a window that is high enough.
	const shot = async (name, width = 1280) => {
		const height = await page.evaluate(() => {
			const content = document.querySelector('.wdr-page')
			return content === null ? 900 : Math.max(900, Math.min(6000, Math.ceil(content.scrollHeight) + 120))
		})
		await page.setViewportSize({ width, height })
		await page.screenshot({ path: `${out}/${name}.png` })
		await page.setViewportSize({ width: 1280, height: 900 })
	}
	const loaded = (selector) => page.waitForFunction((css) => {
		const image = document.querySelector(css)
		return image !== null && image.complete && image.naturalWidth > 0
	}, selector)

	await page.goto(`${base}/index.php/login`)
	await page.fill('input[name="user"]', process.env.WARDROBE_SMOKE_USER)
	await page.fill('input[name="password"]', process.env.OC_PASS)
	await page.click('button[type="submit"]')
	await page.waitForLoadState('networkidle')

	await page.goto(`${base}/index.php/apps/wardrobe/`)
	await page.waitForSelector('h2')

	// An item with a value in every part of the form.
	await page.click('text=New item')
	await page.waitForSelector('#wdr-item-category')
	const shirts = await page.$eval('#wdr-item-category', (select) => [...select.options].find((option) => option.textContent.includes('T-shirts'))?.value)
	await page.selectOption('#wdr-item-category', shirts)
	await page.fill('#wdr-item-name', 'Striped shirt')
	await page.fill('#wdr-item-brand', 'Northwind')
	await page.fill('#wdr-item-size_label', 'M')
	await page.click('text=Add a colour')
	await page.fill('#wdr-item-colour-0', 'Blue')
	await page.click('text=Add a material')
	await page.fill('#wdr-item-material-0', 'Cotton')
	await page.fill('#wdr-item-percentage-0', '100')
	await page.fill('#wdr-item-tags', 'summer, work')
	await page.fill('#wdr-item-bought', '2026-05-17')
	await page.fill('#wdr-item-price', '24.5')
	await page.fill('#wdr-item-currency', 'EUR')
	await page.fill('#wdr-item-notes', 'Shrinks a little.')
	await shot('item-form')
	await page.click('button[type="submit"]')
	await page.waitForSelector('dl.wdr-details')

	await page.setInputFiles('#wdr-photo-upload', { name: 'shirt.png', mimeType: 'image/png', buffer: picture(300, 400) })
	await loaded('.wdr-photos img')
	await page.fill('#wdr-condition-new-note', 'A button is loose.')
	await page.click('text=Add remark')
	await page.waitForSelector('form[aria-label="Remark 1"]')
	await shot('item')
	await shot('item-wide', 1920)

	await page.click('a:has-text("Items")')
	await loaded('.wdr-grid img')
	await shot('items-grid')
	await page.click('button[aria-controls="wdr-filters-more"]')
	await page.waitForSelector('#wdr-filter-state', { state: 'visible' })
	await shot('items-filters', 1920)
	await page.click('button[aria-controls="wdr-filters-more"]')
	await page.check('input[type="radio"][value="list"]')
	await page.waitForSelector('table.wdr-table')
	await shot('items-list')

	for (const path of ['categories', 'layers', 'storage-places', 'care-kinds']) {
		await page.goto(`${base}/index.php/apps/wardrobe/#/${path}`)
		await page.waitForSelector('h2')
		if (path === 'categories') {
			await page.click('button[aria-label="Clothing › Tops"]')
			await page.waitForSelector('#wdr-category-name')
			// Shoes go before the clothes, by hand, in a window that shows both.
			await page.setViewportSize({ width: 1280, height: 1400 })
			await page.locator('.wdr-tree__entry:has(button[aria-label="Shoes"])').dragTo(
				page.locator('.wdr-tree__entry:has(button[aria-label="Clothing"])'),
				{ targetPosition: { x: 60, y: 3 } },
			)
			await page.waitForSelector('.wdr-tree__entry:first-child button[aria-label="Shoes"]')
		} else {
			await page.waitForSelector('.wdr-page form')
		}
		await shot(path, path === 'categories' ? 1920 : 1280)
	}

	await browser.close()
	if (problems.length > 0) {
		process.stderr.write(`web-smoke: the page or the API reported errors:\n${problems.join('\n')}\n`)
		process.exit(1)
	}
	process.stdout.write(`web-smoke: walked through the views without an error; screenshots are in ${out}\n`)
}

main().catch((error) => {
	process.stderr.write(`web-smoke: ${error.message}\n`)
	process.exit(1)
})
