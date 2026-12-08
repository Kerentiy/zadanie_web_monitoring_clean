# Build the Vite/React SPA as part of the local nginx image.
FROM node:22-alpine AS frontend-build
WORKDIR /workspace/frontend
COPY frontend/package.json frontend/package-lock.json ./
RUN npm ci --no-audit --no-fund
COPY frontend/ ./
RUN npm run build

FROM nginx:1.30-alpine

# curl is only used by the container healthcheck.
RUN apk add --no-cache curl

# Serve the compiled SPA independently of the PHP bind mount.
COPY --from=frontend-build /workspace/frontend/dist/ /usr/share/nginx/html/
