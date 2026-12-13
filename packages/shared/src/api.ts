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
}

export interface SignInResult {
  token: string;
  student: StudentProfile;
  device: { id: number; kind: 'phone' | 'web'; can_download: boolean };
}

export interface PrivacyNotice {
  version: string;
  title: string;
  collected: string[];
  purposes: Record<string, string>;
  promises: string[];
  contact: string;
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
export type PlanTaskKind = 'lesson' | 'practice' | 'revise';
export interface PlanTask {
  id: number;
  kind: PlanTaskKind;
  unit_id: number;
  subject: string;
  title: string;
  tracks: ('neet' | 'jee')[];
  minutes: number;
  level: number | null;
  status: 'planned' | 'done';
  moved_from: string | null;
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
}

/** Sprint 4B: lessons. Only expert-approved lessons, scenes and models reach the app. */
export interface LessonScene {
  index: number;
  narration: string;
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
  models: { id: number; bytes: number; url: string; label: string | null }[];
  video: ({ provider: string } & Record<string, unknown>) | null;
  download: { bytes: number; version: number };
  /** Demo content: always labelled in the app. */
  sample: boolean;
  watermark: string | null;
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
}

/** Learn tab: every chapter with its starting-map state (never a score). */
export interface ChapterRow {
  unit_id: number;
  title: string;
  state: ChapterState;
  tracks: ('neet' | 'jee')[];
  lesson_id: number | null;
  lesson_done: boolean;
}

/** Sprint 4C: a doubt to the subject's AI teacher. Every answer is AI; experts may add theirs. */
export interface Doubt {
  id: number;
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
  expert_at: string | null;
  asked_at: string | null;
}

export function createApiClient(baseUrl: string, fetchImpl: typeof fetch = fetch, getToken: () => string | null = () => null) {
  const root = `${baseUrl.replace(/\/+$/, '')}/api/v1`;

  async function call<T>(method: 'GET' | 'POST', path: string, body?: unknown): Promise<T> {
    const token = getToken();
    const res = await fetchImpl(`${root}${path}`, {
      method,
      headers: {
        Accept: 'application/json',
        ...(body !== undefined ? { 'Content-Type': 'application/json' } : {}),
        ...(token ? { Authorization: `Bearer ${token}` } : {}),
      },
      body: body !== undefined ? JSON.stringify(body) : undefined,
    });
    const json = (await res.json().catch(() => ({}))) as Record<string, unknown>;
    if (!res.ok && !(path === '/health' && res.status === 503)) {
      throw new ApiError(res.status, json);
    }
    return json as T;
  }

  return {
    health: () => call<HealthResponse>('GET', '/health'),
    requestOtp: (phone: string, device: DeviceInfo, channel?: Channel) =>
      call<OtpChallenge>('POST', '/auth/otp', { phone, device, channel }),
    resendOtp: (challengeId: number, device: DeviceInfo, channel?: Channel) =>
      call<OtpChallenge>('POST', `/auth/otp/${challengeId}/resend`, {
        device,
        channel,
      }),
    /** A 409 ApiError with code "device_switch_needed" means: ask, then call again with switchDevice. */
    verifyOtp: (challengeId: number, code: string, device: DeviceInfo, switchDevice = false) =>
      call<SignInResult>('POST', '/auth/verify', {
        challenge_id: challengeId,
        code,
        device,
        switch_device: switchDevice,
      }),
    me: () =>
      call<{
        student: StudentProfile;
        switches_left: number;
        device: { id: number; kind: string; model: string | null } | null;
      }>('GET', '/me'),
    logout: () => call<{ ok: true }>('POST', '/auth/logout'),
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
    doubtFeedback: (id: number, helpful: boolean) => call<{ doubt: Doubt }>('POST', `/doubts/${id}/feedback`, { helpful }),
    planChapters: () => call<{ subjects: { subject: string; chapters: ChapterRow[] }[] }>('GET', '/plan/chapters'),
    planWeek: () => call<{ days: { date: string; tasks: PlanTask[] }[] }>('GET', '/plan/week'),
    completeTask: (taskId: number) => call<PlanDay>('POST', `/plan/tasks/${taskId}/done`),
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
      },
    ) => call<{ progress: LessonProgress }>('POST', `/lessons/${id}/progress`, p),
  };
}

export type ApiClient = ReturnType<typeof createApiClient>;
