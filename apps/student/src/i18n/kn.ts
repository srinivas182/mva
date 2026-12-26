import type { en } from './en.ts';

type Widen<T> = T extends string
  ? string
  : T extends readonly (infer U)[]
    ? readonly Widen<U>[]
    : T extends (...a: infer A) => infer R
      ? (...a: A) => Widen<R>
      : T extends object
        ? { [K in keyof T]?: Widen<T[K]> }
        : T;

/** A translation: any part of the English strings, with the same shapes; what is missing falls back to English. */
export type Translation = Widen<typeof en>;

/**
 * Sprint 24A: Kannada for the screens students use most. Exam words (NEET, JEE, mock, level) stay in
 * English, as they are printed on the paper; Kannada carries the meaning around them. Anything not
 * here falls back to English and is listed for HQ (see i18n coverage).
 */
export const kn: Translation = {
  common: {
    continue: 'ಮುಂದುವರಿಸಿ',
    back: 'ಹಿಂದೆ',
    tryAgain: 'ಮತ್ತೆ ಪ್ರಯತ್ನಿಸಿ',
    offline: 'ಈಗ ಇಂಟರ್ನೆಟ್ ಇಲ್ಲ. ನಿಮ್ಮ ಸಿಗ್ನಲ್ ನೋಡಿ ಮತ್ತೆ ಪ್ರಯತ್ನಿಸಿ.',
    somethingWrong: 'ಏನೋ ತಪ್ಪಾಗಿದೆ. ದಯವಿಟ್ಟು ಮತ್ತೆ ಪ್ರಯತ್ನಿಸಿ.',
  },
  signIn: {
    title: 'ನಿಮ್ಮ ಹಳ್ಳಿಯಿಂದ ನಿಮ್ಮ ಕನಸಿನ ಕಾಲೇಜಿಗೆ.',
    hero: 'NEET UG, JEE Main ಮತ್ತು JEE Advanced. ಒಂದನ್ನು ಆರಿಸಿ, ಅಥವಾ ಎರಡನ್ನೂ.',
    lead: 'ನಿಮ್ಮ ಮೊಬೈಲ್ ಸಂಖ್ಯೆಯಿಂದ ಸೈನ್ ಇನ್ ಮಾಡಿ. WhatsApp‌ನಲ್ಲಿ 6 ಅಂಕಿಯ ಕೋಡ್ ಕಳುಹಿಸುತ್ತೇವೆ.',
    phoneLabel: 'ಮೊಬೈಲ್ ಸಂಖ್ಯೆ',
    phoneHint: '10 ಅಂಕಿಗಳು',
    phoneInvalid: '10 ಅಂಕಿಯ ಭಾರತೀಯ ಮೊಬೈಲ್ ಸಂಖ್ಯೆ ನಮೂದಿಸಿ.',
    send: 'WhatsApp‌ನಲ್ಲಿ ಕೋಡ್ ಕಳುಹಿಸಿ',
    titleTop: 'ನಿಮ್ಮ ಹಳ್ಳಿಯಿಂದ',
    titleBottom: 'ನಿಮ್ಮ ಕನಸಿನ ಕಾಲೇಜಿಗೆ.',
    slides: [
      { top: 'ನಿಮ್ಮ ಹಳ್ಳಿಯಿಂದ', bottom: 'ನಿಮ್ಮ ಕನಸಿನ ಕಾಲೇಜಿಗೆ.', lead: 'NEET UG, JEE Main ಮತ್ತು JEE Advanced. ಒಂದನ್ನು ಆರಿಸಿ, ಅಥವಾ ಎರಡನ್ನೂ.' },
      { top: 'ಪ್ರತಿ ವಿಷಯ ಕಲಿಯಿರಿ.', bottom: 'ಪ್ರತಿ ಪರೀಕ್ಷೆ ಗೆಲ್ಲಿರಿ.', lead: 'ಕೈಯಲ್ಲಿ ತಿರುಗಿಸಿ ನೋಡಬಹುದಾದ 3D ಪಾಠಗಳು.' },
      { top: 'ರಾತ್ರಿ 11ಕ್ಕೆ ಸಿಕ್ಕಿಹಾಕಿಕೊಂಡಿರಾ?', bottom: 'ಕಣಾದ ಇನ್ನೂ ಎಚ್ಚರವಾಗಿದ್ದಾರೆ.', lead: 'ಪ್ರತಿ ವಿಷಯಕ್ಕೂ ನಿಮ್ಮದೇ AI ಶಿಕ್ಷಕ.' },
      { top: 'ಸಿಗ್ನಲ್ ಇಲ್ಲವೇ?', bottom: 'ನಿಮ್ಮ ಪಾಠಗಳು ಆದರೂ ನಡೆಯುತ್ತವೆ.', lead: 'Wi-Fi‌ನಲ್ಲಿ ಡೌನ್‌ಲೋಡ್ ಮಾಡಿ. ಎಲ್ಲಿಯಾದರೂ ಕಲಿಯಿರಿ.' },
      { top: 'ನೀವು ಸಿದ್ಧರಾದಾಗ ಮಾತ್ರ', bottom: 'ಕಠಿಣ ಪ್ರಶ್ನೆಗಳು.', lead: 'ಪ್ರತಿ ಸರಿಯುತ್ತರ ನಿಮ್ಮನ್ನು ಒಂದು ಹೆಜ್ಜೆ ಮೇಲೆ ಕರೆದೊಯ್ಯುತ್ತದೆ.' },
    ],
    slideLabel: (n: number, total: number) => `${total}ರಲ್ಲಿ ${n}ನೇ ಸಂದೇಶ`,
    privacyShort: 'ಪಾಸ್‌ವರ್ಡ್ ಬೇಡ. ನಿಮ್ಮ ಸಂಖ್ಯೆಯನ್ನು ಸೈನ್ ಇನ್‌ಗೆ ಮಾತ್ರ ಬಳಸುತ್ತೇವೆ.',
    privacy: 'ನಿಮ್ಮ ಸಂಖ್ಯೆಯನ್ನು ಸೈನ್ ಇನ್ ಮಾಡಲು ಮತ್ತು ನಿಮ್ಮ ಖಾತೆಯನ್ನು ಸುರಕ್ಷಿತವಾಗಿಡಲು ಮಾತ್ರ ಬಳಸುತ್ತೇವೆ.',
  },
  verify: {
    title: 'ಕೋಡ್ ನಮೂದಿಸಿ',
    sentOn: (phone: string, channel: string) => `${phone} ಗೆ ${channel === 'sms' ? 'SMS' : 'WhatsApp'} ಮೂಲಕ ಕೋಡ್ ಕಳುಹಿಸಿದ್ದೇವೆ.`,
    codeLabel: '6 ಅಂಕಿಯ ಕೋಡ್',
    check: 'ಕೋಡ್ ಪರಿಶೀಲಿಸಿ',
    resendIn: (s: number) => `${s} ಸೆಕೆಂಡಿನಲ್ಲಿ ಮತ್ತೆ ಕಳುಹಿಸಬಹುದು`,
    resend: 'ಮತ್ತೆ ಕಳುಹಿಸಿ',
    bySms: 'ಬದಲಿಗೆ SMS ಮೂಲಕ ಕಳುಹಿಸಿ',
    byWhatsapp: 'ಬದಲಿಗೆ WhatsApp‌ನಲ್ಲಿ ಕಳುಹಿಸಿ',
    changeNumber: 'ಸಂಖ್ಯೆ ಬದಲಿಸಿ',
    switchTitle: 'ನಿಮ್ಮ ಖಾತೆಯನ್ನು ಈ ಫೋನಿಗೆ ಸರಿಸಬೇಕೇ?',
    switchBody: (device: string | null, left: number) =>
      `ನಿಮ್ಮ ಖಾತೆ ${device ?? 'ಇನ್ನೊಂದು ಫೋನ್'}ನಲ್ಲಿ ತೆರೆದಿದೆ. ಸರಿಸಿದರೆ ಆ ಫೋನಿನಿಂದ ಸೈನ್ ಔಟ್ ಆಗುತ್ತದೆ. ಈ ತಿಂಗಳು ಇನ್ನೂ ${left} ಬಾರಿ ಸರಿಸಬಹುದು.`,
    switchYes: 'ಹೌದು, ಈ ಫೋನ್ ಬಳಸಿ',
    switchNo: 'ಬೇಡ, ಅಲ್ಲೇ ಇರಲಿ',
    locked: 'ಈ ತಿಂಗಳು ನೀವು ಹಲವು ಬಾರಿ ಫೋನ್ ಬದಲಿಸಿದ್ದೀರಿ. ಹೊಸ ಫೋನ್ ತೆರೆಯಲು ದಯವಿಟ್ಟು MVA ಸಹಾಯವನ್ನು ಸಂಪರ್ಕಿಸಿ.',
  },
  onboarding: {
    stepOf: (n: number, total: number) => `${total}ರಲ್ಲಿ ${n}ನೇ ಹಂತ`,
    examTitle: 'ನೀವು ಯಾವುದಕ್ಕೆ ತಯಾರಿ ಮಾಡುತ್ತಿದ್ದೀರಿ?',
    exam: { neet: 'NEET', jee: 'JEE (Main + Advanced)', both: 'NEET ಮತ್ತು JEE ಎರಡೂ' },
    classTitle: 'ನೀವು ಈಗ ಎಲ್ಲಿದ್ದೀರಿ?',
    classes: { class_11: 'ಪ್ರಥಮ PUC (11ನೇ ತರಗತಿ)', class_12: 'ದ್ವಿತೀಯ PUC (12ನೇ ತರಗತಿ)', repeater: '12ನೇ ತರಗತಿ ಮುಗಿದಿದೆ' },
    yearTitle: 'ಯಾವ ವರ್ಷ ಪರೀಕ್ಷೆ ಬರೆಯುತ್ತೀರಿ?',
    timeTitle: 'ದಿನಕ್ಕೆ ಎಷ್ಟು ಸಮಯ ಓದಬಹುದು?',
    minutes: (m: number) => (m < 60 ? `${m} ನಿಮಿಷ` : `${m / 60} ಗಂಟೆ`),
    tipsTitle: 'ದೈನಂದಿನ ಸಲಹೆಗಳನ್ನು ಯಾವಾಗ ಕಳುಹಿಸಲಿ?',
    tipsLead: 'ಬೆಳಿಗ್ಗೆ: ಇಂದು ಯಾವುದರ ಮೇಲೆ ಗಮನ ಕೊಡಬೇಕು. ರಾತ್ರಿ: ತಪ್ಪಿಸಬೇಕಾದ ತಪ್ಪುಗಳು ಮತ್ತು ಬಲೆಗಳು.',
    morning: 'ಬೆಳಗಿನ ಸಲಹೆ',
    night: 'ರಾತ್ರಿಯ ಸಲಹೆ',
    quiet: (from: string, to: string) => `${from} ರಿಂದ ${to} ರವರೆಗೆ ಯಾವುದೇ ಸಂದೇಶವಿಲ್ಲ.`,
    notifyTitle: 'ಸಲಹೆಗಳನ್ನು ನೋಟಿಫಿಕೇಶನ್ ಆಗಿ ಪಡೆಯಬೇಕೇ?',
    notifyBody: 'ದಿನಕ್ಕೆ ಗರಿಷ್ಠ 2, ನೀವು ಆರಿಸಿದ ಸಮಯದಲ್ಲಿ. ಯಾವಾಗ ಬೇಕಾದರೂ ಬದಲಿಸಬಹುದು.',
    notifyYes: 'ಹೌದು, ಸಲಹೆ ಕಳುಹಿಸಿ',
    notifyNo: 'ಆ್ಯಪ್‌ನಲ್ಲಿ ಮಾತ್ರ ತೋರಿಸಿ',
    finish: 'ಮುಗಿಸಿ',
  },
  home: {
    skillsNext: (chapter: string, score: string) => `ಮುಂದೆ: ${chapter} (${score}/10).`,
    skillsOpen: 'ಎಲ್ಲಾ ಅಧ್ಯಾಯಗಳನ್ನು ನೋಡಿ ›',
    greeting: (name: string | null) => `ನಮಸ್ತೆ${name ? `, ${name.split(' ')[0]}` : ''}!`,
    partOfDay: (hour: number) =>
      hour < 12
        ? 'ಶುಭೋದಯ. ಇಂದಿನ ದಿನವನ್ನು ಸಾರ್ಥಕಗೊಳಿಸೋಣ.'
        : hour < 17
          ? 'ಶುಭ ಮಧ್ಯಾಹ್ನ. ಈಗಿನ ಸ್ವಲ್ಪ ಪ್ರಗತಿಯೂ ದೊಡ್ಡದಾಗುತ್ತದೆ.'
          : 'ಶುಭ ಸಂಜೆ. ಇಂದು ರಾತ್ರಿ ಶಾಂತವಾಗಿ, ಗಮನವಿಟ್ಟು ಓದೋಣವೇ?',
    tipSoon: (time: string) => `ನಿಮ್ಮ ಮೊದಲ ಬೆಳಗಿನ ಸಲಹೆ ${time}ಕ್ಕೆ ಬರುತ್ತದೆ: ಇಂದು ಯಾವುದರ ಮೇಲೆ ಗಮನ.`,
    tipInApp: (time: string) => `ನಿಮ್ಮ ಬೆಳಗಿನ ಸಲಹೆ ${time}ಕ್ಕೆ ಇಲ್ಲಿರುತ್ತದೆ: ಇಂದು ಯಾವುದರ ಮೇಲೆ ಗಮನ.`,
    soon: 'ನಿಮ್ಮ ದೈನಂದಿನ ಯೋಜನೆ, ಪಾಠಗಳು ಮತ್ತು ಅಭ್ಯಾಸ ಇಲ್ಲಿ ಬರುತ್ತವೆ.',
    today: 'ಇಂದಿನ ಯೋಜನೆ',
    planned: (done: number, planned: number) => `${planned} ನಿಮಿಷದಲ್ಲಿ ${done}`,
    kinds: {
      lesson: 'ಕಲಿಯಿರಿ',
      practice: 'ಅಭ್ಯಾಸ',
      revise: 'ಪುನರಾವರ್ತನೆ',
      test: 'ಪರೀಕ್ಷೆ',
      recap: 'ಮರುನೋಟ',
      checklist: 'ಸಿದ್ಧರಾಗಿ',
      mock: 'ಮಿನಿ ಮಾಕ್',
      part_test: 'ಭಾಗ ಪರೀಕ್ಷೆ',
    },
    level: (n: number) => `ಹಂತ ${n} ರಿಂದ ಆರಂಭ`,
    moved: 'ಹಿಂದಿನ ದಿನದಿಂದ ಸರಿಸಲಾಗಿದೆ',
    noLessonYet: 'ನಮ್ಮ ಶಿಕ್ಷಕರು ಈ ಪಾಠವನ್ನು ಇನ್ನೂ ಸಿದ್ಧಪಡಿಸುತ್ತಿದ್ದಾರೆ.',
    markDone: 'ಮುಗಿದಿದೆ ಎಂದು ಗುರುತಿಸಿ',
    done: 'ಮುಗಿದಿದೆ',
    empty: 'ಇಂದು ಏನೂ ಯೋಜಿಸಿಲ್ಲ. ಸಣ್ಣ ಪುನರಾವರ್ತನೆ ಅಥವಾ ವಿಶ್ರಾಂತಿ ಎರಡೂ ಸರಿ.',
    offline: 'ಈಗ ಸಿಗ್ನಲ್ ಇಲ್ಲ. ಡೌನ್‌ಲೋಡ್ ಮಾಡಿದ ಪಾಠಗಳು ನಡೆಯುತ್ತವೆ; ಆನ್‌ಲೈನ್ ಬಂದಾಗ ನಿಮ್ಮ ಪ್ರಗತಿ ಕಳುಹಿಸಲಾಗುತ್ತದೆ.',
    saved: 'ನಿಮ್ಮ ಫೋನಿನಲ್ಲಿ',
    hello: (name: string | null) => `ನಮಸ್ತೆ${name ? `, ${name.split(' ')[0]}` : ''}`,
    morningTip: (time: string) => `ಬೆಳಗಿನ ಸಲಹೆ · ${time}`,
    fromGargi: 'ನಿಮ್ಮ ಕೋಚ್ ಗಾರ್ಗಿಯಿಂದ',
    summary: (minutes: number, done: number, total: number) => `${minutes} ನಿಮಿಷ · ${total}ರಲ್ಲಿ ${done} ಮುಗಿದಿದೆ`,
    sub: {
      lesson: (m: number) => `3D ಪಾಠ · ${m} ನಿಮಿಷ`,
      practice: (m: number) => `ಮುಂದುವರಿದಂತೆ ಕಠಿಣವಾಗುತ್ತದೆ · ${m} ನಿಮಿಷ`,
      revise: (subject: string, m: number) => `${subject} · ${m} ನಿಮಿಷ`,
      test: (m: number) => `ಈ ವಾರದ ಅಧ್ಯಾಯಗಳು, ನಿಜವಾದ ಪರೀಕ್ಷಾ ಪರದೆ · ${m} ನಿಮಿಷ`,
      checklist: 'ಪ್ರವೇಶ ಪತ್ರ, ID, ಫೋಟೋ, ಬಟ್ಟೆ: ಇಂದು ರಾತ್ರಿ ಗುರುತಿಸಿ',
    },
    thisWeek: 'ಈ ವಾರ ಮುಗಿದ ಯೋಜನೆ',
    hoursMinutes: (min: number) => (min >= 60 ? `${Math.floor(min / 60)} ಗಂ ${min % 60} ನಿ` : `${min} ನಿ`),
    chaptersStrong: 'ನಿಮ್ಮ ಯೋಜನೆಯಲ್ಲಿ ಬಲವಾದವು',
    of: (n: number) => `/ ${n}`,
  },
  tabs: { today: 'ಇಂದು', learn: 'ಕಲಿಯಿರಿ', practise: 'ಅಭ್ಯಾಸ', me: 'ನಾನು' },
  mastery: {
    not_started: 'ಆರಂಭಿಸಿಲ್ಲ',
    learning: 'ಕಲಿಯುತ್ತಿದ್ದೇನೆ',
    practising: 'ಅಭ್ಯಾಸ ಮಾಡುತ್ತಿದ್ದೇನೆ',
    strong: 'ಬಲವಾಗಿದೆ',
    mastered: 'ಪರಿಣತಿ',
    needs_refresh: 'ಮತ್ತೊಮ್ಮೆ ನೋಡಬೇಕು',
  },
  learn: {
    openChapter: 'ಅಧ್ಯಾಯ ತೆರೆಯಿರಿ ›',
    chapterScore: 'ಇಡೀ ಅಧ್ಯಾಯ',
    scoreA11y: (n: number) => `ಈ ಅಧ್ಯಾಯದಲ್ಲಿ ನಿಮ್ಮ ಅಂಕ: 10ರಲ್ಲಿ ${n.toFixed(1)}`,
    title: 'ಕಲಿಯಿರಿ',
    lead: 'ನಿಮ್ಮ ಪರೀಕ್ಷೆಯ ಪ್ರತಿ ಅಧ್ಯಾಯ ಮತ್ತು ಅದರಲ್ಲಿ ನಿಮ್ಮ ಅಂಕ. ವಿಷಯಗಳು, ಪ್ಯಾಕ್‌ಗಳು ಮತ್ತು ಪರೀಕ್ಷೆಗಳಿಗಾಗಿ ಅಧ್ಯಾಯ ತೆರೆಯಿರಿ.',
    lessonReady: 'ಪಾಠ ಸಿದ್ಧ',
    lessonDone: 'ಪಾಠ ಮುಗಿದಿದೆ',
    lessonSoon: 'ಪಾಠ ಶೀಘ್ರದಲ್ಲೇ',
  },
  practise: {
    title: 'ಅಭ್ಯಾಸ',
    lead: 'ಪ್ರತಿ ಸರಿಯುತ್ತರದೊಂದಿಗೆ ಕಠಿಣವಾಗುವ ಪ್ರಶ್ನೆಗಳು. ಪರೀಕ್ಷಕರು ಬಳಸುವ ಪ್ರತಿ ಪ್ರಶ್ನೆ ಪ್ರಕಾರ, ನಿಮ್ಮ ಮಟ್ಟದಲ್ಲಿ.',
    today: 'ಇಂದು',
    start: 'ಆರಂಭಿಸಿ',
    resume: 'ಮುಂದುವರಿಸಿ',
    done: 'ಮುಗಿದಿದೆ',
    chapters: 'ನಿಮ್ಮ ಅಧ್ಯಾಯಗಳು',
    chaptersLead: 'ಯಾವುದೇ ಅಧ್ಯಾಯ ಆರಿಸಿ. ಕಳೆದ ಬಾರಿ ನಿಲ್ಲಿಸಿದಲ್ಲಿಂದ ಆರಂಭಿಸುತ್ತೀರಿ.',
    none: 'ಅಭ್ಯಾಸ ಪ್ರಶ್ನೆಗಳನ್ನು ನಮ್ಮ ಶಿಕ್ಷಕರು ಸಿದ್ಧಪಡಿಸುತ್ತಿದ್ದಾರೆ. ತಜ್ಞರು ಅನುಮೋದಿಸಿದ ತಕ್ಷಣ ಇಲ್ಲಿ ಬರುತ್ತವೆ.',
    levelNow: (n: number) => `ಹಂತ ${n}`,
    notStarted: 'ಆರಂಭಿಸಿಲ್ಲ',
    types: (met: number, total: number) => `${total} ಪ್ರಶ್ನೆ ಪ್ರಕಾರಗಳಲ್ಲಿ ${met} ನೋಡಿದ್ದೀರಿ`,
    examiner: 'ಪರೀಕ್ಷಕರ ಕಾರ್ಡ್',
    practiseThis: 'ಅಭ್ಯಾಸ ಮಾಡಿ',
    minutes: (n: number) => `${n} ನಿಮಿಷ`,
  },
  oops: {
    title: 'ಈ ಪರದೆಯಲ್ಲಿ ಏನೋ ತಪ್ಪಾಗಿದೆ',
    body: 'ನಿಮ್ಮ ಕೆಲಸ ಉಳಿಸಲಾಗಿದೆ. ನಿಮ್ಮ ಯಾವುದೇ ವಿವರವಿಲ್ಲದೆ ನಮಗೆ ತಿಳಿಸಲಾಗಿದೆ. ಮತ್ತೆ ಪ್ರಯತ್ನಿಸಿ, ಅಥವಾ ಹಿಂದೆ ಹೋಗಿ.',
    retry: 'ಮತ್ತೆ ಪ್ರಯತ್ನಿಸಿ',
  },
  countdown: {
    days: (n: number, exam: string) => (n === 0 ? `${exam} ಇಂದು` : n === 1 ? `${exam} ನಾಳೆ` : `${exam}ಗೆ ${n} ದಿನಗಳು`),
    finalWeek: 'ಕೊನೆಯ ವಾರ: ಪುನರಾವರ್ತನೆ ಮಾತ್ರ. ಹೊಸ ಅಧ್ಯಾಯಗಳಿಲ್ಲ, ಗೊತ್ತಿರುವುದನ್ನು ಇನ್ನಷ್ಟು ಚುರುಕಾಗಿ ನೆನಪಿಸಿಕೊಳ್ಳಿ.',
    calm: 'ಪ್ರತಿದಿನದ ನಿರಂತರ ಕೆಲಸ ಮುಖ್ಯ. ನಿಮ್ಮ ಯೋಜನೆ ಪರೀಕ್ಷಾ ದಿನಾಂಕಕ್ಕೆ ತಕ್ಕಂತೆ ಇದೆ.',
    open: 'ಪರೀಕ್ಷಾ ದಿನದ ಪಟ್ಟಿ',
    reporting: (time: string) => `${time} ಕ್ಕಿಂತ ಮೊದಲು ಕೇಂದ್ರ ತಲುಪಿ; ಗೇಟ್ ಸಮಯಕ್ಕೆ ಸರಿಯಾಗಿ ಮುಚ್ಚುತ್ತದೆ.`,
  },
  exam: {
    viewIn: 'ಈ ಭಾಷೆಯಲ್ಲಿ ನೋಡಿ',
    englishFinal: 'ಎರಡೂ ಆವೃತ್ತಿಗಳಲ್ಲಿ ವ್ಯತ್ಯಾಸವಿದ್ದರೆ ಇಂಗ್ಲಿಷ್ ಆವೃತ್ತಿಯೇ ಅಂತಿಮ (NTA ಮುದ್ರಿಸುವಂತೆ).',
    englishOnly: 'ಈ ಪ್ರಶ್ನೆ ಸದ್ಯಕ್ಕೆ ಇಂಗ್ಲಿಷ್‌ನಲ್ಲಿ ಮಾತ್ರ ಇದೆ.',
  },
  practice: {
    knVersion: 'ಕನ್ನಡದಲ್ಲಿ',
  },
  me: {
    title: 'ನಾನು',
    exam: { neet: 'NEET UG', jee: 'JEE Main ಮತ್ತು Advanced', both: 'NEET ಮತ್ತು JEE' },
    downloads: 'ಈ ಫೋನಿನಲ್ಲಿರುವ ಪಾಠಗಳು',
    none: 'ಇನ್ನೂ ಯಾವುದೇ ಪಾಠ ಉಳಿಸಿಲ್ಲ.',
    remove: 'ತೆಗೆದುಹಾಕಿ',
    downloadNow: 'ಮುಂದಿನ ಪಾಠಗಳನ್ನು ಈಗ ಡೌನ್‌ಲೋಡ್ ಮಾಡಿ',
    downloading: 'ಡೌನ್‌ಲೋಡ್ ಆಗುತ್ತಿದೆ…',
    signOut: 'ಈ ಫೋನಿನಿಂದ ಸೈನ್ ಔಟ್',
    signOutConfirm: 'ಹೌದು, ಸೈನ್ ಔಟ್',
    cancel: 'ರದ್ದುಮಾಡಿ',
    back: 'ಹಿಂದೆ',
  },
  wellbeing: {
    title: 'ನೀವು ಹೇಗಿದ್ದೀರಿ?',
    helpNow: 'ಈಗಲೇ ಸಹಾಯ ಬೇಕೇ?',
  },
  shared: {
    title: 'ಯಾರು ಓದುತ್ತಿದ್ದಾರೆ?',
    lead: 'ಈ ಟ್ಯಾಬ್ಲೆಟ್ ಹಂಚಿಕೊಂಡದ್ದು. ನಿಮ್ಮ ಹೆಸರು ಒತ್ತಿ, ನಿಮ್ಮ 4 ಅಂಕಿಯ PIN ಟೈಪ್ ಮಾಡಿ. ಯಾರಿಗೂ ಬೇರೆಯವರ ಕೆಲಸ ಕಾಣುವುದಿಲ್ಲ.',
    none: 'ಈ ಟ್ಯಾಬ್ಲೆಟ್‌ಗೆ ಇನ್ನೂ ಯಾರೂ ಸೇರಿಲ್ಲ. ಮೊದಲ ವಿದ್ಯಾರ್ಥಿ ತಮ್ಮ ಮೊಬೈಲ್ ಸಂಖ್ಯೆಯಿಂದ ಸೇರಿಕೊಳ್ಳುತ್ತಾರೆ.',
    add: 'ವಿದ್ಯಾರ್ಥಿಯನ್ನು ಸೇರಿಸಿ',
    pin: 'ನಿಮ್ಮ 4 ಅಂಕಿಯ PIN',
    open: 'ತೆರೆಯಿರಿ',
    back: 'ನಾನಲ್ಲ',
    ownPhone: 'ಇದು ನನ್ನದೇ ಫೋನ್',
    lab: 'ಕಾಲೇಜು ಲ್ಯಾಬ್ ಕಂಪ್ಯೂಟರ್',
    tabletLink: 'ಮನೆಯ ಹಂಚಿಕೆಯ ಟ್ಯಾಬ್ಲೆಟ್',
    switch: 'ವಿದ್ಯಾರ್ಥಿ ಬದಲಿಸಿ',
  },
  collegeLab: {
    title: 'ಕಾಲೇಜು ಲ್ಯಾಬ್ ಕಂಪ್ಯೂಟರ್',
    signIn: 'ಸೈನ್ ಇನ್',
    signOut: 'ಈ ಕಂಪ್ಯೂಟರ್‌ನಿಂದ ಸೈನ್ ಔಟ್',
    private: 'ಇದು ಖಾಸಗಿಯಾಗಿರುತ್ತದೆ. ನಿಮ್ಮದೇ ಫೋನಿನಲ್ಲಿ ತೆರೆಯಿರಿ.',
  },
  lesson: {
    watchVideo: 'ವಿಡಿಯೋ ಆಗಿ ನೋಡಿ (ದುರ್ಬಲ ಸಿಗ್ನಲ್‌ನಲ್ಲಿ ಕಡಿಮೆ ಡೇಟಾ)',
    watchVideoKn: 'ಕನ್ನಡ ವಿಡಿಯೋ ನೋಡಿ',
    closeVideo: 'ಪಾಠಕ್ಕೆ ಹಿಂತಿರುಗಿ',
  },
  myData: {
    title: 'ನನ್ನ ಮಾಹಿತಿ',
    lead: 'ಮಯೂರ ನಿಮ್ಮ ಬಗ್ಗೆ ಇಟ್ಟುಕೊಂಡಿರುವ ಎಲ್ಲವೂ, ಪ್ರಕಾರವಾರು. ನೀವು ಆರಿಸದ ಯಾರಿಗೂ ಇದನ್ನು ಹಂಚುವುದಿಲ್ಲ.',
    meLead: 'ಮಯೂರ ನಿಮ್ಮ ಬಗ್ಗೆ ಏನು ಇಟ್ಟುಕೊಂಡಿದೆ, ನಿಮ್ಮ ಒಪ್ಪಿಗೆಗಳು, ಮತ್ತು ಅದನ್ನು ಸರಿಪಡಿಸುವ ಅಥವಾ ಅಳಿಸುವ ವಿಧಾನ ನೋಡಿ.',
    account: 'ಖಾತೆ',
    profile: 'ನಿಮ್ಮ ಆಯ್ಕೆಗಳು',
    records: 'ನೀವು ಮಾಡಿದ್ದು',
    kept: 'ಕಾನೂನಿನಂತೆ ಇಡುವುದು',
    consents: 'ಒಪ್ಪಿಗೆಗಳು',
    correct: 'ಏನಾದರೂ ಸರಿಪಡಿಸಲು ಸಹಾಯ ಬಳಸಿ. ಎಲ್ಲವನ್ನೂ ಅಳಿಸಲು ನಾನು ಪುಟದಲ್ಲಿ "ನನ್ನ ಖಾತೆ ಅಳಿಸಿ" ಬಳಸಿ.',
  },
  terms: {
    inExam: (word: string) => `ಪ್ರಶ್ನಾಪತ್ರಿಕೆಯಲ್ಲಿ: ${word}`,
    close: 'ಮುಚ್ಚಿ',
    hint: 'ಕನ್ನಡ ಅರ್ಥಕ್ಕಾಗಿ ಅಡಿಗೆರೆ ಇರುವ ಪದ ಒತ್ತಿ.',
    a11y: (word: string) => `${word}: ಕನ್ನಡ ಅರ್ಥಕ್ಕಾಗಿ ಒತ್ತಿ`,
  },
  language: {
    lessonSwitch: 'ಪಾಠದ ಭಾಷೆ',
    title: 'ಭಾಷೆ',
    lead: 'ಆ್ಯಪ್‌ನ ಪರದೆಗಳ ಭಾಷೆ. ಪರೀಕ್ಷೆಯ ಪದಗಳು ಇಂಗ್ಲಿಷ್‌ನಲ್ಲೇ ಇರುತ್ತವೆ, ಪ್ರಶ್ನಾಪತ್ರಿಕೆಯಂತೆ.',
    pick: 'ನಿಮ್ಮ ಭಾಷೆ ಆರಿಸಿ',
  },
};
