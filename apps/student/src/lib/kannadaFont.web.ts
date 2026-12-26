import { Asset } from 'expo-asset';
import { fonts } from './theme';

/**
 * Sprint 24H (walkthrough): on the web, browsers drew Kannada in whatever font they had, small and
 * thin. Each brand font name gets a second face that covers only Kannada letters (U+0C80–U+0CFF),
 * from the bundled Noto Sans Kannada (SIL Open Font License), sized up to match Manrope and Sora.
 */
let done = false;
export function useKannadaFont(): void {
  if (done || typeof document === 'undefined') return;
  done = true;
  // eslint-disable-next-line @typescript-eslint/no-require-imports -- assets are bundled by require
  const medium = Asset.fromModule(require('../../assets/fonts/NotoSansKannada-500.woff2')).uri;
  // eslint-disable-next-line @typescript-eslint/no-require-imports -- assets are bundled by require
  const bold = Asset.fromModule(require('../../assets/fonts/NotoSansKannada-700.woff2')).uri;
  const faces = Object.values(fonts)
    .map((family) => {
      const url = /Bold|ExtraBold|SemiBold/.test(family) ? bold : medium;
      return `@font-face{font-family:'${family}';src:url('${url}') format('woff2');unicode-range:U+0C80-0CFF,U+200C-200D;size-adjust:112%;font-display:swap;}`;
    })
    .join('\n');
  const style = document.createElement('style');
  style.setAttribute('data-mva', 'kannada');
  style.textContent = faces;
  document.head.appendChild(style);
}
