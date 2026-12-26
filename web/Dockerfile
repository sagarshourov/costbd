FROM node:24-bookworm-slim AS build
WORKDIR /app
COPY package*.json ./
RUN npm ci --no-audit --no-fund
COPY . .
RUN npm run build && npm test && npm prune --omit=dev --no-audit --no-fund
FROM node:24-bookworm-slim
WORKDIR /app
COPY --from=build /app/node_modules ./node_modules
COPY --from=build /app/dist ./dist
COPY --from=build /app/public ./public
COPY home-rails.mjs loading.html policy.mjs i18n.mjs server.mjs menu-cache.mjs seo.mjs product-link.mjs package.json ./
USER node
RUN node --input-type=module -e "await import('./seo.mjs')"
EXPOSE 8080
CMD ["node","server.mjs"]
