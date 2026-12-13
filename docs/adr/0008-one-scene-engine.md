# ADR 0008 — One scene engine for builder, video and app

**Status:** Accepted (Sprint 2B)

**Decision:** Lesson scenes use one JSON format and one three.js engine in `packages/scene-engine`:
- the HQ scene builder imports it directly (Vite alias `@mva/scene-engine`);
- the AI & media service runs a browser bundle of it (`dist/scene-engine.js`) in headless Chromium for model turntables now and video frames in Sprint 2C;
- the student app will run it with expo-gl (Sprint 4) for interactive scenes.

**Why:** a scene must look the same in the builder, the video and the app. Two renderers would drift. Pure parts (timeline, optics, validation) are tested with `node --test`; the engine itself has no React dependency.

**Optics:** ray diagrams are computed from the lens and mirror formulas (Cartesian sign convention, NCERT) so rays and images are always correct for the chosen focal length and object distance.
