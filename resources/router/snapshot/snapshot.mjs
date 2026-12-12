// Managed by Dockyard. Captures thumbnails of sites served by the router,
// several in one browser run.
//
// Usage: node snapshot.mjs '<job>', where the job is JSON:
//
//   {
//     "router": "dockyard-caddy",
//     "forwards": ["80:80", "443:443"],
//     "sites": [
//       { "name": "shop", "url": "https://shop.localhost", "forwards": ["5173:shop-vite:5173"] }
//     ]
//   }
//
// Each site prints one JSON line to stdout, {"name", "image"} with the JPEG in
// base64 or {"name", "error"}, and nothing else does: messages go to stderr.
// A site that fails does not stop the others. The container mounts nothing it
// can write to, so Dockyard itself saves the images.
//
// Chromium always resolves *.localhost to its own loopback, so before opening
// the pages this container forwards its loopback ports to the router (e.g.
// 80:80 and 443:443). Every request, assets on other subdomains included,
// then goes through Caddy exactly as it does in the user's browser. Ports
// that are not the router's, like a Vite dev server's (5173:shop-vite:5173),
// are forwarded to that container on the shared network, only while its own
// site is captured: two projects may use the same port.
import net from 'node:net';
import { chromium } from '/opt/snapshot/node_modules/playwright-core/index.mjs';

const job = JSON.parse(process.argv[2] ?? '{}');
const router = job.router ?? 'dockyard-caddy';

function parseForward(pair) {
    const parts = pair.split(':');

    return parts.length === 3
        ? { listen: Number(parts[0]), host: parts[1], target: Number(parts[2]) }
        : { listen: Number(parts[0]), host: router, target: Number(parts[1]) };
}

function openForward({ listen, host, target }) {
    return new Promise((resolve, reject) => {
        const server = net.createServer((client) => {
            const upstream = net.connect(target, host);
            client.pipe(upstream).pipe(client);
            upstream.on('error', () => client.destroy());
            client.on('error', () => upstream.destroy());
        });
        server.once('error', reject);
        server.listen(listen, '127.0.0.1', () => resolve(server));
    });
}

async function openForwards(pairs) {
    const servers = [];

    try {
        for (const pair of pairs) {
            servers.push(await openForward(parseForward(pair)));
        }
    } catch (error) {
        closeForwards(servers);
        throw error;
    }

    return servers;
}

function closeForwards(servers) {
    servers.forEach((server) => server.close());
}

function report(result) {
    process.stdout.write(JSON.stringify(result) + '\n');
}

async function capture(browser, site) {
    const forwards = await openForwards(site.forwards ?? []);
    const context = await browser.newContext({
        viewport: { width: 1280, height: 800 },
        deviceScaleFactor: 1,
        ignoreHTTPSErrors: true,
        colorScheme: 'light',
    });

    try {
        const page = await context.newPage();
        const response = await page.goto(site.url, { waitUntil: 'load', timeout: 20000 });
        await page.waitForLoadState('networkidle', { timeout: 5000 }).catch(() => {});

        const image = await page.screenshot({ type: 'jpeg', quality: 80 });
        console.error(`Captured ${site.url} (HTTP ${response?.status() ?? '?'})`);

        return image.toString('base64');
    } finally {
        await context.close();
        closeForwards(forwards);
    }
}

const routerForwards = await openForwards(job.forwards ?? ['80:80', '443:443']);
const browser = await chromium.launch();

try {
    for (const site of job.sites ?? []) {
        try {
            report({ name: site.name, image: await capture(browser, site) });
        } catch (error) {
            console.error(`Could not capture ${site.url}: ${error.message}`);
            report({ name: site.name, error: error.message.split('\n')[0] });
        }
    }
} finally {
    await browser.close();
    closeForwards(routerForwards);
}
