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

export type NextStep = 'consent' | 'parent_consent' | 'home';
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
    requestOtp: (phone: string, device: DeviceInfo, channel?: Channel) => call<OtpChallenge>('POST', '/auth/otp', { phone, device, channel }),
    resendOtp: (challengeId: number, device: DeviceInfo, channel?: Channel) =>
      call<OtpChallenge>('POST', `/auth/otp/${challengeId}/resend`, { device, channel }),
    /** A 409 ApiError with code "device_switch_needed" means: ask, then call again with switchDevice. */
    verifyOtp: (challengeId: number, code: string, device: DeviceInfo, switchDevice = false) =>
      call<SignInResult>('POST', '/auth/verify', { challenge_id: challengeId, code, device, switch_device: switchDevice }),
    me: () => call<{ student: StudentProfile; switches_left: number; device: { id: number; kind: string; model: string | null } | null }>('GET', '/me'),
    logout: () => call<{ ok: true }>('POST', '/auth/logout'),
    notice: () => call<PrivacyNotice>('GET', '/consent/notice'),
    consent: (name: string, birthYear: number, birthMonth: number, noticeVersion: string) =>
      call<{ student: StudentProfile }>('POST', '/consent', { name, birth_year: birthYear, birth_month: birthMonth, notice_version: noticeVersion, accept: true }),
    requestParentConsent: (parentPhone: string, relation: 'mother' | 'father' | 'guardian', channel?: Channel) =>
      call<{ status: string; sent_to: string; method: string; expires_at: string }>('POST', '/consent/parent', { parent_phone: parentPhone, relation, channel }),
    consentStatus: () =>
      call<{ student: StudentProfile; parent: { status: string; sent_to: string | null; relation: string | null } | null }>('GET', '/consent'),
    withdrawConsent: () => call<{ ok: true }>('POST', '/consent/withdraw', { confirm: true }),
  };
}

export type ApiClient = ReturnType<typeof createApiClient>;
