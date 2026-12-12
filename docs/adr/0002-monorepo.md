# ADR 0002 — One monorepo

**Status:** Accepted

**Decision:** Backend, portals, student app, shared package and AI/media service live in one repository. Root npm workspaces cover `apps/*` and `packages/*`; the Laravel front end keeps its own lockfile.

**Why:** One pull request can change the API and the app together; shared types and rules cannot drift; CI runs only the parts that changed.

**Consequence:** Path-filtered CI jobs; the Laravel front end consumes `@mva/shared` through a path alias when needed.
