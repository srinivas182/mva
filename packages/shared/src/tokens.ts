/**
 * Mayura design tokens shared by the student app (Android, iOS, web) and the React portals.
 * Values follow the approved design (landing page v4, locked 13 Dec 2026).
 */
export const colors = {
  primary: '#0E6B73', // peacock teal
  primaryDeep: '#071A24', // deep ink
  lagoon: '#16A3A5',
  indigo: '#4C5BD9', // iris
  gold: '#F2B233',
  success: '#16A34A',
  warning: '#F59E0B',
  danger: '#E11D48',
  background: '#F4F8F8', // mist
  surface: '#FFFFFF',
  text: '#071A24',
  textMuted: '#4B6670',
  border: '#DCE8E9',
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

export const radius = { sm: 10, md: 16, lg: 22, pill: 999 } as const;

/** Brand type: Sora for headings, Manrope for text (both open-source, Google Fonts). */
export const fontFamilies = { display: 'Sora', body: 'Manrope' } as const;

export type ColorToken = keyof typeof colors;
