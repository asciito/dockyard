FROM node:24.23.0-slim
ENV PLAYWRIGHT_BROWSERS_PATH=/ms-playwright
WORKDIR /opt/snapshot
COPY --chmod=0644 snapshot/package.json snapshot/package-lock.json ./
RUN npm ci --ignore-scripts --no-audit --no-fund --cache /tmp/npm && rm -rf /tmp/npm
# Playwright knows the browser and the libraries and fonts its version needs.
# Of those, Xvfb is only for browsers with a window: it takes 280 MB with Mesa.
RUN node node_modules/playwright-core/cli.js install --with-deps --only-shell --no-progress chromium \
    && apt-get purge -y --auto-remove xvfb \
    && rm -rf /var/lib/apt/lists/* \
    && useradd --create-home pwuser
COPY --chmod=0644 snapshot/snapshot.mjs ./
