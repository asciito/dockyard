FROM mcr.microsoft.com/playwright:v1.65.2-noble
WORKDIR /opt/snapshot
COPY --chmod=0644 snapshot/package.json snapshot/package-lock.json ./
RUN npm ci --ignore-scripts --no-audit --no-fund
COPY --chmod=0644 snapshot/snapshot.mjs ./
