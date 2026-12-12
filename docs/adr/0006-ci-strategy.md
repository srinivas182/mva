# ADR 0006 — CI strategy

**Status:** Accepted

- Draft PRs run quick checks only (style, types, lint); ready PRs run the full suite once; nothing re-runs on main after merge.
- Jobs are path-filtered and limited to 12 minutes each; superseded runs are cancelled.
- Mobile builds run in Expo EAS (Android AAB, iOS) on merge to main once the Expo account is linked, uploading to the Play internal track and TestFlight.
