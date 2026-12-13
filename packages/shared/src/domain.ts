/**
 * Core learning-domain types shared across app, portals and API contracts.
 */
export const examTracks = ['neet_ug', 'jee_main', 'jee_advanced'] as const;
export type ExamTrack = (typeof examTracks)[number];

/** A student prepares for NEET, JEE (Main + Advanced) or both. */
export type TrackChoice = 'neet' | 'jee' | 'both';

export function tracksFor(choice: TrackChoice): ExamTrack[] {
  switch (choice) {
    case 'neet':
      return ['neet_ug'];
    case 'jee':
      return ['jee_main', 'jee_advanced'];
    case 'both':
      return ['neet_ug', 'jee_main', 'jee_advanced'];
  }
}

/** Where a student stands in a chapter (Sprint 6; the backend's Mastery service). Never a score. */
export const masteryStates = ['not_started', 'learning', 'practising', 'strong', 'mastered', 'needs_refresh'] as const;
export type MasteryState = (typeof masteryStates)[number];

/** L1 Foundation, L2 Exam standard, L3 Tough, L4 Beyond exam, L5 Surprise. */
export type DifficultyLevel = 1 | 2 | 3 | 4 | 5;

export interface MasteryThresholds {
  overallAccuracy: number;
  toughAccuracy: number;
  minDaysBetweenSessions: number;
}

/** Defaults from business rule BR-04; HQ can change them in settings. */
export const defaultMasteryThresholds: MasteryThresholds = {
  overallAccuracy: 0.8,
  toughAccuracy: 0.6,
  minDaysBetweenSessions: 3,
};

export interface TopicEvidence {
  patternsTotal: number;
  patternsAttempted: number;
  /** Accuracy per qualifying session (only sessions that met exam time per question). */
  sessions: { date: string; overallAccuracy: number; toughAccuracy: number }[];
}

/**
 * A topic is Mastered when every pattern is attempted and two qualifying sessions,
 * at least `minDaysBetweenSessions` apart, both meet the accuracy thresholds.
 */
export function isMastered(evidence: TopicEvidence, t: MasteryThresholds = defaultMasteryThresholds): boolean {
  if (evidence.patternsTotal === 0 || evidence.patternsAttempted < evidence.patternsTotal) {
    return false;
  }
  const passing = evidence.sessions
    .filter((s) => s.overallAccuracy >= t.overallAccuracy && s.toughAccuracy >= t.toughAccuracy)
    .map((s) => Date.parse(s.date))
    .sort((a, b) => a - b);
  if (passing.length < 2) {
    return false;
  }
  const dayMs = 86_400_000;
  return (passing[passing.length - 1] - passing[0]) / dayMs >= t.minDaysBetweenSessions;
}
