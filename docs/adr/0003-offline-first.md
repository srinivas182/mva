# ADR 0003 — Offline-first student app

**Status:** Accepted

**Decision:** The mobile app stores the plan, downloaded lessons (encrypted), 3D models and a pool of unseen questions per topic on the device, works offline up to 7 days and syncs attempts when back online. The web app is online-first.

**Why:** Rural students have intermittent, costly data. Adaptive difficulty and the no-repeat rule must still work offline, so the server pre-assigns unseen question pools per student and topic.

**Consequence:** Attempts are append-only events with client IDs for conflict-free sync; licence and subscription checks require a check-in at least every 7 days.
