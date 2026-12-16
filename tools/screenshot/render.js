#!/usr/bin/env node
/**
 * Renderizza il template HTML dello screenshot del tema in PNG 1200x900.
 *
 * Uso: node render.js <template.html> <out.png> <version>
 *
 * Sostituisce il token __NXC_VERSION__ nel template e screenshotta la pagina
 * con Chromium (usato quello già in cache di Playwright, nessun download).
 */
'use strict';

const fs = require('fs');
const path = require('path');
const os = require('os');
const { chromium } = require('playwright-core');

/** Cerca un binario Chromium utilizzabile (cache Playwright o env NXC_CHROME). */
function findChromium() {
	if (process.env.NXC_CHROME) {
		if (!fs.existsSync(process.env.NXC_CHROME)) {
			throw new Error('NXC_CHROME puntato a un file inesistente: ' + process.env.NXC_CHROME);
		}
		return process.env.NXC_CHROME;
	}

	const bases = [
		path.join(os.homedir(), 'Library', 'Caches', 'ms-playwright'), // macOS
		path.join(os.homedir(), '.cache', 'ms-playwright'),            // Linux
	];

	for (const base of bases) {
		if (!fs.existsSync(base)) {
			continue;
		}
		for (const dir of fs.readdirSync(base).sort().reverse()) {
			const full = path.join(base, dir);
			const candidates = [
				path.join(full, 'chrome-mac-arm64', 'Google Chrome for Testing.app', 'Contents', 'MacOS', 'Google Chrome for Testing'),
				path.join(full, 'chrome-mac', 'Chromium.app', 'Contents', 'MacOS', 'Chromium'),
				path.join(full, 'chrome-headless-shell-mac-arm64', 'chrome-headless-shell'),
				path.join(full, 'chrome-linux', 'chrome'),
				path.join(full, 'chrome-linux', 'headless_shell'),
			];
			for (const bin of candidates) {
				if (fs.existsSync(bin)) {
					return bin;
				}
			}
		}
	}

	throw new Error(
		'Nessun Chromium trovato. Esegui "npx playwright install chromium" ' +
		'oppure esporta NXC_CHROME=/percorso/al/chromium.'
	);
}

(async () => {
	const [, , template, out, version] = process.argv;

	if (!template || !out || !version) {
		console.error('Uso: node render.js <template.html> <out.png> <version>');
		process.exit(1);
	}

	const html = fs.readFileSync(template, 'utf8').replaceAll('__NXC_VERSION__', version);

	const browser = await chromium.launch({
		executablePath: findChromium(),
		args: ['--no-sandbox', '--disable-dev-shm-usage'],
	});

	try {
		const page = await browser.newPage({
			viewport: { width: 1200, height: 900 },
			deviceScaleFactor: 1,
		});
		await page.setContent(html, { waitUntil: 'load' });
		await page.screenshot({ path: out, type: 'png' });
	} finally {
		await browser.close();
	}

	console.log('Screenshot generato:', out, '(v' + version + ')');
})().catch((err) => {
	console.error(err.message || err);
	process.exit(1);
});