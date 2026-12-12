# Data model (Sprint 0 draft)

Core entities by domain. Tables are created in the sprint that builds each module.

| Domain | Entities |
| --- | --- |
| Identity | User, Role, Permission, Device, Session, Consent, AuditLog |
| Student | StudentProfile, TrackChoice (NEET / JEE / both), Goal, StudyPreference, ParentLink, StrengthMap |
| Curriculum | Exam, Board, Subject, Unit, Chapter, Topic, LearningObjective, Pattern, CoverageRule |
| Content | Lesson, Script, ScenePlan, Video, Asset (3D model + licence + budget check), Note, Flashcard, Tip, Trap, ExaminerCard, ContentVersion, ApprovalRecord |
| Questions | Question, Option (misconception tag), Solution, Hint, Variant, ParametricTemplate, ItemStatistics, Embedding |
| Assessment | TestTemplate, Test, Mock (type, difficulty, format), Attempt, Response (answer, time, confidence), Analysis |
| Learning state | Plan, Task, MasteryState, RevisionSchedule, MistakeEntry, Streak, QuestionPool (offline) |
| Wellbeing | CheckIn, EncouragementEvent, SaathiConversation, CrisisFlag, Counsellor, CounsellingSession |
| Community | Group, GroupMember, Challenge, Cheer, Report |
| Partners | Partner, PartnerTier, KYC, Agreement, ReferralLink, Attribution, Batch, Faculty, Mentor |
| Commerce | Plan, Price, Subscription, Payment, Invoice, TaxSetting, CodeBatch, Code, Seat, CommissionRule, CommissionLedger, Payout, ScholarshipSeat |
| Contributions | Contributor, Contribution, QualityReport, ReviewDecision, ContributorCredit |
| Operations | Integration (provider, encrypted keys, health), Feedback, Ticket, Notification, Setting |

```mermaid
erDiagram
  EXAM ||--o{ SUBJECT : has
  SUBJECT ||--o{ CHAPTER : has
  CHAPTER ||--o{ TOPIC : has
  TOPIC ||--o{ PATTERN : "examined by"
  PATTERN ||--o{ QUESTION : has
  TOPIC ||--o{ LESSON : taught_by
  LESSON }o--o{ ASSET : uses
  STUDENT ||--o{ MASTERY_STATE : tracks
  TOPIC ||--o{ MASTERY_STATE : for
  STUDENT ||--o{ ATTEMPT : makes
  ATTEMPT ||--o{ RESPONSE : contains
  QUESTION ||--o{ RESPONSE : answered_in
  STUDENT }o--o| PARTNER : referred_by
  CODE_BATCH ||--o{ CODE : contains
  CODE |o--o| STUDENT : redeemed_by
```

**Key rules carried by the model**
- A student never receives the same question twice (Response history + QuestionPool exclusion).
- Mastery uses `isMastered` in `packages/shared` (BR-04 defaults, HQ-tunable).
- Codes bind permanently to one account; one active device per student (Device + Session).
