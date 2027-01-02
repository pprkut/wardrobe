// SPDX-FileCopyrightText: Copyright 2026  Heinz Wiesinger, Amsterdam, The Netherlands
// SPDX-License-Identifier: AGPL-3.0-or-later

// Walks through the web UI in a headless browser (scripts/web-smoke.sh
// starts the server and makes the user). What the unit tests can't show:
// that the built app runs in Nextcloud's page, against the real API,
// without an error. Everything it enters is invented.

const { execFileSync } = require('node:child_process')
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
 * Garments as outlines, in parts of their picture: enough to see where
 * the arrangement puts what. Each becomes a photo on a plain background
 * and the mask that cuts it out.
 */
const GARMENTS = {
	tshirt: { name: 'White T-shirt', category: 'T-shirts', size: [600, 600], colour: '#f4f4ee', shape: [[0.3, 0.05], [0.42, 0.1], [0.58, 0.1], [0.7, 0.05], [0.98, 0.25], [0.85, 0.42], [0.74, 0.34], [0.74, 0.95], [0.26, 0.95], [0.26, 0.34], [0.15, 0.42], [0.02, 0.25]] },
	jeans: { name: 'Blue jeans', category: 'Trousers', size: [400, 800], colour: '#3b5b8c', shape: [[0.12, 0.02], [0.88, 0.02], [0.95, 0.98], [0.6, 0.98], [0.5, 0.3], [0.4, 0.98], [0.05, 0.98]] },
	jacket: { name: 'Rain jacket', category: 'Jackets', size: [640, 680], colour: '#c9a227', shape: [[0.32, 0.04], [0.5, 0.1], [0.68, 0.04], [0.9, 0.16], [0.98, 0.8], [0.84, 0.82], [0.78, 0.4], [0.78, 0.96], [0.22, 0.96], [0.22, 0.4], [0.16, 0.82], [0.02, 0.8], [0.1, 0.16]] },
	sneakers: { name: 'Sneakers', category: 'Shoes', size: [600, 300], colour: '#b5482f', shape: [[0.05, 0.35], [0.3, 0.3], [0.5, 0.55], [0.9, 0.65], [0.97, 0.85], [0.95, 0.95], [0.05, 0.95]] },
	cap: { name: 'Cap', category: 'Caps', size: [400, 260], colour: '#2f6f4f', shape: [[0.1, 0.75], [0.12, 0.4], [0.3, 0.15], [0.55, 0.1], [0.75, 0.25], [0.8, 0.6], [0.98, 0.72], [0.97, 0.85], [0.6, 0.8], [0.1, 0.85]] },
	bag: { name: 'Tote bag', category: 'Bags', size: [400, 500], colour: '#7a5c3e', shape: [[0.1, 0.4], [0.3, 0.4], [0.35, 0.1], [0.65, 0.1], [0.7, 0.4], [0.9, 0.4], [0.95, 0.97], [0.05, 0.97]] },
	scarf: { name: 'Scarf', category: 'Scarves', size: [300, 600], colour: '#8a3f6b', shape: [[0.3, 0.02], [0.7, 0.02], [0.72, 0.6], [0.9, 0.98], [0.55, 0.98], [0.5, 0.7], [0.45, 0.98], [0.1, 0.98], [0.28, 0.6]] },
	dress: { name: 'Summer dress', category: 'Dresses', size: [500, 900], colour: '#d46a8c', shape: [[0.35, 0.03], [0.45, 0.1], [0.55, 0.1], [0.65, 0.03], [0.72, 0.3], [0.62, 0.4], [0.9, 0.97], [0.1, 0.97], [0.38, 0.4], [0.28, 0.3]] },
}

/**
 * Outfits: made through the views, arranged, switched and worn.
 *
 * @param {import('playwright').Page} page the page, logged in
 * @param {(name: string) => Promise<unknown>} shot takes a screenshot of the page
 * @param {(selector: string) => Promise<unknown>} loaded waits for an image
 */
async function outfits(page, shot, loaded) {
	const expect = (condition, what) => {
		if (!condition) {
			throw new Error(what)
		}
	}
	// The garments are made over the API, as another client would: an
	// item, a photo, its file and its mask.
	const made = await page.evaluate(async (garments) => {
		const base = `${window.OC.generateUrl('/apps/wardrobe/api/v1')}`
		const call = async (method, path, body) => {
			const file = body instanceof Blob
			const response = await fetch(base + path, {
				method,
				headers: { requesttoken: window.OC.requestToken, ...(file ? { 'Content-Type': body.type } : body === undefined ? {} : { 'Content-Type': 'application/json' }) },
				body: file ? body : body === undefined ? undefined : JSON.stringify(body),
			})
			if (!response.ok) {
				throw new Error(`${method} ${path}: ${response.status} ${await response.text()}`)
			}
			return response.json()
		}
		const draw = (garment, background, colour) => {
			const canvas = document.createElement('canvas')
			const [width, height] = garment.size
			canvas.width = width
			canvas.height = height
			const surface = canvas.getContext('2d')
			surface.fillStyle = background
			surface.fillRect(0, 0, width, height)
			surface.beginPath()
			garment.shape.forEach(([x, y], index) => surface[index === 0 ? 'moveTo' : 'lineTo'](x * width, y * height))
			surface.closePath()
			surface.fillStyle = colour
			surface.fill()
			if (colour !== '#fff') {
				surface.lineWidth = 3
				surface.strokeStyle = 'rgba(0, 0, 0, 0.35)'
				surface.stroke()
			}
			return new Promise((resolve) => canvas.toBlob(resolve, 'image/png'))
		}
		const categories = (await call('GET', '/categories?limit=200')).items
		const ids = {}
		for (const [key, garment] of Object.entries(garments)) {
			const category = categories.find((candidate) => candidate.name === garment.category)
			const item = crypto.randomUUID()
			const photo = crypto.randomUUID()
			await call('PUT', `/items/${item}`, { category: category.id, name: garment.name })
			await call('PUT', `/photos/${photo}`, { item })
			await call('PUT', `/photos/${photo}/original`, await draw(garment, '#d9d6cf', garment.colour))
			const masked = await call('PUT', `/photos/${photo}/mask`, await draw(garment, '#000', '#fff'))
			if (masked.displayed !== 'cutout') {
				throw new Error(`The photo of ${key} is displayed as ${masked.displayed}.`)
			}
			ids[key] = item
		}
		const wardrobe = categories[0].wardrobe
		// A building block, and outfits that the views don't have to make.
		const basics = crypto.randomUUID()
		await call('PUT', `/combos/${basics}`, { name: 'Basics', listed: false, members: [{ type: 'item', item: ids.tshirt }, { type: 'item', item: ids.jeans }] })
		const weekend = crypto.randomUUID()
		await call('PUT', `/combos/${weekend}`, {
			name: 'Weekend',
			listed: true,
			members: [
				{ type: 'combo', combo: basics },
				...['jacket', 'sneakers', 'cap', 'bag', 'scarf'].map((key) => ({ type: 'item', item: ids[key] })),
			],
		})
		await call('PUT', `/combos/${crypto.randomUUID()}`, { name: 'Summer', listed: true, members: ['dress', 'sneakers', 'cap', 'bag'].map((key) => ({ type: 'item', item: ids[key] })) })
		return { ids, wardrobe, weekend }
	}, GARMENTS)
	const until = async (check, what) => {
		for (let tries = 0; tries < 100; tries++) {
			if (await check()) {
				return
			}
			await page.waitForTimeout(100)
		}
		throw new Error(what)
	}
	const pictures = () => page.waitForFunction(() => {
		const images = [...document.querySelectorAll('.wdr-outfit img')]
		return images.length > 0 && images.every((image) => image.complete && image.naturalWidth > 0)
	})
	const part = (name) => page.locator('.wdr-outfit').first().screenshot({ path: `${out}/${name}.png` })
	const combo = (wanted = page.url().split('/').pop()) => page.evaluate(async (id) => {
		const response = await fetch(`${window.OC.generateUrl('/apps/wardrobe/api/v1')}/combos/${id}`, { headers: { requesttoken: window.OC.requestToken } })
		return response.json()
	}, wanted)

	// The mask editor, on the photo of the first item: paint, undo, save.
	await page.goto(`${base}/index.php/apps/wardrobe/#/items`)
	await page.click('a:has-text("Striped shirt")')
	await page.click('a[aria-label="Cut out or correct photo 1"]')
	await page.waitForFunction(() => document.querySelector('canvas.wdr-mask')?.width === 300)
	const canvas = await page.locator('canvas.wdr-mask').boundingBox()
	const stroke = async (from, to) => {
		await page.mouse.move(canvas.x + canvas.width * from[0], canvas.y + canvas.height * from[1])
		await page.mouse.down()
		await page.mouse.move(canvas.x + canvas.width * to[0], canvas.y + canvas.height * to[1], { steps: 8 })
		await page.mouse.up()
	}
	await page.fill('#wdr-mask-size', '30')
	// The background around the block that stands for the garment.
	await stroke([0.1, 0.05], [0.1, 0.95])
	await stroke([0.9, 0.05], [0.9, 0.95])
	await stroke([0.1, 0.03], [0.9, 0.03])
	await stroke([0.1, 0.97], [0.9, 0.97])
	await stroke([0.5, 0.2], [0.5, 0.8])
	await page.click('button:has-text("Undo")')
	// With the keyboard too: a dab in a corner.
	await page.focus('canvas.wdr-mask')
	for (let step = 0; step < 4; step++) {
		await page.keyboard.press('Shift+ArrowLeft')
		await page.keyboard.press('Shift+ArrowUp')
	}
	await page.keyboard.press('Space')
	await shot('mask-editor')
	await page.click('button:has-text("Save")')
	await page.waitForSelector('dl.wdr-details')
	await loaded('.wdr-photos img')
	const cut = await page.$eval('.wdr-photos img', (image) => [image.naturalWidth, image.naturalHeight])
	// The cut-out is trimmed to what is kept: the block, not the photo.
	expect(cut[0] < 300 * 0.9 && cut[1] < 400 * 0.9 && cut[0] > 100, `The cut-out is ${cut.join('x')}.`)
	await shot('item-cut-out')
	// Now with one click: the plain background goes by its colour. And the
	// colours are corrected with a place that is taken for white paper.
	await page.click('a[aria-label="Cut out or correct photo 1"]')
	await page.waitForFunction(() => document.querySelector('canvas.wdr-mask')?.width === 300)
	await page.click('button:has-text("Show everything")')
	await page.click('button:has-text("Hide the background")')
	await page.waitForSelector('[role="status"]:has-text("The background is hidden.")')
	await shot('mask-background')
	await page.click('label:has-text("Says what is white")')
	await page.locator('canvas.wdr-mask').click({ position: { x: 20, y: canvas.height / 2 } })
	await page.waitForSelector('text=The colours are corrected.')
	await shot('mask-white')
	await page.click('button:has-text("Save")')
	await page.waitForSelector('dl.wdr-details')
	await loaded('.wdr-photos .wdr-on-white img')
	const clicked = await page.$eval('.wdr-photos img', (image) => [image.naturalWidth, image.naturalHeight])
	expect(clicked[0] < 300 * 0.9 && clicked[1] < 400 * 0.9 && clicked[0] > 100, `With one click the cut-out is ${clicked.join('x')}.`)
	await shot('item-background-hidden')

	// An outfit made in the editor from nothing, by pictures only: items,
	// the cap by keyboard, and a place for shoes.
	await page.click('a:has-text("Outfits")')
	await pictures()
	await shot('outfits')
	await page.click('a:has-text("New outfit")')
	await loaded('.wdr-pick img')
	await shot('outfit-editor-empty')
	for (const key of ['tshirt', 'jeans', 'jacket']) {
		await page.click(`button.wdr-pick[title="${GARMENTS[key].name}"]`)
	}
	await page.selectOption('#wdr-picker-category', { label: 'Clothing › Headwear › Caps' })
	expect(await page.locator('.wdr-pick').count() === 1, 'The category of caps shows more than the cap.')
	await page.focus('button.wdr-pick[title="Cap"]')
	await page.keyboard.press('Enter')
	await page.selectOption('#wdr-picker-category', '')
	await page.check('label:has-text("Any of a category") input')
	await page.fill('#wdr-picker-q', 'shoes')
	await page.click('button[aria-label="Add a place for: Shoes"]')
	await page.fill('#wdr-picker-q', '')
	await page.check('label:text-is("Items") input')
	await pictures()
	const piece = (name) => page.locator(`button.wdr-outfit__member[aria-label^="${name}"]`)
	const order = () => page.$$eval('.wdr-outfit__member', (pieces) => pieces.map((one) => one.dataset.path))
	const where = () => page.$$eval('.wdr-outfit__member', (pieces) => pieces.map((one) => [one.dataset.path, one.getAttribute('style')]))
	expect((await order()).length === 5, 'The picture in the editor has not five pieces.')
	await shot('outfit-editor')
	await shot('outfit-editor-wide', 1920)
	await shot('outfit-editor-narrow', 400)
	// On a phone a finger on a piece drags it, and scrolls the page beside
	// the pieces.
	await page.setViewportSize({ width: 400, height: 800 })
	await page.locator('.wdr-editor__picture .wdr-outfit').scrollIntoViewIfNeeded()
	await page.waitForTimeout(500)
	const touch = await page.context().newCDPSession(page)
	await touch.send('Emulation.setTouchEmulationEnabled', { enabled: true })
	const swipe = async (wanted) => {
		const at = await page.evaluate((selector) => {
			const box = document.querySelector('.wdr-editor__picture .wdr-outfit').getBoundingClientRect()
			for (let y = Math.max(box.top, 200) + 10; y < Math.min(box.bottom, window.innerHeight) - 10; y += 10) {
				for (let x = box.left + 10; x < box.right - 10; x += 10) {
					if (document.elementFromPoint(x, y)?.matches(selector)) {
						return { x, y, top: box.top }
					}
				}
			}
			return null
		}, wanted)
		expect(at !== null, `There is no ${wanted} to swipe on.`)
		await touch.send('Input.dispatchTouchEvent', { type: 'touchStart', touchPoints: [{ x: at.x, y: at.y }] })
		for (let step = 1; step <= 8; step++) {
			await touch.send('Input.dispatchTouchEvent', { type: 'touchMove', touchPoints: [{ x: at.x, y: at.y + step * 15 }] })
			await page.waitForTimeout(20)
		}
		// Taken back, so that nothing is moved.
		await touch.send('Input.dispatchTouchEvent', { type: 'touchCancel', touchPoints: [] })
		await page.waitForTimeout(300)
		return (await page.locator('.wdr-editor__picture .wdr-outfit').boundingBox()).y - at.top
	}
	const beside = await swipe('.wdr-outfit__pieces')
	expect(beside > 50, `A swipe beside the pieces scrolled the page by ${beside} pixels.`)
	const on = await swipe('.wdr-outfit__member, .wdr-outfit__member *')
	expect(on === 0, `A swipe on a piece scrolled the page by ${on} pixels.`)
	await touch.send('Emulation.setTouchEmulationEnabled', { enabled: false })
	await touch.detach()
	await page.setViewportSize({ width: 1280, height: 900 })
	await page.evaluate(() => document.querySelector('.app-content').scrollTo(0, 0))

	// The jacket is dragged aside, made smaller by its corner and turned;
	// the jeans are moved by keyboard. Nothing of it is stored.
	// Nextcloud's navigation slides back after the narrow window.
	let frame = null
	await until(async () => {
		const last = JSON.stringify(frame)
		frame = await page.locator('.wdr-editor__picture .wdr-outfit').boundingBox()
		return JSON.stringify(frame) === last
	}, 'The picture in the editor does not come to rest.')
	const pull = async (from, dx, dy) => {
		const box = await from.boundingBox()
		await page.mouse.move(box.x + box.width / 2, box.y + box.height / 2)
		await page.mouse.down()
		await page.mouse.move(box.x + box.width / 2 + frame.width * dx, box.y + box.height / 2 + frame.height * dy, { steps: 6 })
		await page.mouse.up()
	}
	const first = await order()
	await pull(piece('Rain jacket'), 0.2, 0.1)
	const large = (await piece('Rain jacket').boundingBox()).width
	await pull(page.locator('.wdr-outfit__grip--scale'), -0.06, -0.05)
	expect((await piece('Rain jacket').boundingBox()).width < large * 0.95, 'Pulling the corner in made nothing smaller.')
	await pull(page.locator('.wdr-outfit__grip--turn'), 0.08, 0.02)
	expect(!(await piece('Rain jacket').getAttribute('style')).includes('rotate(0deg)'), 'Pulling the dot turned nothing.')
	await piece('Blue jeans').focus()
	await page.keyboard.press('ArrowRight')
	expect(JSON.stringify(await order()) === JSON.stringify(first), 'Moving pieces changed what is in front.')
	await shot('outfit-editor-arranged')
	// Enter on a checkbox or a choice doesn't save the outfit.
	for (const input of ['.wdr-levels label:has-text("Layer 2") input', 'label:text-is("Items") input']) {
		await page.focus(input)
		await page.keyboard.press('Enter')
		await page.waitForTimeout(300)
		expect(page.url().endsWith('/outfits/new'), 'Enter on a checkbox or a choice saved the outfit.')
	}
	// Without the jacket's layer, what is under it.
	await page.uncheck('.wdr-levels label:has-text("Layer 2") input')
	expect(await page.locator('.wdr-outfit__member').count() === 4, 'Hiding a layer in the editor hid nothing.')
	await page.check('.wdr-levels label:has-text("Layer 2") input')

	// What the editor shows is what the outfit's page shows.
	await page.fill('#wdr-outfit-name', 'Rainy day')
	await page.fill('#wdr-outfit-tags', 'autumn')
	const shown = await where()
	await page.click('button[type="submit"]')
	await page.waitForSelector('.wdr-outfit-page')
	await pictures()
	const same = async () => JSON.stringify(await where()) === JSON.stringify(shown)
	await until(same, 'The page of the outfit shows something else than the editor.').catch(async (error) => {
		throw new Error(`${error.message}\nThe editor: ${JSON.stringify(shown)}\nThe page: ${JSON.stringify(await where())}`)
	})
	let stored = await combo()
	expect(stored.members.filter((member) => member.placement !== null).length === 2, 'Not the two pieces that were moved have a placement.')
	await part('outfit-rainy-day-arranged')

	// Given back to the arrangement.
	await page.click('a[href$="/edit"]')
	await pictures()
	await page.click('button:has-text("Arrange everything automatically")')
	await page.click('button[type="submit"]')
	await page.waitForSelector('.wdr-outfit-page')
	await pictures()
	stored = await combo()
	expect(stored.members.every((member) => member.placement === null), 'Not everything was given back to the arrangement.')
	await part('outfit-rainy-day')
	await shot('outfit')
	// Without the outer layer, what is under the jacket.
	await page.uncheck('label:has-text("Layer 2") input')
	expect(await page.locator('.wdr-outfit__member').count() === 4, 'Switching a layer off hid nothing.')
	await part('outfit-rainy-day-without-outerwear')
	await page.check('label:has-text("Layer 2") input')

	// Wearing it: the slot is filled, the cap left out.
	await page.click('a:has-text("Wear this")')
	await page.waitForSelector('#wdr-wear-date')
	const selects = page.locator('fieldset select')
	await selects.nth(3).selectOption('')
	await selects.nth(4).selectOption({ label: 'Sneakers' })
	await page.fill('#wdr-wear-occasion', 'A walk')
	await shot('wear-this')
	await page.click('button[type="submit"]')
	await page.waitForSelector('.wdr-outfit')
	const worn = await page.evaluate(async () => {
		const response = await fetch(`${window.OC.generateUrl('/apps/wardrobe/api/v1')}/wear-events`, { headers: { requesttoken: window.OC.requestToken } })
		return (await response.json()).items
	})
	expect(worn.length === 1 && worn[0].items.length === 4 && worn[0].outfit === stored.id, `The wear event is ${JSON.stringify(worn)}.`)

	// What was put on today is out of the closet, and goes back by hand.
	await page.goto(`${base}/index.php/apps/wardrobe/#/items`)
	await loaded('.wdr-grid img')
	expect(await page.locator('.wdr-badge:text-is("Wearing")').count() === 4, 'Not every item that was put on is marked as worn.')
	await shot('items-wearing')
	await page.click('a:has-text("Blue jeans")')
	await page.click('button:has-text("Put back in the closet")')
	await page.waitForSelector('dd:has-text("In my closet")')
	await page.goto(`${base}/index.php/apps/wardrobe/#/items/${made.wardrobe}/${made.ids.tshirt}`)
	await page.click('button:has-text("Log care")')
	await shot('item-log-care')
	await page.click('form[aria-label="Log care"] button[type="submit"]')
	await page.waitForSelector('dd:has-text("In my closet")')
	await page.waitForSelector('section[aria-label="History"] li:has-text("Washed")')

	// A nested combo moves as a block.
	await page.goto(`${base}/index.php/apps/wardrobe/#/outfits/${made.wardrobe}/${made.weekend}`)
	await page.waitForSelector('.wdr-outfit')
	await pictures()
	await part('outfit-weekend')
	await page.click('a[href$="/edit"]')
	await page.waitForSelector('.wdr-levels')
	await pictures()
	const block = `button.wdr-outfit__member[data-path^="${(await combo(made.weekend)).members[0].id}/"]`
	const places = () => page.$$eval(block, (pieces) => pieces.map((one) => one.getBoundingClientRect().x))
	const before = await places()
	expect(before.length === 2, `The block has ${before.length} pieces.`)
	await page.locator(block).first().focus()
	await page.keyboard.press('Shift+ArrowLeft')
	await page.waitForFunction(([css, x]) => document.querySelector(css).getBoundingClientRect().x < x - 5, [block, before[0]])
	const after = await places()
	expect(Math.abs((before[0] - after[0]) - (before[1] - after[1])) < 1, `The pieces of the block moved by ${before[0] - after[0]} and ${before[1] - after[1]}.`)
	await pictures()
	await part('outfit-weekend-block-moved')
	await page.click('button:has-text("Arrange everything automatically")')

	// The scarf is dropped between the jacket and the cap, which makes a
	// layer, and the picture follows.
	await page.setViewportSize({ width: 1280, height: 1000 })
	await page.locator('button[aria-label="Move Scarf"]').scrollIntoViewIfNeeded()
	const grip = await page.locator('button[aria-label="Move Scarf"]').boundingBox()
	const between = await page.locator('[data-piece="new:2"]').boundingBox()
	await page.mouse.move(grip.x + 5, grip.y + 5)
	await page.mouse.down()
	await page.mouse.move(between.x + 60, between.y + between.height / 2, { steps: 8 })
	await page.screenshot({ path: `${out}/outfit-layers-dragging.png` })
	await page.mouse.up()
	const levels = await page.$$eval('.wdr-levels > section', (sections) => sections.map((section) => `${section.getAttribute('aria-label')}: ${[...section.querySelectorAll('button.wdr-tree__handle')].map((handle) => handle.getAttribute('aria-label').replace('Move ', '')).join(', ')}`))
	expect(levels.includes('Layer 3: Scarf') && levels.includes('Layer 4: Tote bag, Cap'), `The layers are ${JSON.stringify(levels)}.`)
	await shot('outfit-layers')
	await page.click('button[type="submit"]')
	await page.waitForSelector('.wdr-outfit-page')
	const layered = await page.$$eval('.wdr-level', (all) => all.map((level) => `${level.querySelector('strong').textContent}: ${[...level.querySelectorAll('li')].map((one) => one.textContent.trim()).join(', ')}`))
	expect(layered.includes('Layer 3: Scarf'), `The stored layers are ${JSON.stringify(layered)}.`)
	await shot('outfit-layered')

	await page.goto(`${base}/index.php/apps/wardrobe/#/outfits`)
	await page.waitForFunction(() => document.querySelectorAll('.wdr-card').length === 3)
	await pictures()
	await shot('outfits')
	await page.locator('.wdr-card', { hasText: 'Summer' }).locator('.wdr-outfit').screenshot({ path: `${out}/outfit-summer.png` })
}

/**
 * The prettifier, with the fake provider (scripts/web-smoke.sh switches
 * it on): an administrator sets it up, an attempt is asked for, made by
 * the background job, and accepted; another one fails.
 *
 * @param {import('playwright').Page} page the page
 * @param {(name: string) => Promise<unknown>} shot takes a screenshot
 * @param {(selector: string) => Promise<unknown>} loaded waits for an image
 */
async function prettifier(page, shot, loaded) {
	const occ = (...args) => execFileSync('php', [`${process.env.NEXTCLOUD_DIR}/occ`, '--no-interaction', '--no-ansi', ...args], { encoding: 'utf8' })
	const work = () => {
		const [job] = JSON.parse(occ('background-job:list', '--class', 'OCA\\Wardrobe\\BackgroundJob\\WorkPrettyAttempts', '--output=json'))
		occ('background-job:execute', String(job.id), '--force-execute')
	}

	await page.goto(`${base}/index.php/apps/wardrobe/#/items`)
	await page.click('a:has-text("Pretty images (administration)")')
	await page.waitForSelector('#wdr-prettifier-provider')
	const fake = await page.$eval('#wdr-prettifier-provider', (select) => [...select.options].find((option) => option.textContent.includes('Fake'))?.value)
	await page.selectOption('#wdr-prettifier-provider', fake)
	await page.fill('#wdr-prettifier-limit', '5')
	await page.click('button:has-text("Save")')
	await page.waitForSelector('text=Pretty images are switched on.')
	await shot('prettifier-settings')

	// A photo that was cut out, whichever.
	const photo = await page.evaluate(async () => {
		const response = await fetch(`${window.OC.generateUrl('/apps/wardrobe/api/v1')}/photos?limit=200`, { headers: { requesttoken: window.OC.requestToken } })
		return (await response.json()).items.find((candidate) => candidate.has_mask)
	})
	await page.goto(`${base}/index.php/apps/wardrobe/#/photos/${photo.wardrobe}/${photo.id}/pretty`)
	await page.waitForSelector('#wdr-pretty-hint')
	await loaded('.wdr-photos img')
	await page.waitForSelector('text=5 of 5 attempts left this month.')
	await page.fill('#wdr-pretty-hint', 'Keep the shape exactly.')
	await page.click('button:has-text("Ask for a pretty image")')
	await page.waitForSelector('ol.wdr-photos li:has-text("Being made")')
	await page.waitForSelector('text=4 of 5 attempts left this month.')
	await shot('pretty-pending')
	work()
	// The page asks again by itself.
	await loaded('ol.wdr-photos img')
	await shot('pretty-attempt')
	await page.click('button:has-text("Use this one")')
	await loaded('img[alt="The pretty image in use"]')
	await page.waitForSelector('ol.wdr-photos li:has-text("In use")')

	// One that the provider refuses: it says so, and costs nothing.
	await page.fill('#wdr-pretty-hint', 'fake:refused')
	await page.click('button:has-text("Ask for a pretty image")')
	await page.waitForSelector('ol.wdr-photos li:has-text("Being made")')
	work()
	await page.waitForSelector('ol.wdr-photos li:has-text("The service would not make an image of this.")')
	await page.waitForSelector('text=4 of 5 attempts left this month.')
	await shot('pretty-accepted')

	// The item is shown with the pretty image now.
	await page.click('a:has-text("Back to the item")')
	await page.waitForSelector('dl.wdr-details')
	await loaded('.wdr-photos img')
	const shown = await page.$eval('.wdr-photos img', (image) => image.src)
	if (!shown.includes('/displayed')) {
		throw new Error(`The item's photo is ${shown}.`)
	}
	await shot('item-pretty')
}

/**
 * The calendar, a packing list and the statistics: plans a day with an
 * outfit, says that it was worn, packs a list, and looks at the numbers.
 *
 * @param {import('playwright').Page} page the page, logged in, with items and outfits
 * @param {(name: string) => Promise<unknown>} shot takes a screenshot
 */
async function calendar(page, shot) {
	const first = (selector) => page.$eval(selector, (select) => [...select.options].find((option) => option.value !== '')?.value)
	const soon = new Date(Date.now() + 2 * 86_400_000).toISOString().slice(0, 10)

	await page.goto(`${base}/index.php/apps/wardrobe/#/calendar`)
	await page.waitForSelector('table.wdr-calendar')
	await page.click('a:has-text("Log or plan")')
	await page.waitForSelector('#wdr-wear-outfit')
	await page.fill('#wdr-wear-date', soon)
	await page.selectOption('#wdr-wear-status', 'planned')
	await page.selectOption('#wdr-wear-outfit', await first('#wdr-wear-outfit'))
	await page.click('button:has-text("Take its items")')
	await page.waitForSelector('.wdr-worn__name')
	await page.fill('#wdr-wear-occasion', 'Dinner')
	await shot('wear-form')
	await page.click('button[type="submit"]')
	await page.waitForSelector('table.wdr-calendar .wdr-badge:has-text("Planned")')
	await shot('calendar-month')
	const month = await page.textContent('table.wdr-calendar')
	if (month.includes(`by ${process.env.WARDROBE_SMOKE_USER}`)) {
		throw new Error('The calendar names the user on their own entries.')
	}

	await page.selectOption('#wdr-calendar-view', 'week')
	await page.waitForSelector('.wdr-week .wdr-badge:has-text("Planned")')
	await page.waitForSelector('[role="status"]:has-text("planned")')
	await shot('calendar-week')
	await page.click('.wdr-week button:has-text("Worn")')
	await page.waitForSelector('.wdr-week .wdr-badge', { state: 'detached' })
	// It can be opened and changed.
	await page.locator('.wdr-calendar__events a').last().click()
	await page.waitForSelector('#wdr-wear-status')
	const now = [await page.inputValue('#wdr-wear-status'), await page.inputValue('#wdr-wear-occasion')]
	if (now.join() !== 'worn,Dinner') {
		throw new Error(`The event that was marked as worn is not what was planned: ${now.join()}.`)
	}

	await page.goto(`${base}/index.php/apps/wardrobe/#/packing-lists`)
	await page.waitForSelector('#wdr-packing-name')
	await page.fill('#wdr-packing-name', 'Weekend in the hills')
	await page.fill('#wdr-packing-from', '2027-03-12')
	await page.fill('#wdr-packing-to', '2027-03-14')
	await page.click('button:has-text("Make the list")')
	await page.waitForSelector('#wdr-packing-item')
	await page.selectOption('#wdr-packing-item', await first('#wdr-packing-item'))
	await page.click('button:has-text("Add the item")')
	await page.waitForSelector('text=0 of 1 packed')
	await page.selectOption('#wdr-packing-combo', await first('#wdr-packing-combo'))
	await page.click('button:has-text("Add the outfit")')
	await page.waitForSelector('text=0 of 2 packed')
	await page.check('.wdr-list input[type="checkbox"]')
	await page.waitForSelector('text=1 of 2 packed')
	await shot('packing-list')
	await page.click('a:has-text("All lists")')
	await page.waitForSelector('.wdr-list a:has-text("Weekend in the hills")')
	await shot('packing-lists')

	await page.goto(`${base}/index.php/apps/wardrobe/#/statistics`)
	await page.waitForSelector('table[aria-labelledby="wdr-stats-most"]')
	await page.waitForSelector('table[aria-labelledby="wdr-stats-categories"]')
	await shot('statistics')
}

/**
 * Sharing, as two users: the first shares their wardrobe and exports it;
 * the second, whose language is German, sees it marked, leaves it out,
 * merges it, and reads the export into their own wardrobe.
 *
 * @param {import('playwright').Browser} browser the browser
 * @param {import('playwright').Page} page the first user's page, logged in, with items
 * @param {(name: string) => Promise<unknown>} shot takes a screenshot of the first user's page
 * @param {(page: import('playwright').Page) => void} watch collects the problems of a page
 */
async function sharing(browser, page, shot, watch) {
	const friend = process.env.WARDROBE_SMOKE_FRIEND
	await page.goto(`${base}/index.php/apps/wardrobe/#/sharing`)
	await page.waitForSelector('#wdr-share-id')
	// Nextcloud's own search finds the other user by a part of the name.
	await page.fill('#wdr-share-id', friend.slice(0, -2))
	await page.waitForSelector(`#wdr-share-found option[value="${friend}"]`, { state: 'attached' })
	await page.fill('#wdr-share-id', friend)
	await page.selectOption('#wdr-share-permission', 'view')
	await page.click('form button[type="submit"]')
	await page.waitForSelector(`select[aria-label="What ${friend} may do"]`)
	await shot('sharing')

	await page.goto(`${base}/index.php/apps/wardrobe/#/settings`)
	await page.waitForSelector('#wdr-settings-folder')
	const [download] = await Promise.all([
		page.waitForEvent('download'),
		page.click('text=Export my wardrobe'),
	])
	const archive = await download.path()
	await page.waitForFunction(() => document.querySelector('[role="status"]')?.textContent.includes('downloads'))
	await shot('settings')

	const context = await browser.newContext({ viewport: { width: 1280, height: 900 } })
	const other = await context.newPage()
	watch(other)
	const picture = (name) => other.screenshot({ path: `${out}/${name}.png`, fullPage: true })
	try {
		await other.goto(`${base}/index.php/login`)
		await other.fill('input[name="user"]', friend)
		await other.fill('input[name="password"]', process.env.WARDROBE_SMOKE_FRIEND_PASS)
		await other.click('button[type="submit"]')
		await other.waitForLoadState('networkidle')
		await other.goto(`${base}/index.php/apps/wardrobe/`)

		// In German, with the first user's things marked.
		await other.waitForSelector('.wdr-grid .wdr-shared')
		const heading = (await other.textContent('h2')).trim()
		const mark = (await other.textContent('.wdr-grid .wdr-shared')).trim()
		if (heading !== 'Teile' || !mark.startsWith('Geteilt von ')) {
			throw new Error(`The second user's page is not in German: "${heading}", "${mark}".`)
		}
		await picture('shared-items-de')
		for (const [path, selector] of [['outfits', '.wdr-grid'], ['packing-lists', '.wdr-packing'], ['statistics', 'table.wdr-totals']]) {
			await other.goto(`${base}/index.php/apps/wardrobe/#/${path}`)
			await other.waitForSelector(`${selector} .wdr-shared, ${selector} ~ * .wdr-shared`)
		}

		// Who may only look isn't told what the first user wore.
		await other.goto(`${base}/index.php/apps/wardrobe/#/calendar`)
		await other.waitForSelector('table.wdr-calendar')
		await other.waitForLoadState('networkidle')
		if (await other.$('.wdr-calendar__events li') !== null) {
			throw new Error('The calendar shows what someone else logged.')
		}

		// Left out of the lists.
		await other.goto(`${base}/index.php/apps/wardrobe/#/items`)
		await other.waitForSelector('.wdr-grid .wdr-shared')
		await other.selectOption('#wdr-scope', 'mine')
		await other.waitForSelector('.wdr-grid', { state: 'detached' })
		await other.selectOption('#wdr-scope', 'all')
		await other.waitForSelector('.wdr-grid .wdr-shared')

		// Merged: among their own, without a mark.
		await other.goto(`${base}/index.php/apps/wardrobe/#/sharing`)
		await other.waitForSelector('section:last-of-type input[type="checkbox"]')
		await picture('sharing-received-de')
		await other.check('section:last-of-type input[type="checkbox"]')
		await other.waitForSelector('#wdr-scope', { state: 'detached' })
		await other.goto(`${base}/index.php/apps/wardrobe/#/items`)
		await other.waitForSelector('.wdr-grid li')
		if (await other.$('.wdr-shared') !== null) {
			throw new Error('A merged wardrobe is still marked.')
		}
		await other.goto(`${base}/index.php/apps/wardrobe/#/sharing`)
		await other.waitForSelector('section:last-of-type input[type="checkbox"]')
		await other.uncheck('section:last-of-type input[type="checkbox"]')
		await other.waitForSelector('#wdr-scope')

		// The first user's export, read into the second user's empty wardrobe.
		await other.goto(`${base}/index.php/apps/wardrobe/#/settings`)
		await other.waitForSelector('#wdr-settings-file')
		await other.setInputFiles('#wdr-settings-file', { name: 'wardrobe.zip', mimeType: 'application/zip', buffer: require('node:fs').readFileSync(archive) })
		await other.click('form:last-of-type button[type="submit"]')
		await other.waitForSelector('table[aria-labelledby="wdr-settings-result"]', { timeout: 120_000 })
		await picture('settings-import-de')
		// Now there is each item twice: their own without a mark, and the shared one.
		await other.goto(`${base}/index.php/apps/wardrobe/#/items`)
		await other.waitForSelector('.wdr-grid .wdr-shared')
		const all = await other.$$eval('.wdr-grid li', (cards) => cards.length)
		const marked = await other.$$eval('.wdr-grid li .wdr-shared', (marks) => marks.length)
		if (all !== marked * 2 || marked === 0) {
			throw new Error(`After the import ${all} items are shown, ${marked} of them marked.`)
		}
		await other.selectOption('#wdr-scope', 'mine')
		await other.waitForFunction((count) => document.querySelectorAll('.wdr-grid li').length === count && document.querySelector('.wdr-shared') === null, marked)
	} catch (error) {
		await picture('failed-second-user')
		throw error
	} finally {
		await context.close()
	}
}

/**
 * Walks through the app in a browser and takes the screenshots.
 */
async function main() {
	const browser = await chromium.launch({ executablePath: process.env.WARDROBE_SMOKE_BROWSER || undefined })
	const page = await browser.newPage({ viewport: { width: 1280, height: 900 } })
	const problems = []
	const watch = (watched) => {
		watched.on('console', (message) => {
			// Nextcloud can't draw a favicon without PHP's imagick: not ours.
			if (message.type() === 'error' && !message.location().url.includes('/apps/theming/favicon')) {
				problems.push(`console: ${message.text()} ${message.location().url}`)
			}
		})
		watched.on('pageerror', (error) => problems.push(`page: ${error.message}`))
		watched.on('response', (response) => {
			if (response.status() >= 400 && response.url().includes('/apps/wardrobe')) {
				problems.push(`${response.status()} ${response.url()}`)
			}
		})
	}
	watch(page)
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

	// An item from its photo: the photo, a category and one click.
	await page.click('a:has-text("Add item")')
	await page.waitForSelector('#wdr-add-category')
	await shot('item-add-empty')
	if (await page.isVisible('button:has-text("Take a photo")')) {
		throw new Error('A camera is offered where there is a mouse.')
	}
	const shirts = await page.$eval('#wdr-add-category', (select) => [...select.options].find((option) => option.textContent.includes('T-shirts'))?.value)
	const choosing = page.waitForEvent('filechooser')
	await page.click('button:has-text("Choose a photo")')
	await (await choosing).setFiles({ name: 'shirt.png', mimeType: 'image/png', buffer: picture(300, 400) })
	// Shown at once, before anything is sent.
	await loaded('.wdr-add__photo img')
	await page.selectOption('#wdr-add-category', shirts)
	await shot('item-add')
	await shot('item-add-narrow', 400)
	await page.click('button[type="submit"]')
	await page.waitForSelector('dl.wdr-details')
	await loaded('.wdr-photos img')

	// The next one begins with the same category.
	await page.goto(`${base}/index.php/apps/wardrobe/#/items/new`)
	await page.waitForSelector('#wdr-add-category')
	await page.waitForFunction((last) => document.querySelector('#wdr-add-category').value === last, shirts)
	await page.goBack()
	await page.waitForSelector('dl.wdr-details')

	// The rest of it, with a value in every part of the form.
	await page.click('a[href$="/edit"]')
	await page.waitForSelector('#wdr-item-category')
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

	for (const path of ['categories', 'storage-places', 'care-kinds']) {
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

	try {
		await outfits(page, shot, loaded)
		await prettifier(page, shot, loaded)
		await calendar(page, shot)
		await sharing(browser, page, shot, watch)
	} catch (error) {
		// Where it stopped, to look at.
		await shot('failed')
		throw new Error(`${error.stack}\n${problems.join('\n')}`, { cause: error })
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
