# Built from the repository root (see docker-compose.yml) so the shared scene engine can be bundled.

# 1. Bundle the shared scene engine used for turntables and video frames
FROM node:22-slim AS scene-engine
WORKDIR /build
COPY package.json package-lock.json ./
COPY packages ./packages
COPY apps/student/package.json ./apps/student/package.json
RUN npm ci --no-audit --no-fund --workspace packages/scene-engine --include-workspace-root=false \
    && npm --workspace packages/scene-engine run build:browser

# 2. AI and media service
FROM python:3.13-slim
WORKDIR /srv
# poppler-utils: pdftotext for PDFs; ffmpeg: lesson videos; glTF-Transform (Node): model optimisation
RUN apt-get update && apt-get install -y --no-install-recommends poppler-utils ffmpeg nodejs npm \
    && npm install -g @gltf-transform/cli@4 && npm cache clean --force && rm -rf /var/lib/apt/lists/*
COPY services/ai-media/pyproject.toml ./
COPY services/ai-media/app ./app
RUN pip install --no-cache-dir . && python -m playwright install --with-deps chromium
COPY --from=scene-engine /build/packages/scene-engine/dist/scene-engine.js /srv/scene-engine/scene-engine.js
ENV SCENE_ENGINE_JS=/srv/scene-engine/scene-engine.js \
    MEDIA_ROOT=/srv/media
EXPOSE 8001
CMD ["uvicorn", "app.main:app", "--host", "0.0.0.0", "--port", "8001"]
