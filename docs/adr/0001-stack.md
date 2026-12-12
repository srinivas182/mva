# ADR 0001 — Laravel + React, and one Expo codebase for the student app

**Status:** Accepted (Dec 2026)

**Decision:** Laravel 12 API with React (Inertia) portals; the student app is one React Native (Expo) codebase for Android, iOS and web.

**Why:** Laravel + React is the company standard. Expo lets the same React skills build all three student platforms, supports offline storage and screen-capture blocking, and builds iOS in the cloud without a Mac.

**Alternatives considered:** Flutter (separate language from the portals); separate React web app plus native apps (two codebases to maintain).
