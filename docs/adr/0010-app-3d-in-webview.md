# ADR 0010 — The app runs the scene engine in a WebView (not expo-gl)

**Status:** Accepted (Sprint 4B). Updates ADR 0008, which planned expo-gl.

**Decision:** The student app shows 3D scenes by running the same browser bundle of `packages/scene-engine` (`dist/scene-player.js`, entry `src/player.ts`) inside `react-native-webview` on Android and iOS, and inside a sandboxed iframe on the web. The bundle (about 600 KB) is embedded in the app (`apps/student/src/generated/scenePlayer.ts`, made by `npm run build:player` in the scene-engine package), so 3D works offline with no extra download.

**Why:**
- One engine, unchanged, on HQ, video, Android, iOS and web; expo-gl would need a second loading path (GLB textures, image decoding) that can drift from what experts approved.
- WebView WebGL on Android uses the phone's GPU through Chrome, which is updated through the Play Store on old phones too.
- If WebGL is missing, the player reports `nogl` and the app shows the 2D ray diagram drawn from the same lens formula, with the same "now you try" steps.

**Messages:** the app sends `load`, `play`, `pause`, `seek`, `rays` (the student moves the object) and `camera`; the player sends `boot`, `ready`, `time`, `end`, `nogl` and `error`.

**Rules:** model files reach the player only through short-lived signed links for approved models; whenever `src/player.ts` or the engine changes, run `npm run build:player` and commit the generated file.
