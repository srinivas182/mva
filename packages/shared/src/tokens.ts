/**
 * Mayura design tokens shared by the student app (Android, iOS, web) and the React portals.
 * Values follow the reviewed student-journey mockups.
 */
export const colors = {
  primary: '#0E6B73', // peacock teal
  primaryDeep: '#0A2E3F',
  indigo: '#3B4CCA',
  gold: '#F2B233',
  success: '#16A34A',
  warning: '#F59E0B',
  danger: '#E11D48',
  background: '#F3F6F7',
  surface: '#FFFFFF',
  text: '#0F1B2D',
  textMuted: '#5E6E78',
  border: '#E2E8EB',
} as const;

export const typeScale = {
  caption: 12,
  body: 15,
  bodyLarge: 17,
  title: 19,
  headline: 26,
  display: 34,
} as const;

export const spacing = { xs: 4, sm: 8, md: 12, lg: 16, xl: 20, xxl: 28 } as const;

export const radius = { sm: 8, md: 12, lg: 18, pill: 999 } as const;

export type ColorToken = keyof typeof colors;
