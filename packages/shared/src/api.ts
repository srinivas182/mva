import type { MasteryState } from './domain.ts';
/**
 * API client shared by the student app and portals. Every route is versioned under /api/v1.
 * Student calls send the bearer token from sign-in; errors carry the server's message and code.
 */
export interface HealthResponse {
  status: 'ok' | 'degraded';
  app: string;
  api_version: 'v1';
  checks: Record<string, boolean>;
}

export type Platform = 'android' | 'ios' | 'web';
export type Channel = 'whatsapp' | 'sms';

export interface DeviceInfo {
  uid: string;
  platform: Platform;
  model?: string | null;
  app_version?: string | null;
}

/** Sprint 26A */
export interface SecurityConfig {
  turnstile_site_key: string | null;
  integrity: { cloud_project_number: string } | null;
}

export interface SignInProof {
  botToken?: string;
  integrityToken?: string;
}

export interface OtpChallenge {
  challenge_id: number;
  phone: string;
  channel: Channel;
  expires_in: number;
  resend_in: number;
  other_channel: Channel | null;
}

export type NextStep = 'consent' | 'parent_consent' | 'onboarding' | 'diagnostic' | 'home';
export type ConsentState = 'needed' | 'parent_pending' | 'granted' | 'withdrawn';

export interface StudentProfile {
  id: number;
  phone: string;
  name: string | null;
  consent_state: ConsentState;
  minor: boolean | null;
  next: NextStep;
  /** Sprint 17A: an expert who checks content by using the app. */
  expert?: boolean;
  /** Sprint 24A: the language chosen for the app (en, kn, or one HQ added). */
  language?: string;
}

/** Sprint 23F: the student's own phone, a shared tablet at home, or a college lab computer. */
export type DeviceMode = 'own' | 'family' | 'lab';

export interface SignInResult {
  token: string;
  student: StudentProfile;
  device: { id: number | null; kind: 'phone' | 'web' | 'shared'; can_download: boolean };
  mode?: DeviceMode;
}

export interface GlossaryWord {
  id: number;
  term_en: string;
  term_kn: string;
  meaning_en: string | null;
  meaning_kn: string | null;
}

export interface SharedMember {
  id: number;
  name: string;
  locked: boolean;
}

export interface LabState {
  colleges: { id: number; name: string; pin_set: boolean }[];
}

export interface PrivacyNotice {
  version: string;
  title: string;
  collected: string[];
  purposes: Record<string, string>;
  promises: string[];
  /** Sprint 25C (DPDP): the student's rights and how long data is kept. */
  rights?: string[];
  retention?: string[];
  contact: string;
}

/** Sprint 25C (DPDP): what MVA holds about the student. */
export interface AccountData {
  account: { phone: string; name: string | null; born: string | null; created: string | null; consent: string };
  profile: Record<string, string | number | boolean>;
  records: Record<string, number>;
  kept_by_law: { payments: number; invoices: number };
  consents: { given_by: string; status: string; notice_version: string; created_at: string; withdrawn_at: string | null }[];
}

export type ExamChoice = 'neet' | 'jee' | 'both';

export interface OnboardingProfile {
  exam_choice: ExamChoice;
  class_level: 'class_11' | 'class_12' | 'repeater';
  exam_year: number;
  daily_minutes: number;
  /** HH:MM, India time. */
  tip_morning: string;
  tip_night: string;
  quiet_start: string;
  quiet_end: string;
  notifications_ok: boolean;
}

export interface DiagnosticSummary {
  id: number;
  track: 'neet' | 'jee';
  status: 'in_progress' | 'completed';
  subjects: string[];
  minutes_used: number;
}

/** A question on screen. Correct answers are never sent to the app. */
export interface DiagnosticStep {
  question: {
    id: number;
    stem: string;
    answer_type: 'single' | 'multiple' | 'numerical';
    options: { label: string; text: string }[];
  };
  subject: string;
  progress: {
    subject_index: number;
    subjects: number;
    asked_in_subject: number;
    subject_total: number;
    asked: number;
    total: number;
  };
}

export type ChapterState = 'strong' | 'building' | 'new' | 'not_checked';

/** The result: no score or rank, just where to start. */
export interface StartingMap {
  message: string;
  subjects: {
    subject: string;
    units: { unit_id: number; title: string; state: ChapterState }[];
    counts: Partial<Record<ChapterState, number>>;
  }[];
  first_week: {
    unit_id: number;
    subject: string;
    title: string;
    why: string;
  }[];
}

export class ApiError extends Error {
  readonly status: number;
  readonly code: string | null;
  readonly errors: Record<string, string[]>;
  readonly body: Record<string, unknown>;

  constructor(status: number, body: Record<string, unknown>) {
    super(typeof body.message === 'string' ? body.message : `Request failed (${status})`);
    this.status = status;
    this.code = typeof body.code === 'string' ? body.code : null;
    this.errors = (body.errors as Record<string, string[]>) ?? {};
    this.body = body;
  }

  /** First message for a field, for showing under an input. */
  field(name: string): string | null {
    return this.errors[name]?.[0] ?? null;
  }
}

/** Sprint 4A: the daily plan. Missed tasks are moved forward (moved_from), never marked failed. */
/** recap and checklist only appear in the final seven days before the real exam (Sprint 14D). */
export type PlanTaskKind = 'lesson' | 'practice' | 'revise' | 'test' | 'recap' | 'checklist' | 'mock' | 'part_test';
export interface PlanTask {
  id: number;
  kind: PlanTaskKind;
  /** Null for a weekly test (it covers the week's chapters). */
  unit_id: number | null;
  subject: string;
  title: string;
  tracks: ('neet' | 'jee')[];
  minutes: number;
  level: number | null;
  status: 'planned' | 'done';
  moved_from: string | null;
  /** Why the task is here, e.g. "From your mini mock on 14 Dec". */
  reason?: string | null;
  /** Lesson tasks: the chapter's first approved lesson (null until experts approve one). */
  lesson_id?: number | null;
}
export interface PlanDay {
  date: string;
  tasks: PlanTask[];
  minutes: { planned: number; done: number };
  /** A kind note from Gargi (moved work, or everything done). */
  note: string | null;
  /** Today's one thing to focus on; also the morning tip's starting point. */
  focus: string | null;
  week: { date: string; planned: number; done: number }[];
  /** Sprint 12A: a lighter day (one short session; the rest moved). */
  light?: boolean;
  /** Sprint 12A: a warm word from Gargi when a day or week went down, or the student came back. */
  encouragement?: { id: number; kind: string; text: string; offer_light: boolean } | null;
  checked_in?: boolean;
}

/** Sprint 4B: lessons. Only expert-approved lessons, scenes and models reach the app. */
export interface LessonScene {
  index: number;
  narration: string;
  /** Sprint 24B: the Kannada narration, when written; the lesson can switch to it mid-scene. */
  narration_kn?: string | null;
  duration: number;
  /** The 3D scene (scene-engine format), or null: show the captions on a plain card. */
  doc:
    | ({ objects: { id: string; kind: string; optic?: string; focalLength?: number; objectDistance?: number }[] } & Record<string, unknown>)
    | null;
  checkpoint: string | null;
}
export interface LessonProgress {
  scene_index: number;
  completed: boolean;
  try_level: number;
  percent: number;
}
export interface Lesson {
  id: number;
  title: string;
  subject: string;
  unit_id: number | null;
  teacher: { name: string; label: string; tribute: string };
  minutes: number;
  scenes: LessonScene[];
  /** credit: Sprint 16D CC BY credit line, shown in the lesson. */
  models: { id: number; bytes: number; url: string; label: string | null; credit?: string | null }[];
  video: ({ provider: string } & Record<string, unknown>) | null;
  download: { bytes: number; version: number };
  /** Demo content: always labelled in the app. */
  sample: boolean;
  watermark: string | null;
  /** Sprint 18B: the topic's video set (concept, examiner, solve with me, tricks, traps, recap). */
  chunk?: string;
  chunk_label?: string;
  topic?: string | null;
  set?: { id: number; chunk: string; label: string; title: string; scenes: number }[];
}
export interface LessonSummary {
  id: number;
  title: string;
  minutes: number;
  scenes: number;
  download_bytes: number;
  has_video: boolean;
  sample: boolean;
  progress: LessonProgress;
  chunk?: string;
  chunk_label?: string;
  topic?: string | null;
}

/** Sprint 19C: the revision pack for a part of the syllabus. */
export interface RevisionPackView {
  title: string;
  unit_id: number;
  chapters: { id: number; title: string; cheat_sheet: boolean; notebook: number }[];
  notebook: number;
  most_asked: { name: string; asked: number; chapter: string; you: 'not_met' | 'practising' | 'strong' }[];
  pdf_url: string | null;
  test: { ready: boolean; last: { id: number; status: string; score: number | null; max: number | null } | null };
}

/** Sprint 19B: the chapter pack. */
export type MapState = 'new' | 'building' | 'good' | 'strong';
export interface ChapterPackView {
  chapter: { id: number; title: string; subject: string | null };
  cheat_sheet: {
    ready: boolean;
    pdf_url: string;
    sections: { topic: string; formulas?: string[]; asked?: string; tip?: string; trap?: string; saver?: string; past?: number }[];
  };
  map: { nodes: { id: number; label: string; state: MapState; answered: number }[]; links: { source: number; target: number; label: string }[]; weakest: number | null };
  past_papers: { total: number; years: { year: number; questions: number }[]; types: { name: string; asked: number; years: number[]; you: 'not_met' | 'practising' | 'strong' }[] };
  recaps: LessonSummary[];
  ncert: { lines_asked: number; ready: boolean };
  glossary: number;
  test: { last: { id: number; status: string; score: number | null; max: number | null } | null };
  /** Sprint 28D: the chapter booklet to read or print, in English and Kannada. */
  booklet_urls?: { en: string; kn: string };
}

/** Sprint 28D: a topic mind map; each branch can open a lesson part or a practice level. */
export interface MindMapView {
  center: string;
  branches: {
    key?: string;
    label: string;
    children: { label: string; note?: string | null; points?: string[] }[];
    link?: { kind: 'lesson' | 'practice' | 'topic'; chunk?: string; level?: number; topic_id?: number };
  }[];
}

/** Sprint 19D: an English–Kannada science word. */
export interface GlossaryEntry {
  id: number;
  term_en: string;
  term_kn: string | null;
  meaning_en: string;
  meaning_kn: string | null;
  example: string | null;
  chapter: string | null;
}

/** Sprint 19A: the topic pack. */
export type PackReadItem = 'notes' | 'formulas' | 'traps' | 'examiner' | 'tips';
export interface PackProgress {
  done: number;
  total: number;
}
export interface TopicPackView {
  topic: { id: number; title: string; unit_id: number; chapter: string };
  sample: boolean;
  videos: LessonSummary[];
  notes: { id: number; done: boolean; markdown: string; pdf_url: string } | null;
  formulas: { id: number; done: boolean; items: string[] } | null;
  traps: { id: number; done: boolean; items: { trap: string; why_students_fall?: string; how_to_avoid?: string }[] } | null;
  examiner: { id: number; done: boolean; card: { what_gets_asked: string[]; common_traps: string[]; time_savers: string[] } } | null;
  tips: { id: number; done: boolean; items: string[] } | null;
  flashcards: { id: number; count: number } | null;
  practice: { level: number; levels: { level: number; questions: number; beyond?: boolean }[] };
  test: { ready: boolean; last: { id: number; status: string; score: number | null; max: number | null } | null };
  progress: PackProgress;
  ladder: LevelLadderView;
  /** Sprint 28D */
  mind_map?: MindMapView | null;
  study_urls?: { en: string; kn: string } | null;
}

/** Sprint 19F: the depth ladder of a topic, with a score out of 10. */
export interface LevelLadderView {
  score: number;
  top: number;
  cleared: number;
  next: number | null;
  message: string;
  levels: { level: number; name: string; answered: number; right: number; cleared: boolean; beyond: boolean; state: 'cleared' | 'next' | 'trying' | 'ahead' }[];
}

/** Sprint 18D: the improvement promise — 5 days a week for 6 weeks; no rise means a free month and a mentor review. */
export interface PromiseStatus {
  weeks_needed: number;
  days_per_week: number;
  weeks_on_plan: number;
  this_week: number;
  eligible: boolean;
  claim: { id: number; review_status: 'pending' | 'done'; created_at: string } | null;
}

/** Sprint 18D: one thinking drill card. */
export interface DrillCard {
  kind: 'trap' | 'examiner';
  question_id: number;
  stem: string;
  topic: string | null;
  prompt: string;
  choices: { text: string; correct: boolean }[];
  explain: string;
  concept: string | null;
}

/** Sprint 18C: the AI teacher's kind check of a student's own explanation. */
export interface ExplainResult {
  verdict: 'got_it' | 'almost' | 'not_yet' | 'unchecked';
  got: string;
  missing: string | null;
  nudge: string;
  cheer: string;
}

/** Learn tab: every chapter with its starting-map state (never a score). */
export interface ChapterRow {
  unit_id: number;
  title: string;
  state: ChapterState;
  tracks: ('neet' | 'jee')[];
  lesson_id: number | null;
  lesson_done: boolean;
  mastery: MasteryState;
  /** Sprint 20E: the chapter's skill score out of 10 (null before any answers). */
  score10?: number | null;
}

/** Sprint 4C: a doubt to the subject's AI teacher. Every answer is AI; experts may add theirs. */
export interface Doubt {
  id: number;
  /** Where it was asked: inside a lesson (Ask Kanad) or in Ask Mayura (Sprint 7B). */
  source: 'lesson' | 'mayura';
  via: 'text' | 'voice' | 'photo';
  subject: string;
  /** The student attached a photo of the question; open it with doubtPhotoUrl. */
  photo: boolean;
  /** The question as the AI read it from the photo. */
  photo_text: string | null;
  lesson_id: number | null;
  scene_index: number | null;
  teacher: string;
  question: string;
  answer: string;
  ai: true;
  kind: 'study' | 'off_topic' | 'upset';
  /** Replay the scene with the student's numbers. */
  show: { object_distance_cm: number; object: string } | null;
  /** A subject expert is checking this answer. */
  checking: boolean;
  helpful: boolean | null;
  expert_answer: string | null;
  /** Sprint 20D: the student's own lecturer is named; experts are not. */
  answered_by?: { role: 'lecturer' | 'expert'; name: string | null } | null;
  with?: 'lecturer' | 'expert' | null;
  expert_at: string | null;
  asked_at: string | null;
}

/** Sprint 5: practice. Answers, hints and solutions never arrive before the student answers. */
export type Confidence = 'sure' | 'think' | 'guess';
export type AnswerType = 'single' | 'multiple' | 'match' | 'numerical' | 'integer';
/** Sprint 21A: JEE Advanced matching lists (List-I P–S, List-II 1–5). */
export interface MatchLists {
  left: { key: string; text: string }[];
  right: { key: string; text: string }[];
}
/** Sprint 21A: the partial-marking coach after a one-or-more answer (IIT's rule). */
export interface MarkingCoach {
  marks: number;
  best: number;
  missed: string[];
  extra: string[];
  line: string;
}
export type PracticeKind = 'practice' | 'revise' | 'mistakes' | 'recap_week' | 'ncert';
/** Sprint 24C: a question in Kannada (stem, options by label, passage). English is final. */
export interface QuestionTranslation {
  stem: string;
  options: Record<string, string>;
  passage: string | null;
}

export interface PracticeQuestion {
  id: number;
  stem: string;
  kn?: QuestionTranslation | null;
  answer_type: AnswerType;
  options: { label: string; text: string }[];
  level: number;
  /** The examiner's question type, e.g. "Find where the image forms". */
  kind: string | null;
  /** How many hints there are (two steps). */
  hints: number;
  estimated_seconds: number;
  /** Demo content: always labelled in the app. */
  demo: boolean;
  /** A mistake coming back from the notebook. */
  from_notebook: boolean;
  /** Sprint 17C: a stepping stone after a wrong answer, or the same idea again. */
  step?: 'easier' | 'back' | 'stretch' | null;
  /** Sprint 13: a figure sent with a contributor's question (signed link). */
  figure_url?: string | null;
  /** Sprint 18D: a model-free problem scene to watch before solving. */
  scene?: unknown;
  /** Sprint 21A: matching lists, and the passage (question stem) shared with other questions. */
  lists?: MatchLists | null;
  passage?: string | null;
}
export interface PracticeStep {
  question: PracticeQuestion;
  progress: { asked: number; total: number; level: number; max_level: number };
}
export interface PracticeResult {
  attempt_id: number;
  correct: boolean;
  skipped: boolean;
  /** Choice questions: the right labels. Number questions: the value and tolerance. */
  answer: string[] | { value: number; tolerance: number };
  options: { label: string; text: string; correct: boolean; chosen: boolean; why_not: string | null }[];
  solution: string[];
  concept: string | null;
  level: { from: number; to: number };
  /** Sprint 13: "Question by …" when the contributing teacher chose to be credited. */
  credit?: string | null;
  /** Sprint 19D: "Read in your NCERT" (page and lines; never the text). */
  ncert?: { label: string; book: string; page: number; lines: [number, number] } | null;
  /** Sprint 21A: lists for a matching question, and the partial-marking coach. */
  lists?: MatchLists | null;
  marking_coach?: MarkingCoach | null;
  /** Gargi's words. */
  cheer: string;
  notebook: { added: true; returns_on: string; ask_cause: boolean } | { status: 'right' | 'fixed' } | null;
}
export interface PracticeSummary {
  message: string;
  answered: number;
  right: number;
  level_start: number;
  level_best: number;
  types_met: number;
  to_fix: number;
  fixed: number;
  /** Sprint 16C: Gargi's cheer when the student has worked through nearly every question of the chapter. */
  cheer?: string | null;
}
/** Sprint 17B: the student's own skill picture. Never compared with other students. */
export type SkillFocus =
  | { kind: 'misses'; pattern: string; wrong: number; of: number }
  | { kind: 'unmet'; pattern: string }
  | { kind: 'climb'; level: number };
export interface SkillChapter {
  unit_id: number;
  chapter: string;
  subject: string;
  marks: number;
  score: number;
  /** Sprint 19F: the chapter score students see, out of 10. */
  score10?: number;
  change: number;
  answers: number;
  patterns_met: number;
  patterns: number;
  focus: SkillFocus | null;
  /** Sprint 17D: not practised for 21 days: offer a refresh session. */
  stale: boolean;
}
export interface SkillExam {
  exam: { id: number; code: string; name: string; max: number };
  readiness: number;
  readiness_change: number;
  chapters: SkillChapter[];
  predicted: { low: number; high: number; max: number; basis: 'readiness' | 'mocks'; mocks: number; ready: boolean };
  answered: number;
  goal?: {
    target: { id: number; name: string; category: string; closing_score: number; year: number };
    gap_low: number;
    gap_high: number;
    reached: boolean;
    best_chapters: { chapter: string; worth: number; focus: SkillFocus | null }[];
  };
}
/** Sprint 17D: the student's chosen daily goal and the forgiving streak. */
export interface Habit {
  goal: number;
  goals: number[];
  today: number;
  done_today: boolean;
  streak: number;
  forgiven: number;
  spare_day: boolean;
  week: { day: string; kept: boolean }[];
}
export interface SkillsOverview {
  exams: SkillExam[];
  targets: { id: number; exam_id: number; name: string; category: string; closing_score: number; year: number }[];
  target_id: number | null;
  /** Sprint 19E: repeaters can see last year's score beside this year's range. */
  repeater?: boolean;
  last?: { score: number; year: number | null } | null;
}
export interface PracticeState {
  session: {
    id: number;
    kind: PracticeKind;
    unit_id: number | null;
    chapter: string | null;
    status: 'active' | 'completed';
    level: number;
  };
  next: PracticeStep | null;
  summary: PracticeSummary | null;
}
export interface PracticeChapter {
  unit_id: number;
  subject: string;
  title: string;
  state: ChapterState;
  /** The level reached so far (null before the first sitting). */
  level: number | null;
  types_met: number;
  types_total: number;
  questions: number;
  mastery: MasteryState;
}
export interface PracticeOverview {
  mistakes: { due: number; open: number; fixed: number };
  chapters: PracticeChapter[];
  max_level: number;
  flashcards_due: number;
}
export type MistakeCause = 'concept' | 'formula' | 'calculation' | 'misread' | 'trap' | 'time' | 'guessed' | 'new';
export interface MistakeItem {
  id: number;
  question_id: number;
  stem: string;
  concept: string | null;
  chapter: string | null;
  cause: MistakeCause | null;
  sure_but_wrong: boolean;
  returns_on: string;
  due: boolean;
  right_in_a_row: number;
}
export interface Notebook {
  counts: { due: number; open: number; fixed: number; to_fix: number };
  groups: { cause: MistakeCause | 'untagged'; label: string; items: MistakeItem[] }[];
  fixed_recently: { id: number; stem: string; chapter: string | null }[];
  causes: { key: MistakeCause; label: string }[];
}
export interface Flashcard {
  item_id: number;
  card: number;
  front: string;
  back: string;
  box: number;
  chapter: string | null;
  demo: boolean;
}
export interface ExaminerCard {
  chapter: string;
  ready: boolean;
  what_gets_asked: string[];
  common_traps: string[];
  time_savers: string[];
  traps: { trap: string; why_students_fall: string; how_to_avoid: string }[];
  types: {
    name: string;
    description: string | null;
    in_past_papers: boolean;
    times_asked: number;
    met: boolean;
    /** Sprint 17C: the question-type map. */
    state?: 'to_meet' | 'met' | 'mastered';
  }[];
  demo: boolean;
}

/** Sprint 5D: an offline practice pack (kept encrypted on the phone). */
export type PackQuestion = Omit<PracticeQuestion, 'options'> &
  Pick<PracticeResult, 'answer' | 'options' | 'solution' | 'concept' | 'credit'> & { pattern_id: number | null; hint_texts: string[] };
export interface PracticePack {
  unit_id: number;
  chapter: string;
  version: string;
  level: number;
  rules: { session_size: number; revise_size: number; max_level: number; down_after_wrong: number };
  questions: PackQuestion[];
}
export interface OfflineAnswer {
  client_id: string;
  question_id: number;
  answer: string | string[] | number | null;
  skipped: boolean;
  confidence: Confidence | null;
  hints_used: number;
  seconds: number;
  cause?: MistakeCause | null;
}
export interface OfflineSitting {
  unit_id: number;
  plan_task_id?: number | null;
  finished: boolean;
  answers: OfflineAnswer[];
}

/** Sprint 5E: "Report a problem". */
export type ReportKind = 'question' | 'scene' | 'flashcard' | 'examiner' | 'model';
export type ReportReason = 'wrong_answer' | 'unclear' | 'typo' | 'model_wrong' | 'other';
export interface MyReport {
  id: number;
  kind: ReportKind | null;
  what: string;
  reason: ReportReason;
  status: 'open' | 'fixed' | 'dismissed';
  reported_at: string | null;
  resolved_at: string | null;
  /** Fixed since the student last looked: show the thank-you. */
  new: boolean;
  /** Sprint 13D: students who have answered the fixed question since the fix. */
  reached?: number | null;
}
/** Sprint 13D: what the student saw when reporting a 3D scene or model. */
export interface ReportView {
  camera: number[];
  target: number[];
  t: number;
}
export interface PackChanges {
  version: string;
  replace: PackQuestion[];
  remove: number[];
  add: PackQuestion[];
}

/** Sprint 6: tests and mocks in the real exam pattern. Answers never arrive before submitting. */
export type TestKind = 'chapter' | 'topic' | 'part' | 'weekly' | 'mini_mock' | 'mock' | 'talent';
export interface TestQuestion {
  id: number;
  position: number;
  stem: string;
  answer_type: AnswerType;
  options: { label: string; text: string }[];
  demo: boolean;
  lists?: MatchLists | null;
  passage?: { id: number; body: string } | null;
  /** Sprint 24C: bilingual as NTA prints it (NEET, JEE Main); null for JEE Advanced or when not written. */
  kn?: QuestionTranslation | null;
}
export interface TestResponseState {
  question_id: number;
  answer: string | string[] | number | null;
  marked: boolean;
  visited: boolean;
  seconds: number;
}
export interface TestPaper {
  id: number;
  kind: TestKind;
  title: string;
  status: 'in_progress' | 'submitted';
  exam: string | null;
  minutes: number;
  marking: { right: number; wrong: number; blank: number; partial?: string | null };
  started_at: string;
  deadline_at: string;
  seconds_left: number;
  sections: {
    label: string;
    subject: string;
    questions: TestQuestion[];
    /** Sprint 21A: the section's own marking rule and instructions (JEE Advanced). */
    marking?: { right: number; wrong: number; blank: number; partial?: string | null } | null;
    instructions?: string | null;
  }[];
  responses: TestResponseState[];
}
export interface TestCount {
  right: number;
  wrong: number;
  blank: number;
  /** Sprint 21A: answers that earned partial marks. */
  partial?: number;
  marks: number;
  max: number;
  seconds: number;
}
export interface TestAnalysis {
  totals: TestCount & { questions: number; accuracy: number; score: number; max_score: number };
  marks_lost_to_wrong: number;
  /** Sprint 21A: marks by answer format, and the one-or-more risk report. */
  formats?: (TestCount & { format: string })[];
  risk?: { questions: number; full: number; over_ticked: number; marks_lost: number; under_ticked: number; marks_left: number; tip: string } | null;
  subjects: (TestCount & { subject: string })[];
  chapters: (TestCount & { unit_id: number; title: string | null; questions: number })[];
  types: (TestCount & { type: string })[];
  to_fix: (TestCount & { unit_id: number; title: string | null; questions: number })[];
  time_sinks: { position: number; seconds: number; correct: boolean | null }[];
  easy_missed: { position: number; level: number }[];
  trend: { id: number; score: number; max: number; date: string | null }[];
  change: number | null;
  guessing: boolean;
  late: boolean;
  /** Sprint 14B: a paper (OMR) test, and the bubbling slips the student confirmed. */
  mode?: 'screen' | 'omr';
  slips?: { two_marks: number; faint: number } | null;
  /** Sprint 14C: exam technique for mocks, and whether this was Mayura Exam Day. */
  readiness?: Readiness | null;
  exam_day?: boolean;
  /** Sprint 21B: after JEE Advanced Paper 1, Paper 2 after a break. */
  next_paper?: { paper: number; kind: TestKind; exam_id: number; line: string } | null;
  /** Sprint 6C: chapters added to the plan from this test. */
  planned?: { unit_id: number; title: string; day: string }[];
}
export interface TestReviewItem {
  position: number;
  question_id: number;
  stem: string;
  answer_type: AnswerType;
  kind: string | null;
  level: number;
  yours: string | string[] | number | null;
  correct: boolean | null;
  partial?: boolean;
  marks: number;
  seconds: number;
  answer: string[] | { value: number; tolerance: number };
  options: { label: string; text: string; correct: boolean; chosen: boolean; why_not: string | null }[];
  solution: string[];
  concept: string | null;
  lists?: MatchLists | null;
  marking_coach?: MarkingCoach | null;
}
export interface TestHub {
  exams: {
    id: number;
    code: string;
    name: string;
    kinds: { kind: TestKind; paper?: number | null; title?: string; minutes?: number; questions?: number; ready: boolean; reason: string | null }[];
  }[];
  in_progress: { id: number; kind: TestKind; title: string; seconds_left: number }[];
  history: { id: number; kind: TestKind; title: string; score: number; max: number; date: string | null; change: number | null }[];
}

/** Sprint 14C: Mayura Exam Day. */
/** Sprint 15C: the student's pilot: the open check and short feedback. */
export interface PilotState {
  pilot: { id: number; name: string; demo: boolean } | null;
  check?: {
    kind: 'baseline' | 'endline';
    title: string;
    minutes: number;
    questions: number;
    state: 'due' | 'in_progress' | 'done';
    attempt_id: number | null;
    closes_on: string;
  } | null;
  feedback?: { questions: Record<string, string> } | null;
  parent_link?: string | null;
}

/** Sprint 15A: one problem report from the app; never holds names, numbers or answers. */
export interface ClientReport {
  kind: 'error' | 'crash' | 'slow' | 'sync';
  message?: string;
  stack?: string;
  screen?: string;
  ms?: number;
}

/** Sprint 14D: countdown to the real exam and the HQ-approved exam-day checklist. */
export interface ExamChecklistItem {
  id: string;
  text: string;
  ticked: boolean;
}
/** Sprint 22A: certificates for college admission, from a few answers. Only statuses are stored. */
export type CertificateStatus = 'not_started' | 'applied' | 'ready' | 'not_needed';
export interface CertificateItem {
  key: string;
  name: string;
  why: string;
  office: string;
  form: string | null;
  usual_days: number;
  for: string[];
  link: string | null;
  after_results: boolean;
  status: CertificateStatus;
  applied_on: string | null;
}
export interface CertificateQuestion {
  key: string;
  label: string;
  options: { value: string; label: string }[];
}
export interface CertificatesState {
  answered: boolean;
  answers: Record<string, string>;
  questions: CertificateQuestion[];
  counsellings: ('kea' | 'mcc' | 'josaa')[];
  phase: 'early' | 'steady' | 'final' | 'after';
  phase_line: string;
  items: CertificateItem[];
  ready: number;
  total: number;
  next: string | null;
  carry: string[];
  parent: boolean;
}

/** Sprint 22B: counselling guides (KEA, MCC, JoSAA, CSAB), the calendar and the choice-filling practice. */
export type GuideKey = 'kea' | 'mcc' | 'josaa' | 'csab';
export interface GuideDate {
  id: number;
  starts_on: string;
  ends_on: string | null;
  note: string | null;
  source_url: string | null;
  this_year: boolean;
  label: string | null;
  verified: boolean;
  caution: string | null;
}
export interface GuideSummary {
  key: GuideKey;
  name: string;
  short: string;
  who: string;
  link: string;
}
export interface CalendarEntry extends GuideDate {
  guide: GuideKey;
  guide_short: string;
  step: string;
  title: string;
}
export interface ChoiceHistory {
  tries: number;
  best: boolean;
  last: string | null;
}
export interface GuidesState {
  mine: GuideKey[];
  guides: GuideSummary[];
  calendar: CalendarEntry[];
  practice: ChoiceHistory;
}
export interface GuideDecision {
  key: string;
  title: string;
  means: string;
  when: string;
}
export interface GuideScenario {
  id: string;
  q: string;
  answer: string;
  why: string;
  options: { key: string; title: string }[];
}
export interface GuideDetail extends GuideSummary {
  check: string;
  not_announced: string;
  steps: { key: string; title: string; what: string; docs: string | null; date: GuideDate | null }[];
  decisions: GuideDecision[];
  scenarios: GuideScenario[];
}
export interface ChoiceCollege {
  id: string;
  name: string;
  type: string;
  fee: string;
  km: string;
  wish: string;
  want: number;
}
export interface ChoiceRound {
  title: string;
  lead: string;
  rank: number;
  budget: number;
  colleges: ChoiceCollege[];
  history: ChoiceHistory;
}
export interface ChoiceResult {
  result: 'best' | 'lower' | 'unaffordable' | 'none';
  got: { id: string; name: string } | null;
  better: { id: string; name: string } | null;
  message: string;
  out_of_reach: string | null;
  closing: Record<string, string>;
  history: ChoiceHistory;
}

/** Sprint 22C: after results and the college predictor. */
export type PredictBand = 'safe' | 'likely' | 'reach';
export interface PredictRow {
  institute: string;
  course: string;
  quota: string;
  category: string;
  gender: string;
  closing_rank: number;
  round: number;
  band: PredictBand;
  demo: boolean;
}
export interface PredictResult {
  counselling: 'kea' | 'mcc' | 'josaa';
  year: number | null;
  rank?: number;
  category?: string;
  gender?: string;
  counts: Record<PredictBand, number>;
  rows: PredictRow[];
  demo: boolean;
  note?: string;
  categories: string[];
  bands: Record<PredictBand, string>;
}
export interface ExamResult {
  marks: number | null;
  rank: number | null;
  estimate: boolean;
  from?: string;
  year?: number;
}
export interface ResultsState {
  exams: {
    exam: 'neet' | 'jee-main' | 'jee-advanced';
    name: string;
    max: number;
    result: ExamResult | null;
    counsellings: string[];
    predict: { counselling: 'kea' | 'mcc' | 'josaa'; counts: Record<PredictBand, number>; year: number | null; category: string | null }[];
  }[];
  this_week: CalendarEntry[];
  paths: Record<string, string[]>;
  calm: string;
  default_category: Record<string, string>;
}

/** Sprint 22D: the scholarship finder. */
export interface ScholarshipItem {
  id: number;
  name: string;
  provider: string;
  link: string;
  who: string;
  amount: string | null;
  documents: string | null;
  check: string | null;
  match: 'fits' | 'check';
  deadline: string | null;
  verified: boolean;
  status: 'applied' | 'not_for_me' | null;
}
export interface ScholarshipsState {
  answered: boolean;
  fits: ScholarshipItem[];
  check: ScholarshipItem[];
  note: string;
}

/** Sprint 22E: the free talent search. */
export interface TalentSearchItem {
  id: number;
  title: string;
  exam: string | null;
  state: 'upcoming' | 'open' | 'in_progress' | 'done' | 'awarded' | 'closed';
  opens_at: string;
  closes_at: string;
  minutes: number;
  seats: number;
  sponsor: string | null;
  test_id: number | null;
  result: { score: number; max: number; percent: number } | null;
  award_days: number;
  rules: string;
}

/** Sprint 23A: the lecturer's question of the day and the student's WhatsApp choices. */
export interface QotdItem {
  id: number;
  batch: string | null;
  reveal_at: string;
  question: PracticeQuestion;
  answered: boolean;
  your_answer: string | string[] | number | null;
  correct: boolean | null;
  revealed: boolean;
  reveal: {
    key: string;
    options: { label: string; text: string; correct: boolean; why: string | null }[];
    solution: string | null;
    split: { answered: number; right: number; choices: Record<string, number> };
  } | null;
}
export interface WhatsappChoices {
  whatsapp_ok: boolean;
  whatsapp_practice: boolean;
  whatsapp_hour: number;
  practice_available: boolean;
  daily: number;
}

/** Sprint 23B: sessions by the college's own staff. */
export interface CollegeSessionItem {
  id: number;
  kind: 'common' | 'one_on_one' | 'live_doubts';
  title: string;
  batch: string | null;
  lecturer: string | null;
  starts_at: string;
  minutes: number;
  place: string | null;
  link: string | null;
  has_link: boolean;
  status: string;
  past: boolean;
  focus: string[];
  doubts: { id: number; text: string; answer: string | null; answered_at: string | null }[];
}

/** Sprint 23C: your batch this week — the batch challenge, effort shout-outs and badges. */
export interface BadgeItem {
  key: string;
  name: string;
  why: string;
  earned_at: string | null;
  new: boolean;
}
export interface BatchWeek {
  batch: { id: number; name: string } | null;
  challenge: {
    goal: number;
    week_of: string;
    batches: { id: number; name: string; students: number; per_student: number; percent: number }[];
    ahead: string | null;
    yours: number;
  } | null;
  shoutouts: { effort: { name: string; solved: number }[]; fastest: { name: string; seconds: number } | null; week_of: string } | null;
  mine: { solved: number; right: number; median_seconds: number | null };
  shoutout_ok: boolean;
  badges: BadgeItem[];
}

/** Sprint 23E: alumni mentors from the same districts. */
export interface AlumniItem {
  id: number;
  name: string;
  district: string;
  same_district: boolean;
  now_studying: string;
  exam: string;
  exam_year: number;
  languages: string[];
  story: string | null;
  has_room: boolean;
  request: 'pending' | 'accepted' | 'declined' | 'cancelled' | null;
}
export interface AlumniState {
  district: string | null;
  mentor: { name: string; alumni: boolean } | null;
  alumni: AlumniItem[];
  pending: boolean;
}

export interface ExamChecklist {
  exam: { code: string; name: string } | null;
  /** Null until HQ approves this year's date. */
  date?: string | null;
  days_left?: number | null;
  final_week?: boolean;
  reporting?: string | null;
  source?: string | null;
  approved_at?: string | null;
  groups?: { group: 'before' | 'documents' | 'wear' | 'carry' | 'leave' | 'timing'; items: ExamChecklistItem[] }[];
}

/** Sprint 20C: solve-with-me board videos. */
export interface SolveVideo {
  title: string;
  teacher: string;
  scenes: { title: string; narration: string; doc: unknown }[];
  ai_note: boolean;
}
export interface PastQuestionRow {
  id: number;
  exam: string;
  year: number;
  session: string | null;
  number: number;
  topic: string;
  stem: string;
  options: string[];
  answer: string | null;
  video: boolean;
}

/** Sprint 20B: exam-day rehearsals and the student's first-10-minutes plan. */
export interface FirstTenPlan {
  order: string[];
  skip_minutes: number;
  easy_scan: boolean;
  shift: 'morning' | 'afternoon' | null;
}
export interface RehearsalDebrief {
  score: number;
  max: number;
  change: number | null;
  sections: { subject: string; marks: number; max: number; minutes: number | null }[];
  wrong_marks: number;
  blank: number;
  over_skip: number | null;
  skip_minutes: number;
  followed_plan: 'yes' | 'partly' | 'no';
  fixes: string[];
  focus: string;
  cheer: string;
}
export interface Rehearsal {
  id: number;
  number: number;
  title: string;
  date: string;
  state: 'upcoming' | 'today' | 'missed' | 'in_progress' | 'debrief' | 'done';
  attempt: { id: number; status: 'in_progress' | 'submitted'; mode: 'screen' | 'paper'; score: number | null; max: number | null } | null;
  debrief: RehearsalDebrief | null;
}
export interface RehearsalsState {
  exam: { id: number; code: string; name: string; date: string; days_left: number } | null;
  message?: string;
  mode?: 'paper' | 'screen';
  times?: { exam_time: string; reporting: string | null; shift: string | null; shifts: string[]; minutes: number };
  day_plan?: { time: string; text: string }[];
  rehearsals: Rehearsal[];
  plan: FirstTenPlan;
  checklist_pdf: string;
}

export interface ExamDay {
  id: number;
  title: string;
  exam: string;
  state: 'upcoming' | 'soon' | 'open' | 'running' | 'over' | 'cancelled';
  starts_at: string;
  join_until: string;
  ends_at: string;
  minutes: number;
  attempt: { id: number; status: 'in_progress' | 'submitted'; mode: 'screen' | 'omr' } | null;
}
export interface Readiness {
  accuracy_early: number | null;
  accuracy_late: number | null;
  marked_blank: number;
  blank: number;
  time: { subject: string; minutes: number; share: number; question_share: number; accuracy: number | null }[];
  fixes: string[];
  well: string | null;
}

/** Sprint 14B: a paper test with an MVA answer sheet read from a photo. */
export interface PaperConfirmRow {
  position: number;
  answer_type: AnswerType;
  read: string | string[] | null;
  marked: string[];
  doubt: 'two_marks' | 'faint' | 'type_number' | null;
}
export interface PaperStatus {
  id: number;
  title: string;
  status: 'in_progress' | 'submitted';
  minutes: number;
  marking: { right: number; wrong: number; blank: number };
  questions: number;
  sheet: { code: number; status: 'printed' | 'read' | 'done' } | null;
  paper_url: string;
  sheet_url: string;
  read: PaperConfirmRow[] | null;
}

/** Sprint 7A: a morning or night tip from Gargi, built from the student's own plan, traps and mistakes. */
export interface Tip {
  id: number;
  day: string;
  slot: 'morning' | 'night';
  title: string;
  lines: string[];
  data: { task_id?: number | null; unit_id?: number | null; mistake_id?: number; recap_lesson_id?: number; traps_lesson_id?: number } | null;
  read: boolean;
  at: string | null;
}

/** Sprint 7C: the student's access — free trial, paid plan or code. */
export interface Access {
  /** open: payments not live yet, everything is free. */
  state: 'open' | 'trial' | 'active' | 'past_due' | 'ended';
  until: string | null;
  days_left: number;
  source: 'trial' | 'payment' | 'code' | 'seat' | 'referral' | 'sponsor' | null;
  package: string | null;
  renews: boolean;
  payments_open: boolean;
  trial_days: number;
}

/** Something a student can buy. Prices are whole rupees including GST. */
export interface Plan {
  id: number;
  slug: string;
  name: string;
  summary: string | null;
  exams: ('neet' | 'jee')[];
  billing: 'monthly' | 'one_time';
  months: number;
  price: number;
  was: number | null;
  per_month: number;
  /** Sprint 11D: what the NEET + JEE bundle saves against buying both courses. */
  saves?: number | null;
}

/** Sprint 9B: sharing study days with the partner (school, teacher…) whose code the student used. */
export interface PartnerShare {
  partner: string;
  status: 'off' | 'on' | 'waiting_parent' | 'parent_declined';
  needs_parent: boolean;
}

/** Sprint 10A: a class at the student's college: an invitation, or a class they are in. */
export interface CollegeClass {
  id: number;
  status: 'invited' | 'waiting_parent' | 'active' | 'parent_declined';
  batch: string;
  college: string;
  lecturers: { name: string; subject: string | null }[];
  sees: string[];
  never: string;
  needs_parent: boolean;
}

/** Sprint 12: wellbeing (private to the student), Saathi and counselling. */
export interface Helpline {
  name: string;
  number: string;
  alt: string | null;
  about: string;
}
export type WellbeingTool = 'breathing' | 'grounding' | 'worry_box' | 'wind_down' | 'exam_calm';
export interface WellbeingSummary {
  today: { mood: number; energy: number; sleep: number | null; note: string | null } | null;
  days: { date: string; mood: number | null; energy: number | null }[];
  pattern: string | null;
  light_today: boolean;
  helplines: Helpline[];
  tools: WellbeingTool[];
  shared: boolean;
  saathi?: boolean;
  callback?: { status: string; in_hours: boolean } | null;
  encouragement?: { id: number; kind: string; text: string; offer_light: boolean } | null;
  policy_url?: string;
}
export interface SaathiMessage {
  id: number;
  role: 'student' | 'saathi';
  text: string;
  tool: WellbeingTool | null;
  risk: 'none' | 'concern' | 'crisis';
}
export interface CounsellingSession {
  id: number;
  starts_at: string;
  when: string;
  mode: 'phone' | 'video' | 'chat';
  status: string;
  counsellor: string;
  video_url: string | null;
  chat_open: boolean;
}
export interface Counselling {
  allowance: { per_month: number; left: number };
  upcoming: CounsellingSession[];
  past: CounsellingSession[];
  modes: Record<string, string>;
  slots: { starts_at: string; counsellor_id: number; name: string; languages: string[] }[];
  in_hours: boolean;
  hours: [string, string];
}

/** Sprint 11E: who sponsors the student's plan, and the optional thank-you card. */
export interface SponsorThanks {
  sponsor: { name: string; college: string | null; sent: string | null } | null;
  cards: Record<string, string>;
}

/** Sprint 10D: study groups. */
export interface GroupList {
  mine: { id: number; kind: 'college' | 'open' | 'friends'; name: string; members: number; studying: number; cheering: number }[];
  open: { id: number; name: string; members: number; max: number; full: boolean }[];
  presets: Record<string, string>;
  cheers: Record<string, string>;
  reasons: Record<string, string>;
}
export interface GroupChallengeSummary {
  pct: number | null;
  last_pct: number | null;
  people: number;
  my_answered: number;
  size: number;
}
export interface GroupDetail {
  group: {
    id: number;
    kind: 'college' | 'open' | 'friends';
    name: string;
    code: string | null;
    owner: boolean;
    chat: boolean;
    me: string;
    studying_now: boolean;
  };
  members: { id: number; name: string; me: boolean; studying: boolean }[];
  /** How many members cheered for this student this week. */
  cheering: number;
  /** Members whose days went quiet, to cheer on (never shown to them as "quiet"). */
  cheer_for: { id: number; name: string }[];
  goal: { kind: 'questions' | 'minutes'; target: number; done: number };
  challenge: GroupChallengeSummary | null;
  posts: {
    id: number;
    kind: 'preset' | 'share' | 'chat';
    by: string;
    mine: boolean;
    author_id: number;
    text: string;
    question: { id: number; stem: string; options: { label: string; text: string }[] } | null;
    card: { front: string; back: string } | null;
    cheers: number;
    cheered: boolean;
    at: string;
  }[];
}
export interface GroupChallenge {
  level: number;
  questions: { id: number; stem: string; answer_type: string; options: { label: string; text: string }[]; answered: boolean }[];
  summary: GroupChallengeSummary;
}

/** Sprint 10C: the student's mentor and what they sent. */
export interface MentorMessage {
  id: number;
  kind: 'cheer' | 'note' | 'goal';
  text: string;
  at: string;
  goal?: {
    metric: string;
    label: string;
    target: number;
    mentor_target: number;
    status: 'proposed' | 'accepted' | 'changed';
    done: number | null;
  };
}
export interface MentorInbox {
  mentor: { name: string; from: string } | null;
  messages: MentorMessage[];
  can_request: boolean;
  requested: boolean;
  sees: string[];
  never: string;
}

/** Sprint 10B: a test the student's lecturer set, open in a time window. */
export interface ClassTest {
  id: number;
  title: string;
  batch: string;
  /** Sprint 14A: lab tests wait for the lecturer's Start. */
  state: 'upcoming' | 'open' | 'closed' | 'waiting';
  mode?: 'window' | 'lab' | 'paper';
  minutes?: number | null;
  joined?: number | null;
  opens_at: string;
  closes_at: string;
  attempt_id: number | null;
  done: boolean;
}

/** Sprint 8A: the student's invite code. Rewards come after the friend pays and the refund window passes. */
export interface Invite {
  on: boolean;
  code: string;
  friend_days: number;
  mode: 'days' | 'cashback' | 'both';
  referrer_days: number;
  cashback_inr: number;
  hold_days: number;
  joined: number;
  paid: number;
  days_earned: number;
  cashback_earned: number;
  cashback_waiting: number;
  used_code: boolean;
}

export interface Invoice {
  id: number;
  number: string;
  kind: 'invoice' | 'credit_note';
  description: string;
  total: number;
  issued_at: string;
}

export function createApiClient(
  baseUrl: string,
  fetchImpl: typeof fetch = fetch,
  getToken: () => string | null = () => null,
  /** Called for every failed request, e.g. to open the plans screen on 402 plan_needed. */
  onError?: (e: ApiError) => void,
  /** Sprint 24A: the app's language, so server-made text (tips, messages) comes back in it. */
  getLanguage: () => string = () => 'en',
) {
  const root = `${baseUrl.replace(/\/+$/, '')}/api/v1`;

  async function call<T>(
    method: 'GET' | 'POST' | 'PUT' | 'DELETE',
    path: string,
    body?: unknown,
    extraHeaders: Record<string, string> = {},
  ): Promise<T> {
    const token = getToken();
    const form = typeof FormData !== 'undefined' && body instanceof FormData;
    const res = await fetchImpl(`${root}${path}`, {
      method,
      headers: {
        Accept: 'application/json',
        ...(body !== undefined && !form ? { 'Content-Type': 'application/json' } : {}),
        ...(token ? { Authorization: `Bearer ${token}` } : {}),
        'Accept-Language': getLanguage(),
        ...extraHeaders,
      },
      body: body === undefined ? undefined : form ? (body as FormData) : JSON.stringify(body),
    });
    const json = (await res.json().catch(() => ({}))) as Record<string, unknown>;
    if (!res.ok && !(path === '/health' && res.status === 503)) {
      const error = new ApiError(res.status, json);
      onError?.(error);
      throw error;
    }
    return json as T;
  }

  return {
    health: () => call<HealthResponse>('GET', '/health'),
    /** Sprint 26A: public keys for the human check (web) and the genuine-app check (Android). */
    securityConfig: () => call<SecurityConfig>('GET', '/auth/security-config'),
    /** proof: a Turnstile token on the web, a Play Integrity token on Android (Sprint 26A). */
    requestOtp: (phone: string, device: DeviceInfo, channel?: Channel, proof: SignInProof = {}) =>
      call<OtpChallenge>(
        'POST',
        '/auth/otp',
        { phone, device, channel, ...(proof.botToken ? { bot_token: proof.botToken } : {}) },
        proof.integrityToken ? { 'X-Integrity-Token': proof.integrityToken } : {},
      ),
    resendOtp: (challengeId: number, device: DeviceInfo, channel?: Channel) =>
      call<OtpChallenge>('POST', `/auth/otp/${challengeId}/resend`, {
        device,
        channel,
      }),
    /** A 409 ApiError with code "device_switch_needed" means: ask, then call again with switchDevice. */
    verifyOtp: (challengeId: number, code: string, device: DeviceInfo, switchDevice = false, sharedPin?: string) =>
      call<SignInResult>('POST', '/auth/verify', {
        challenge_id: challengeId,
        code,
        device,
        switch_device: switchDevice,
        ...(sharedPin ? { shared: true, pin: sharedPin } : {}),
      }),
    // Sprint 23F: shared tablets and college lab computers.
    sharedMembers: (device: DeviceInfo) => call<{ members: SharedMember[] }>('POST', '/auth/shared/members', { device }),
    sharedSwitch: (device: DeviceInfo, memberId: number, pin: string) =>
      call<{ token: string; student: StudentProfile; mode: DeviceMode }>('POST', '/auth/shared/switch', { device, member_id: memberId, pin }),
    sharedLeave: () => call<{ ok: boolean }>('POST', '/auth/shared/leave'),
    labCheck: (labCode: string) => call<{ college: string }>('POST', '/auth/lab/check', { lab_code: labCode }),
    labSignIn: (labCode: string, phone: string, pin: string, device: DeviceInfo) =>
      call<{ token: string; student: StudentProfile; mode: DeviceMode; college: string; expires_in: number }>('POST', '/auth/lab/sign-in', {
        lab_code: labCode,
        phone,
        pin,
        device,
      }),
    labState: () => call<LabState>('GET', '/lab'),
    /** Sprint 24B: every approved glossary word, for tap-to-see Kannada meanings. */
    glossaryTerms: () => call<{ terms: GlossaryWord[] }>('GET', '/glossary/terms'),
    setLabPin: (partnerId: number, pin: string) => call<LabState>('PUT', '/lab/pin', { partner_id: partnerId, pin }),
    me: () =>
      call<{
        student: StudentProfile;
        switches_left: number;
        device: { id: number; kind: string; model: string | null } | null;
        mode?: DeviceMode;
      }>('GET', '/me'),
    logout: () => call<{ ok: true }>('POST', '/auth/logout'),
    accountData: () => call<AccountData>('GET', '/account/data'),
    /** Sprint 24D: languages students can choose, and HQ's app words for one (flat "key → text"). */
    languages: () => call<{ languages: { code: string; name: string }[] }>('GET', '/languages'),
    languageStrings: (code: string) => call<{ language: string; strings: Record<string, string> }>('GET', `/languages/${code}`),
    setLanguage: (language: string) => call<{ language: string }>('PUT', '/me/language', { language }),
    notice: () => call<PrivacyNotice>('GET', '/consent/notice'),
    consent: (name: string, birthYear: number, birthMonth: number, noticeVersion: string) =>
      call<{ student: StudentProfile }>('POST', '/consent', {
        name,
        birth_year: birthYear,
        birth_month: birthMonth,
        notice_version: noticeVersion,
        accept: true,
      }),
    requestParentConsent: (parentPhone: string, relation: 'mother' | 'father' | 'guardian', channel?: Channel) =>
      call<{
        status: string;
        sent_to: string;
        method: string;
        expires_at: string;
      }>('POST', '/consent/parent', {
        parent_phone: parentPhone,
        relation,
        channel,
      }),
    consentStatus: () =>
      call<{
        student: StudentProfile;
        parent: {
          status: string;
          sent_to: string | null;
          relation: string | null;
        } | null;
      }>('GET', '/consent'),
    withdrawConsent: () => call<{ ok: true }>('POST', '/consent/withdraw', { confirm: true }),
    onboarding: () =>
      call<{
        checks: { id: number; track: 'neet' | 'jee'; status: 'in_progress' | 'completed' }[];
        profile: OnboardingProfile | null;
        options: {
          exam_choice: Record<ExamChoice, string>;
          class_level: Record<string, string>;
          exam_year: number[];
          daily_minutes: number[];
          defaults: Record<string, string>;
        };
      }>('GET', '/onboarding'),
    saveOnboarding: (profile: OnboardingProfile) => call<{ student: StudentProfile }>('POST', '/onboarding', profile),
    /** Starts or resumes the check; a 409 ApiError with code "diagnostic_not_ready" means: let the student start learning. */
    startDiagnostic: (track: 'neet' | 'jee') =>
      call<{ diagnostic: DiagnosticSummary; next: DiagnosticStep | null }>('POST', '/diagnostics', { track }),
    nextQuestion: (id: number) => call<{ diagnostic: DiagnosticSummary; next: DiagnosticStep | null }>('GET', `/diagnostics/${id}/next`),
    answer: (id: number, questionId: number, answer: string | string[] | number | null, seconds: number, skipped = false) =>
      call<{
        done: boolean;
        next: DiagnosticStep | null;
        diagnostic: DiagnosticSummary;
      }>('POST', `/diagnostics/${id}/answers`, {
        question_id: questionId,
        answer,
        seconds,
        skipped,
      }),
    startingMap: (id: number) => call<{ map: StartingMap; student: StudentProfile }>('GET', `/diagnostics/${id}/map`),
    planToday: () => call<PlanDay>('GET', '/plan/today'),
    ask: (lessonId: number, sceneIndex: number, question: string) =>
      call<{ doubt: Doubt }>('POST', `/lessons/${lessonId}/ask`, { scene_index: sceneIndex, question }),
    doubts: (lessonId?: number) => call<{ doubts: Doubt[] }>('GET', `/doubts${lessonId ? `?lesson=${lessonId}` : ''}`),
    /** Sprint 8E: deletes the account for good (type DELETE). Sign out on this phone afterwards. */
    deleteAccount: (confirm: string) => call<{ deleted: true }>('POST', '/account/delete', { confirm }),
    /** Sprint 7D: what the parent gets on WhatsApp, and the student's choice to share test marks. */
    parentShare: () => call<{ linked: boolean; parent: string | null; phone: string | null; share_marks: boolean }>('GET', '/parent'),
    setShareMarks: (on: boolean) =>
      call<{ linked: boolean; parent: string | null; phone: string | null; share_marks: boolean }>('POST', '/parent/share-marks', {
        share_marks: on,
      }),
    /** Sprint 7C: plans, payments, invoices and codes. */
    billing: () => call<{ access: Access }>('GET', '/billing'),
    plans: () => call<{ packages: Plan[]; states: string[]; state: string | null; access: Access }>('GET', '/billing/packages'),
    /** back: where the checkout page returns (mayura:// in the app, the web app's address on the web). */
    checkout: (packageId: number, state: string, back: string) =>
      call<{ payment_id: number; url: string }>('POST', '/billing/checkout', { package_id: packageId, state, back }),
    paymentStatus: (id: number) =>
      call<{ status: 'created' | 'paid' | 'failed' | 'refunded'; invoice: Invoice | null; access: Access }>(
        'GET',
        `/billing/payments/${id}`,
      ),
    invoices: () => call<{ invoices: Invoice[] }>('GET', '/billing/invoices'),
    invoiceLink: (id: number) => call<{ url: string }>('GET', `/billing/invoices/${id}/link`),
    /** An access code (MVA-XXXX-XXXX) or a friend's or partner's invite code. */
    redeem: (code: string, college_id?: string) =>
      call<{
        redeemed?: { days: number; package: string; until: string };
        invited?: { days: number; from: string; until: string | null };
        batch?: CollegeClass;
        group?: { id: number; name: string };
        college?: { college: string; status: 'pending' | 'confirmed' | 'removed'; covered: boolean };
        access: Access;
      }>('POST', '/billing/redeem', { code, college_id }),
    /** Sprint 8A: the student's invite code and what it has earned. */
    invite: () => call<{ invite: Invite }>('GET', '/billing/invite'),
    partnerShare: () => call<{ share: PartnerShare | null }>('GET', '/partner-share'),
    classes: () => call<{ classes: CollegeClass[] }>('GET', '/college'),
    classTests: () => call<{ tests: ClassTest[] }>('GET', '/college/tests'),
    mentor: () => call<MentorInbox>('GET', '/college/mentor'),
    requestMentor: () => call<MentorInbox>('POST', '/college/mentor/request'),
    sponsor: () => call<SponsorThanks>('GET', '/college/sponsor'),
    wellbeing: () => call<WellbeingSummary>('GET', '/wellbeing'),
    checkin: (d: { mood: number; energy: number; sleep?: number | null; note?: string }) =>
      call<WellbeingSummary & { reply: string; offer_light: boolean; crisis: boolean }>('POST', '/wellbeing/checkin', d),
    lighten: () => call<PlanDay>('POST', '/wellbeing/light'),
    shareCheckins: (on: boolean) => call<{ shared: boolean }>('POST', '/wellbeing/share', { on }),
    callback: (urgent: boolean) =>
      call<{ callback: { status: string; in_hours: boolean } | null; helplines: Helpline[] }>('POST', '/wellbeing/callback', { urgent }),
    encouragementSeen: (id: number) => call<{ ok: boolean }>('POST', `/wellbeing/encouragements/${id}/seen`),
    saathiHistory: () => call<{ messages: SaathiMessage[]; helplines: Helpline[] }>('GET', '/wellbeing/saathi'),
    saathiSay: (text: string) =>
      call<{ reply: SaathiMessage; crisis: boolean; offer_counsellor: boolean; helplines: Helpline[] }>('POST', '/wellbeing/saathi', {
        text,
      }),
    saathiClear: () => call<{ messages: SaathiMessage[] }>('DELETE', '/wellbeing/saathi'),
    counselling: () => call<Counselling>('GET', '/wellbeing/counselling'),
    book: (starts_at: string, counsellor_id: number, mode: string) =>
      call<Counselling>('POST', '/wellbeing/counselling', { starts_at, counsellor_id, mode }),
    cancelSession: (id: number) => call<Counselling>('POST', `/wellbeing/counselling/${id}/cancel`),
    sessionChat: (id: number) =>
      call<{ open: boolean; messages: { id: number; from: 'student' | 'counsellor'; text: string; at: string }[] }>(
        'GET',
        `/wellbeing/counselling/${id}/chat`,
      ),
    sessionSay: (id: number, text: string) =>
      call<{ open: boolean; messages: { id: number; from: 'student' | 'counsellor'; text: string; at: string }[] }>(
        'POST',
        `/wellbeing/counselling/${id}/chat`,
        {
          text,
        },
      ),
    thankSponsor: (card: string) => call<SponsorThanks>('POST', '/college/sponsor/thanks', { card }),
    groups: () => call<GroupList>('GET', '/groups'),
    createGroup: (name: string) => call<{ id: number; code: string }>('POST', '/groups', { name }),
    joinGroup: (p: { code?: string; group_id?: number; nickname?: string }) => call<{ id: number }>('POST', '/groups/join', p),
    group: (id: number) => call<GroupDetail>('GET', `/groups/${id}`),
    groupPost: (
      id: number,
      p: {
        kind: 'preset' | 'cheer' | 'share' | 'chat';
        preset?: string;
        post_id?: number;
        member_id?: number;
        question_id?: number;
        content_item_id?: number;
        card?: number;
        text?: string;
      },
    ) => call<GroupDetail>('POST', `/groups/${id}/posts`, p),
    groupStudying: (id: number, on: boolean) => call<GroupDetail>('POST', `/groups/${id}/studying`, { on }),
    groupGoal: (id: number, kind: 'questions' | 'minutes', target: number) =>
      call<GroupDetail>('POST', `/groups/${id}/goal`, { kind, target }),
    groupChallenge: (id: number) => call<GroupChallenge>('GET', `/groups/${id}/challenge`),
    groupAnswer: (id: number, question_id: number, answer: unknown) =>
      call<{
        correct: boolean;
        feedback: { answer: unknown; options: { label: string; text: string; correct: boolean }[]; solution: string[] };
        summary: GroupChallengeSummary;
      }>('POST', `/groups/${id}/challenge`, { question_id, answer }),
    groupReport: (id: number, p: { reason: string; post_id?: number; member_id?: number }) =>
      call<{ ok: boolean; message: string }>('POST', `/groups/${id}/report`, p),
    groupBlock: (id: number, member_id: number) => call<GroupDetail>('POST', `/groups/${id}/block`, { member_id }),
    groupLeave: (id: number) => call<GroupList>('POST', `/groups/${id}/leave`),
    answerGoal: (id: number, answer: 'accept' | 'change', target?: number) =>
      call<MentorInbox>('POST', `/college/mentor/goals/${id}`, { answer, target }),
    startClassTest: (id: number) => call<{ test: TestPaper }>('POST', `/college/tests/${id}/start`),
    joinLab: (code: string) => call<{ test: ClassTest }>('POST', '/college/lab', { code }),
    classTest: (id: number) => call<{ test: ClassTest }>('GET', `/college/tests/${id}`),
    classAction: (id: number, action: 'agree' | 'decline' | 'leave') =>
      call<{ classes: CollegeClass[] }>('POST', `/college/${id}`, { action }),
    setPartnerShare: (on: boolean) => call<{ share: PartnerShare | null }>('POST', '/partner-share', { on }),
    cancelRenewal: () => call<{ access: Access }>('POST', '/billing/cancel'),
    /** Sprint 7B: Ask Mayura. Pass a FormData with question, via and/or photo. */
    askMayura: (body: FormData) => call<{ doubt: Doubt }>('POST', '/ask', body),
    mayuraTeachers: () => call<{ teachers: { subject: string; teacher: string; key: string }[] }>('GET', '/ask/teachers'),
    mayuraDoubts: () => call<{ doubts: Doubt[] }>('GET', '/doubts?source=mayura'),
    /** The student's own photo (needs the bearer token, so fetch it rather than linking it). */
    doubtPhotoUrl: (id: number) => `${root}/doubts/${id}/photo`,
    doubtFeedback: (id: number, helpful: boolean) => call<{ doubt: Doubt }>('POST', `/doubts/${id}/feedback`, { helpful }),
    planChapters: () => call<{ subjects: { subject: string; chapters: ChapterRow[] }[] }>('GET', '/plan/chapters'),
    planWeek: () => call<{ days: { date: string; tasks: PlanTask[] }[] }>('GET', '/plan/week'),
    completeTask: (taskId: number) => call<PlanDay>('POST', `/plan/tasks/${taskId}/done`),
    /** Sprint 19A: topic packs. */
    unitTopics: (unitId: number) => call<{ chapter: string; topics: { id: number; title: string; score?: number; progress: PackProgress }[] }>('GET', `/units/${unitId}/topics`),
    glossary: (p: { unit_id?: number; q?: string }) =>
      call<{ terms: GlossaryEntry[] }>('GET', `/glossary?${new URLSearchParams(Object.entries(p).filter(([, v]) => v !== undefined && v !== '').map(([k, v]) => [k, String(v)])).toString()}`),
    revisionPack: (unitId: number) => call<RevisionPackView>('GET', `/units/${unitId}/revision`),
    chapterPack: (unitId: number) => call<ChapterPackView>('GET', `/units/${unitId}/pack`),
    topicPack: (topicId: number) => call<TopicPackView>('GET', `/topics/${topicId}/pack`),
    packDone: (topicId: number, item: PackReadItem) => call<{ ok: true; progress: PackProgress }>('POST', `/topics/${topicId}/pack/done`, { item }),
    unitLessons: (unitId: number) =>
      call<{ unit: { id: number; title: string }; lessons: LessonSummary[] }>('GET', `/units/${unitId}/lessons`),
    lesson: (id: number, download = false) => call<{ lesson: Lesson }>('GET', `/lessons/${id}${download ? '?download=1' : ''}`),
    lessonProgress: (
      id: number,
      p: {
        scene_index: number;
        seconds?: number;
        try_level?: number;
        try_right?: number;
        try_wrong?: number;
        completed?: boolean;
        offline?: boolean;
        /** Sprint 15A: the same update sent twice (lost answer, offline replay) counts once. */
        client_id?: string;
      },
    ) => call<{ progress: LessonProgress }>('POST', `/lessons/${id}/progress`, p),
    /** Sprint 15A: crash, error, slow-screen and failed-sync reports (works before sign-in). */
    clientReports: (b: { platform: 'android' | 'ios' | 'web'; app_version?: string; device?: string; reports: ClientReport[] }) =>
      call<{ received: number }>('POST', '/client-reports', b),
    practice: () => call<PracticeOverview>('GET', '/practice'),
    /** Starts or resumes a sitting. A 409 ApiError: "practice_not_ready" or "nothing_due". */
    startPractice: (p: { kind: PracticeKind; unit_id?: number; plan_task_id?: number }) =>
      call<PracticeState>('POST', '/practice/sessions', p),
    practiceSession: (id: number) => call<PracticeState>('GET', `/practice/sessions/${id}`),
    practiceHint: (id: number, questionId: number) =>
      call<{ hint: string; index: number; total: number }>('POST', `/practice/sessions/${id}/hint`, { question_id: questionId }),
    practiceAnswer: (
      id: number,
      a: {
        question_id: number;
        answer: string | string[] | number | null;
        confidence: Confidence | null;
        seconds: number;
        skipped?: boolean;
      },
    ) =>
      call<{ result: PracticeResult; next: PracticeStep | null; summary: PracticeSummary | null }>(
        'POST',
        `/practice/sessions/${id}/answers`,
        a,
      ),
    stopPractice: (id: number) => call<{ summary: PracticeSummary | null }>('POST', `/practice/sessions/${id}/stop`),
    /** Sprint 18C: explain it back after a guided solve (a kind check, never a mark). */
    explainBack: (attemptId: number, text: string) => call<ExplainResult>('POST', `/practice/attempts/${attemptId}/explain`, { text }),
    mistakeCause: (attemptId: number, cause: MistakeCause) =>
      call<{ ok: true }>('POST', `/practice/attempts/${attemptId}/cause`, { cause }),
    notebook: () => call<Notebook>('GET', '/mistakes'),
    tips: () => call<{ tips: Tip[]; unread: number }>('GET', '/tips'),
    latestTip: () => call<{ tip: Tip | null }>('GET', '/tips/latest'),
    readTip: (id: number) => call<{ ok: true }>('POST', `/tips/${id}/read`),
    pushToken: (token: string, platform: 'android' | 'ios') => call<{ ok: true }>('POST', '/push-token', { token, platform }),
    tests: () => call<TestHub>('GET', '/tests'),
    examDays: () => call<{ exam_days: ExamDay[] }>('GET', '/exam-days'),
    examChecklist: () => call<ExamChecklist>('GET', '/exam-checklist'),
    certificates: () => call<CertificatesState>('GET', '/admission/certificates'),
    saveCertificateAnswers: (answers: Record<string, string>) => call<CertificatesState>('PUT', '/admission/certificates/answers', answers),
    setCertificate: (item: string, status: CertificateStatus) => call<CertificatesState>('PUT', `/admission/certificates/${item}`, { status }),
    sendCertificatesToParent: () => call<{ sent: number }>('POST', '/admission/certificates/parent'),
    admissionGuides: () => call<GuidesState>('GET', '/admission/guides'),
    admissionGuide: (guide: GuideKey) => call<GuideDetail>('GET', `/admission/guides/${guide}`),
    choicePractice: () => call<ChoiceRound>('GET', '/admission/practice'),
    allotPractice: (order: string[]) => call<ChoiceResult>('POST', '/admission/practice', { order }),
    admissionResults: () => call<ResultsState>('GET', '/admission/results'),
    scholarships: () => call<ScholarshipsState>('GET', '/admission/scholarships'),
    qotd: () => call<{ questions: QotdItem[] }>('GET', '/community/qotd'),
    answerQotd: (id: number, answer: string | string[] | number) => call<{ question: QotdItem }>('POST', `/community/qotd/${id}`, { answer }),
    alumni: () => call<AlumniState>('GET', '/community/alumni'),
    setDistrict: (district: string) => call<AlumniState>('PUT', '/community/district', { district }),
    askAlumni: (id: number, message?: string) => call<AlumniState>('POST', `/community/alumni/${id}`, message ? { message } : {}),
    batchWeek: () => call<BatchWeek>('GET', '/community/batch'),
    setShoutouts: (on: boolean) => call<BatchWeek>('PUT', '/community/shoutouts', { on }),
    collegeSessions: () => call<{ sessions: CollegeSessionItem[] }>('GET', '/community/sessions'),
    askCollegeSession: (id: number, text: string) => call<{ sessions: CollegeSessionItem[] }>('POST', `/community/sessions/${id}/doubts`, { text }),
    whatsappChoices: () => call<WhatsappChoices>('GET', '/community/whatsapp'),
    saveWhatsappChoices: (c: Partial<Pick<WhatsappChoices, 'whatsapp_ok' | 'whatsapp_practice' | 'whatsapp_hour'>>) => call<WhatsappChoices>('PUT', '/community/whatsapp', c),
    talentSearches: () => call<{ searches: TalentSearchItem[] }>('GET', '/admission/talent'),
    startTalent: (id: number) => call<{ test: TestPaper }>('POST', `/admission/talent/${id}/start`),
    talentAway: (testId: number) => call<{ away: number }>('POST', `/admission/talent/away/${testId}`),
    markScholarship: (id: number, status: 'applied' | 'not_for_me' | null) => call<ScholarshipsState>('PUT', `/admission/scholarships/${id}`, { status }),
    saveAdmissionResult: (exam: string, marks: number | null, rank: number | null) =>
      call<ResultsState>('PUT', '/admission/results', { exam, ...(marks !== null ? { marks } : {}), ...(rank !== null ? { rank } : {}) }),
    predictColleges: (counselling: string, rank: number, category?: string, gender?: string) =>
      call<PredictResult>(
        'GET',
        `/admission/predict?counselling=${counselling}&rank=${rank}${category ? `&category=${encodeURIComponent(category)}` : ''}${gender ? `&gender=${gender}` : ''}`,
      ),
    pilot: () => call<PilotState>('GET', '/pilot'),
    startPilotCheck: () => call<{ test: TestPaper }>('POST', '/pilot/check'),
    pilotFeedback: (scores: Record<string, number>, comment?: string) => call<PilotState>('POST', '/pilot/feedback', { scores, comment }),
    tickChecklist: (exam: string, item: string, ticked: boolean) =>
      call<ExamChecklist>('POST', '/exam-checklist/tick', { exam, item, ticked }),
    startExamDay: (id: number, mode: 'screen' | 'paper' = 'screen') =>
      call<{ mode: 'screen'; test: TestPaper } | { mode: 'paper'; paper: PaperStatus }>('POST', `/exam-days/${id}/start`, { mode }),
    rehearsals: () => call<RehearsalsState>('GET', '/rehearsals'),
    pastQuestions: (unitId: number) => call<{ questions: PastQuestionRow[] }>('GET', `/units/${unitId}/past-questions`),
    pastQuestionScene: (id: number) => call<SolveVideo>('GET', `/past-questions/${id}/scene`),
    testQuestionScene: (testId: number, questionId: number) => call<SolveVideo>('GET', `/tests/${testId}/questions/${questionId}/scene`),
    startRehearsal: (id: number, mode?: 'screen' | 'paper') =>
      call<{ mode: 'screen'; test: TestPaper } | { mode: 'paper'; paper: PaperStatus }>('POST', `/rehearsals/${id}/start`, mode ? { mode } : {}),
    debriefRehearsal: (id: number, followed_plan: 'yes' | 'partly' | 'no') =>
      call<{ debrief: RehearsalDebrief }>('POST', `/rehearsals/${id}/debrief`, { followed_plan }),
    saveRehearsalPlan: (plan: Partial<FirstTenPlan>) => call<{ plan: FirstTenPlan }>('PUT', '/rehearsals/plan', plan),
    startPaper: (b: { kind: TestKind; exam_id: number; unit_id?: number }) => call<{ paper: PaperStatus }>('POST', '/paper-tests', b),
    paperTest: (id: number) => call<{ paper: PaperStatus }>('GET', `/paper-tests/${id}`),
    /** FormData with a "photo" of the filled answer sheet. */
    scanPaper: (id: number, form: FormData) => call<{ paper: PaperStatus }>('POST', `/paper-tests/${id}/scan`, form),
    confirmPaper: (id: number, answers: Record<number, string | string[] | number | null>) =>
      call<{ test_id: number; score: number; max_score: number }>('POST', `/paper-tests/${id}/confirm`, { answers }),
    /** Starts or resumes. A 409 ApiError: "not_enough_questions" (with coverage) or "weekly_not_ready". */
    startTest: (p: { kind: TestKind; exam_id?: number; unit_id?: number; topic_id?: number; plan_task_id?: number; paper?: number }) =>
      call<{ test: TestPaper }>('POST', '/tests', p),
    test: (id: number) => call<{ test: TestPaper; analysis?: TestAnalysis; score?: number }>('GET', `/tests/${id}`),
    saveTest: (id: number, responses: TestResponseState[]) =>
      call<{ saved: true; seconds_left: number }>('PUT', `/tests/${id}/responses`, { responses }),
    submitTest: (id: number, responses: TestResponseState[]) =>
      call<{ score: number; max_score: number; analysis: TestAnalysis; title: string }>('POST', `/tests/${id}/submit`, { responses }),
    testReview: (id: number) => call<{ questions: TestReviewItem[] }>('GET', `/tests/${id}/review`),
    report: (r: {
      kind: ReportKind;
      id: number;
      reason: ReportReason;
      note?: string;
      scene_index?: number;
      card?: number;
      view?: ReportView;
      snapshot?: string;
    }) => call<{ id: number; message: string }>('POST', '/reports', r),
    myReports: () => call<{ reports: MyReport[] }>('GET', '/reports'),
    /** Sprint 17B: skill score, readiness, predicted range and dream-college goal. */
    skills: () => call<SkillsOverview>('GET', '/skills'),
    setGoal: (target_id: number | null) => call<{ message: string }>('POST', '/skills/goal', { target_id }),
    habit: () => call<Habit>('GET', '/habit'),
    /** Sprint 19E: a repeater's last-year score (private). */
    setLastScore: (score: number | null, year?: number) => call<{ ok: true }>('POST', '/skills/last-score', { score, year }),
    /** Sprint 18D: the improvement promise. */
    promise: () => call<PromiseStatus>('GET', '/promise'),
    claimPromise: () => call<{ ok: true; message: string }>('POST', '/promise/claim'),
    /** Sprint 18D: spot the trap and be the examiner. */
    drills: (unitId?: number) => call<{ cards: DrillCard[] }>('GET', unitId ? `/practice/drills?unit_id=${unitId}` : '/practice/drills'),
    setDailyGoal: (goal: number) => call<Habit>('POST', '/habit/goal', { goal }),
    /** Sprint 17A: an expert learner marks an item as checked. */
    looksRight: (r: { kind: ReportKind; id: number; scene_index?: number; card?: number }) =>
      call<{ message: string }>('POST', '/checks', r),
    practicePack: (unitId: number) => call<PracticePack>('GET', `/units/${unitId}/practice-pack`),
    packChanges: (unitId: number, ids: number[], since: string) =>
      call<PackChanges>('POST', `/units/${unitId}/practice-pack/changes`, { ids, since }),
    practiceSync: (sittings: OfflineSitting[]) => call<{ saved: number; repeats: number }>('POST', '/practice/sync', { sittings }),
    examiner: (unitId: number) => call<ExaminerCard>('GET', `/units/${unitId}/examiner`),
    flashcards: () => call<{ cards: Flashcard[]; total: number; mastered: number }>('GET', '/flashcards'),
    reviewCard: (itemId: number, card: number, knew: boolean) =>
      call<{ box: number; due_on: string }>('POST', '/flashcards/review', { item_id: itemId, card, knew }),
  };
}

export type ApiClient = ReturnType<typeof createApiClient>;
