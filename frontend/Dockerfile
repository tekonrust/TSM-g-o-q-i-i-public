# syntax=docker/dockerfile:1

# --- Stage 1: build the static React bundle ---------------------------------
FROM node:26-alpine AS build
WORKDIR /app
COPY package.json package-lock.json ./
# npm 10.9.x has a resolver bug with this dependency tree; 11.6.2 is known good.
RUN npm install -g npm@11.6.2 && npm ci --no-audit --no-fund
COPY . .
RUN npm run build

# --- Stage 2: serve it with nginx, proxying /api to the PHP backend -----------
FROM nginx:1.27-alpine
COPY nginx.conf /etc/nginx/conf.d/default.conf
COPY --from=build /app/dist /usr/share/nginx/html
EXPOSE 80
