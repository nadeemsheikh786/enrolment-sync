# Builds the React UI inside the image, so the container never writes to the host folder.
FROM node:22-bookworm-slim
WORKDIR /app/web
COPY web/package.json web/package-lock.json ./
RUN npm ci --no-audit --no-fund
COPY web/ ./
ARG VITE_API_URL=http://localhost:8080
ENV VITE_API_URL=${VITE_API_URL}
RUN npm run build && chown -R node:node /app/web
USER node
EXPOSE 5173
# vite preview serves the built files with the security headers from vite.config.ts.
CMD ["npx", "vite", "preview"]
