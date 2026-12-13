/**
 * Every word the student sees (English at launch; more languages later from HQ settings).
 * Functions are used where a value is inserted.
 */
export const en = {
  app: {
    name: 'Mayura Virtual Academy',
    tagline: 'NEET · JEE Main · JEE Advanced',
  },
  common: {
    continue: 'Continue',
    back: 'Back',
    tryAgain: 'Try again',
    offline: 'No internet right now. Check your signal and try again.',
    somethingWrong: 'Something went wrong. Please try again.',
  },
  signIn: {
    title: 'From your village to your dream college.',
    hero: 'NEET UG, JEE Main and JEE Advanced. Pick one, or both.',
    lead: 'Sign in with your mobile number. We send a 6-digit code on WhatsApp.',
    phoneLabel: 'Mobile number',
    phoneHint: '10 digits',
    phoneInvalid: 'Enter a 10-digit Indian mobile number.',
    send: 'Send code',
    privacy: 'We use your number only to sign you in and keep your account safe.',
  },
  verify: {
    title: 'Enter the code',
    sentOn: (phone: string, channel: string) => `We sent a code to ${phone} on ${channel === 'sms' ? 'SMS' : 'WhatsApp'}.`,
    codeLabel: '6-digit code',
    check: 'Check code',
    resendIn: (s: number) => `Send again in ${s} s`,
    resend: 'Send again',
    bySms: 'Send by SMS instead',
    byWhatsapp: 'Send on WhatsApp instead',
    changeNumber: 'Change number',
    switchTitle: 'Move your account to this phone?',
    switchBody: (device: string | null, left: number) =>
      `Your account is open on ${device ?? 'another phone'}. Moving it signs that phone out. You can move ${left} more time${left === 1 ? '' : 's'} this month.`,
    switchYes: 'Yes, use this phone',
    switchNo: 'No, keep it there',
    locked: 'You have changed phones too often this month. Please ask MVA support to unlock your new phone.',
  },
  consent: {
    title: 'Before we begin',
    lead: 'Please read how we use your information.',
    collected: 'What we collect',
    why: 'Why',
    promises: 'Our promises',
    name: 'Your name',
    born: 'Month and year you were born',
    month: 'Month',
    year: 'Year',
    agree: 'I have read this and I agree',
    submit: 'Agree and continue',
    under18: 'Because you are under 18, a parent or guardian must also agree. That is next.',
    months: ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'],
  },
  parent: {
    title: 'Ask a parent to agree',
    lead: 'We send your parent or guardian a short message with a link. They read it and tap "I agree".',
    phoneLabel: "Parent's or guardian's mobile number",
    relation: 'They are your',
    relations: { mother: 'Mother', father: 'Father', guardian: 'Guardian' },
    send: 'Send the link',
    sent: (to: string) => `Link sent to ${to}. Ask them to open it. This screen moves on by itself once they agree.`,
    waiting: 'Waiting for your parent…',
    declined: 'Your parent chose not to agree. You can talk to them and send the link again.',
    resend: 'Send again',
    another: 'Use a different number',
  },
  onboarding: {
    steps: 4,
    stepOf: (n: number, total: number) => `Step ${n} of ${total}`,
    examTitle: 'What are you preparing for?',
    exam: {
      neet: 'NEET',
      jee: 'JEE (Main + Advanced)',
      both: 'Both NEET and JEE',
    },
    classTitle: 'Where are you now?',
    classes: {
      class_11: 'Class 11',
      class_12: 'Class 12',
      repeater: 'Finished Class 12',
    },
    yearTitle: 'Which year will you write the exam?',
    timeTitle: 'How much time can you study each day?',
    minutes: (m: number) => (m < 60 ? `${m} min` : `${m / 60} hour${m === 60 ? '' : 's'}`),
    tipsTitle: 'When should we send your daily tips?',
    tipsLead: 'A morning tip on what to focus on, and a night tip on mistakes and traps to avoid.',
    morning: 'Morning tip',
    night: 'Night tip',
    quiet: (from: string, to: string) => `No messages between ${from} and ${to}.`,
    notifyTitle: 'Get tips as notifications?',
    notifyBody: 'At most 2 a day, at the times you chose. You can change this any time.',
    notifyYes: 'Yes, send tips',
    notifyNo: 'Only show them in the app',
    finish: 'Finish',
  },
  check: {
    introTitle: (exam: string) => `Your starting check for ${exam}`,
    introBody: 'It tells us where to begin with you, so every lesson after this fits you.',
    promises: [
      'About 25–30 minutes',
      'Starts easy, gets harder as you get answers right',
      'No score, no rank, no pressure',
      'Stop any time and continue later',
    ],
    start: 'Start',
    continue: 'Continue my check',
    notReady: 'Our teachers are still preparing this check. You can start learning now and take it later.',
    skip: "I haven't learnt this yet",
    submit: 'Next',
    numberLabel: 'Your answer',
    pause: 'Continue later',
    of: (n: number, total: number) => `${n} of ${total}`,
    chooseAll: 'Choose all that are correct',
    /** Shown as the student goes; never says right or wrong, only keeps them going. */
    cheers: [
      'Take your time. Read it once more if you like.',
      'Steady focus. You are doing well.',
      'Every answer helps us plan your best path.',
      'Not sure? "I haven\'t learnt this yet" is a fine answer.',
      'Halfway there. Keep going!',
      'Nearly done with this subject. Strong finish!',
    ],
    subjectDone: (subject: string) => `${subject} done. Take a breath. Next subject coming up.`,
  },
  map: {
    title: 'Your starting map',
    summary: (strong: number, building: number) =>
      strong > 0
        ? `${strong} chapter${strong === 1 ? '' : 's'} already strong · ${building} close`
        : `${building} chapter${building === 1 ? '' : 's'} close to strong`,
    states: {
      strong: 'Strong',
      building: 'Building',
      new: 'New for you',
      not_checked: 'Not checked yet',
    },
    firstWeek: 'Your first week',
    next: (exam: string) => `Start the ${exam} check`,
    home: 'Go to my plan',
  },
  home: {
    greeting: (name: string | null) => `Namaste${name ? `, ${name.split(' ')[0]}` : ''}!`,
    partOfDay: (hour: number) =>
      hour < 12
        ? 'Good morning. Let us make today count.'
        : hour < 17
          ? 'Good afternoon. A little progress now adds up.'
          : 'Good evening. A calm, focused session tonight?',
    tipSoon: (time: string) => `Your first morning tip arrives at ${time}: what to focus on today.`,
    tipInApp: (time: string) => `Your morning tip will be here at ${time}: what to focus on today.`,
    soon: 'Your daily plan, lessons and practice arrive here next.',
    signOut: 'Sign out',
  },
} as const;

export const t = en;
