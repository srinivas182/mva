# Design system and budgets

Source of truth: `packages/shared/src/tokens.ts` and `budgets.ts`, used by the app and portals.

## Tokens
| Token | Value |
| --- | --- |
| primary (peacock teal) | `#0E6B73` |
| primaryDeep | `#0A2E3F` |
| indigo | `#3B4CCA` |
| gold | `#F2B233` |
| success / warning / danger | `#16A34A` / `#F59E0B` / `#E11D48` |
| background / surface | `#F3F6F7` / `#FFFFFF` |
| text / textMuted | `#0F1B2D` / `#5E6E78` |

Type scale: 12 / 15 / 17 / 19 / 26 / 34. Spacing: 4, 8, 12, 16, 20, 28. Radius: 8, 12, 18, pill.

## Performance budgets
| Budget | Limit |
| --- | --- |
| Android download | ≤ 40 MB |
| Cold start | < 3 s on a 2 GB RAM phone |
| Screen load | < 2 s on 4G |
| Video start | < 2 s on 4G, < 3 s on 3G (240p) |
| Rebuffering | < 1% of watch time |
| 3D model | ≤ 50,000 triangles, textures ≤ 1024 px, GLB ≤ 3 MB |
| Offline | up to 7 days |

## Accessibility and tone
- Large-text mode, voice navigation for key flows; WCAG 2.1 AA for portals.
- Encouraging copy: no rank comparisons, no countdown panic, effort before marks.
