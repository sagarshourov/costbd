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
COPY i18n.mjs server.mjs menu-cache.mjs seo.mjs package.json ./
USER node
EXPOSE 8080
CMD ["node","server.mjs"]
