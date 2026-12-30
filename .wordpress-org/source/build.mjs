// Draws the WordPress.org icon and banner. Usage: node .wordpress-org/source/build.mjs [path to Chrome]
import { execFileSync } from 'node:child_process';
import { mkdtempSync, rmSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { dirname, join, resolve } from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';

const chrome = process.argv[2] ?? 'C:/Program Files/Google/Chrome/Application/chrome.exe';
const out = resolve(dirname(fileURLToPath(import.meta.url)), '..');

const c = { lamp: '#FFC23D', night: '#12303F', street: '#0C2430', wall: '#FFF0D2', red: '#D63C2C', shut: '#1D4657', slat: '#173B4A' };

// Striped awning with a scalloped edge.
function awning(x1, x2, top, X1, X2, bottom, n, a, b) {
	let s = '';
	for (let i = 0; i < n; i++) {
		const t = (k) => x1 + ((x2 - x1) * k) / n;
		const u = (k) => X1 + ((X2 - X1) * k) / n;
		const r = (X2 - X1) / n / 2;
		s += `<path fill="${i % 2 ? b : a}" d="M${t(i)} ${top}H${t(i + 1)}L${u(i + 1)} ${bottom}A${r} ${r} 0 0 1 ${u(i)} ${bottom}Z"/>`;
	}
	return s;
}

// The shop that is the watchman, in a 256 x 256 box.
const guard = `
<rect x="54" y="118" width="148" height="116" fill="${c.wall}"/>
<g fill="${c.night}"><rect x="70" y="158" width="48" height="36" rx="5"/><rect x="138" y="158" width="48" height="36" rx="5"/></g>
<g fill="${c.lamp}"><circle cx="103" cy="176" r="10"/><circle cx="171" cy="176" r="10"/></g>
<path fill="${c.night}" d="M128 206C116 196 98 200 92 212C88 219 80 220 74 216C78 232 106 234 128 219C150 234 178 232 182 216C176 220 168 219 164 212C158 200 140 196 128 206Z"/>
<path fill="${c.night}" d="M68 104L42 62C40 58 42 54 46 52C98 18 158 18 210 52C214 54 216 58 214 62L188 104Z"/>
<rect x="66" y="88" width="124" height="16" fill="${c.red}"/>
<circle cx="128" cy="62" r="19" fill="${c.lamp}"/>
<path fill="${c.night}" d="M128 50a7.5 7.5 0 0 1 4 13.800l3 10.200h-14l3-10.200a7.500 7.500 0 0 1 4-13.800Z"/>
${awning(66, 190, 104, 38, 218, 134, 7, c.red, '#FFFFFF')}`;

const icon = `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 256 256"><rect width="256" height="256" fill="${c.lamp}"/>${guard}</svg>\n`;

// A neighbour that has closed for the night.
function closed(x, w, h) {
	const y = 430 - h;
	let s = `<rect x="${x}" y="${y}" width="${w}" height="${h}" fill="${c.shut}"/>`;
	for (let k = y + 74; k < 426; k += 14) s += `<rect x="${x + 18}" y="${k}" width="${w - 36}" height="9" fill="${c.slat}"/>`;
	return s + awning(x + 8, x + w - 8, y + 26, x - 6, x + w + 6, y + 50, 7, '#2A5A6D', '#234F61');
}

const banner = `<!doctype html><meta charset="utf-8">
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Dela+Gothic+One&family=Figtree:wght@500&display=block&text=${encodeURIComponent('Kepenkale Mağaza Bekçisi Siz uyurken mağazanız nöbette.')}">
<style>body{margin:0}svg{display:block;width:100vw;height:auto}</style>
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1544 500">
<rect width="1544" height="500" fill="${c.night}"/>
<circle cx="1199" cy="196" r="226" fill="${c.lamp}"/>
${closed(826, 180, 210)}${closed(1364, 200, 236)}
<rect y="430" width="1544" height="70" fill="${c.street}"/>
<g transform="translate(1440 -10) scale(-1.88 1.88)">${guard}</g>
<text x="88" y="212" font-family="Dela Gothic One" font-size="92" fill="${c.lamp}">Kepenkale</text>
<text x="90" y="292" font-family="Dela Gothic One" font-size="50" fill="${c.wall}">Mağaza Bekçisi</text>
<text x="92" y="366" font-family="Figtree" font-weight="500" font-size="34" fill="${c.wall}">Siz uyurken mağazanız nöbette.</text>
</svg>`;

const tmp = mkdtempSync(join(tmpdir(), 'kepenkale-'));
function shoot(html, name, w, h, scale) {
	const page = join(tmp, `${name}.html`);
	writeFileSync(page, html);
	execFileSync(chrome, ['--headless=new', `--user-data-dir=${join(tmp, 'profile')}`, '--hide-scrollbars', '--disable-lcd-text', `--force-device-scale-factor=${scale}`, `--window-size=${w},${h}`, '--virtual-time-budget=8000', `--screenshot=${join(out, name)}`, pathToFileURL(page).href], { stdio: 'ignore' });
}
const iconPage = `<!doctype html><style>body{margin:0}svg{display:block;width:100vw}</style>${icon}`;
writeFileSync(join(out, 'icon.svg'), icon);
// Chrome windows have a minimum width, so small images use a wider page and a smaller scale.
shoot(iconPage, 'icon-256x256.png', 1024, 1024, 0.25);
shoot(iconPage, 'icon-128x128.png', 1024, 1024, 0.125);
shoot(banner, 'banner-1544x500.png', 1544, 500, 1);
shoot(banner, 'banner-772x250.png', 1544, 500, 0.5);
rmSync(tmp, { recursive: true, force: true, maxRetries: 5, retryDelay: 300 });
