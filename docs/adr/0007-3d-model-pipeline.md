# ADR 0007 — 3D model pipeline: GLB, quantised geometry, WebP textures

**Status:** Accepted (Sprint 2A)

**Decision:** Lesson models are uploaded as GLB (CGTrader AI export). The AI & media service inspects them (triangles, textures, named parts, size) and optimises them with glTF-Transform in steps: dedup, prune, weld, simplify only when over 50,000 triangles, resize textures to 1024 px, convert textures to WebP, quantise geometry (KHR_mesh_quantization).

**Why not Draco or meshopt compression:** both need a WebAssembly decoder. The student app runs 3D inside React Native (Hermes), where WebAssembly is not available, so compressed models would not load. Quantisation needs no decoder and is read natively by three.js; WebP textures give most of the size savings.

**Also:** named parts, the node hierarchy and per-part materials are kept (no flatten, join or palette) so scenes can label, highlight and explode parts. Originals are kept in MVA storage because CGTrader deletes files 30 days after a subscription ends.

**Consequence:** models stay within the phone budget (≤ 50,000 triangles, textures ≤ 1024 px, ≤ 3 MB). Very dense models may still need a lighter re-generation; the library marks them "Too heavy".
