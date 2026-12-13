# ADR 0009 — Lesson video pipeline

Date: 13 Dec 2026 · Status: accepted

## Decision
Lesson videos are assembled by the AI media service from parts:
title cards and presenter clips, and 3D scenes rendered frame by frame in headless Chromium with the shared scene engine (ADR 0008).
Narration is voiced sentence by sentence, so captions match the audio exactly.
Parts are encoded once (H.264 + AAC, 1280×720, 30 fps), joined, loudness-normalised and packaged as HLS (240p–720p plus audio-only) with WebVTT captions.
Each part has a hash of its scene, narration and voice; a rebuild reuses unchanged parts.
Builds run on a separate `media` queue and worker with a one-hour timeout.

## Why
- One engine means the video shows exactly what the expert approved in the builder.
- Sentence-level audio gives exact captions without speech recognition.
- Rebuilding only changed parts keeps voice and presenter costs low when an expert asks for a small change.
- Low HLS rungs and audio-only keep lessons usable on 2G/3G in villages.

## Consequences
- Rendering is CPU-only for now (about real time); GPU rendering can be added later if build time matters.
- Final hosting (Bunny Stream or VdoCipher) is decided in Sprint 2D; the HLS output works with both.
