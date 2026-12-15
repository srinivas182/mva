# Sprint 10 — Colleges: faculty portal, batches, study groups, mentor dashboard

Status: **complete, 14 Dec 2026** (PRs #44 10A+10B, #45 10C, #46 10D, #47 10F, and this end review). Approved by Srini on 14 Dec 2026: all four recommendations agreed, plus **10F** (his addition: the four rules as HQ settings, and the items the answers had put off built now).

"College" here means the PU or junior college (Class 11–12) a student attends, which partners with MVA (Sprint 9: a partner of kind school or college, often with seats).

## Start-of-sprint review

### What the leaders do
- **PW:** Power Batch uses two teachers, one teaching live and one for doubts and mentoring. The School Integrated Program brings PW into schools with teacher training and account managers. Vidyapeeth centres give parents a student-and-parent dashboard with performance and attendance, plus parent-teacher meetings. PW's batch analytics track study streaks and compare ranks and accuracy.
- **Allen Digital:** each student gets a dedicated mentor, and parents get e-PTMs. Allen's mentors build schedules and track progress. One App Store review complains of "no faculty assigned to your batch" when asking a doubt.
- **Peer study:** students turn to WhatsApp and Telegram groups, "virtual library" study rooms with daily rankings, and apps with peer leaderboards.

### Their gaps
- **Built for large coaching batches, not rural colleges:** lecturers at a PU college get no view of what their own students practise, where they get stuck, or who has gone quiet.
- **Ranks everywhere:** rank comparisons, daily rankings in study rooms and peer leaderboards bring back the pressure MVA has removed.
- **Unmoderated groups:** WhatsApp and Telegram groups mix minors and strangers and share phone numbers, with no reporting.
- **Mentoring that does not scale:** one mentor per student is costly, so mentors end up chasing everyone instead of the few who need help that week.

### What MVA does instead
- **A faculty portal for the college's own lecturers:**
  - batch by batch, which chapters are covered;
  - a chapter heatmap of where the batch is strong or weak;
  - this week's most-missed questions and traps;
  - "who needs a nudge" (gone quiet, stuck on a chapter).
  Lecturers can **set a focus chapter** (it appears in each student's plan) and **hold a batch test** in a time window.
- **No rank lists anywhere:** lecturers see the batch as a heatmap and each student on their own page, never a list sorted by marks.
- **Mentors see only the students who need them this week:** quiet for 3 days, a day or week that went down, stuck on a chapter, a test missed. They act with a warm cheer card, a short note and a goal agreed with the student.
- **Safe study groups:**
  - three kinds: **college** groups (made from batches), **open** groups run by MVA (by exam, state and subject, with nicknames only) and **friends** groups (invite code, up to 10);
  - shared weekly goals, group challenges (the same questions for all, showing the group's result, never individual ranks), cheers and "studying now";
  - **no free-text chat** with strangers, no phone numbers shown, and report and block on everything.

### Learning lens
_Added 15 Dec 2026 in the review catch-up (see `leader-tracker.md`)._
- Learning with others: group challenges give a whole group the same questions, starting at the group's level and stepping up as it gets them right, with a group result and no ranks.
- Lecturers see this week's most-missed questions and traps for their batch and can set a focus chapter or hold a batch test, so classroom teaching meets the app on the same question types.
- The batch's trap of the week can ride in the night tip.

### Learner promises in this sprint
- **Toughness rises with correct answers:** group challenges start at the group's level and step up as the group gets them right. A lecturer's focus chapter still runs on the adaptive ladder.
- **Cheering when a day or week goes down:** mentors and groups get a nudge to cheer. The student sees "Your group is cheering for you", never "you fell behind".
- **Morning and night tips:** the night tip can carry the batch's trap of the week, chosen from the lecturer's most-missed questions.

## The plan, in five parts

### 10A — Colleges, faculty and batches
- **New college roles:** **Faculty** (lecturer) and **Mentor**, added by the college's owner under Team, with two-step sign-in. They see students' learning, never money. A lecturer can also be a mentor.
- **Batches:** for example "12 Science A · NEET", with an exam, a year and its lecturers by subject.
- **How students join:**
  - with a **batch code** (in the app, "Have a code?");
  - automatically when a seat given with a batch label is used;
  - or added by number by the college; the student must still accept.
- **Joining asks the student** (and the parent, for under-18s) **to agree** to what lecturers and mentors will see:
  - practice and test results by chapter, weak chapters and mistakes;
  - never wellbeing, counselling, Ask Mayura questions or anything private.
- **Leaving:** a student can leave a batch any time; lecturers then see nothing more.

### 10B — Faculty portal
- **Batch home:**
  - who is active this week;
  - syllabus coverage;
  - a **chapter heatmap** (mastery across the batch);
  - **most-missed questions and traps** this week, with the tempting wrong option;
  - **needs a nudge**.
- **Student page:** chapters, mastery, recent tests, mistakes by type and study days. **No comparison with classmates.**
- **Set a focus chapter for the week:** it shows in each student's Today as "Your lecturer suggests: Optics", and the planner works it in without dropping the student's own plan.
- **Batch tests:** a chapter test or mini mock, open in a time window (for example Saturday 10–11 am), marked automatically, with results for the batch as a heatmap and for each student on their own page.
- **Trap of the week:** pick one of the batch's most-missed questions, and Gargi uses it in that night's tip for the batch.

### Progress: 10A + 10B built (14 Dec 2026)

- Batches: the college creates a batch (class code `CLASS-XXXX-XX`), names its lecturers per subject, and adds students by class code, by mobile number, or with a seat given for the batch. Numbers not yet on MVA become invitations when that number signs in.
- Students agree first: the invitation shows who teaches and exactly what lecturers see, and what they never see. Under-18s wait for a parent's yes on WhatsApp (template `mva_batch_consent`: "{{1}} has been invited to join {{2}} at {{3}} on Mayura Virtual Academy. Their lecturers would see their practice, tests and chapters, never how they feel. Answer here: {{4}}"). Students can leave at any time.
- Faculty portal: chapter heatmap for the lecturer's subjects (no names, no ranks), studied-this-week count, coverage, most-missed questions with the tempting wrong option, "needs a nudge" with the reason only, one student's own page, focus chapter into plans ("Your lecturer suggests"), trap of the week in the batch's night tip (once a week), class tests open only in their window (times in India time) with nameless results.
- App: "From your lecturer" class tests on the Tests screen; class invitations in Me; class codes work in the code box.
- Fixed while testing: seats given by number for a batch now keep the batch.
- Checks: backend 238 tests pass; portal and app types and lint clean; app tests 28 pass.

### 10C — Mentor dashboard
- **Caseload:** set by the college (default up to 30 students each); students see who their mentor is.
- **This week:** only the students who need attention, each with the reason (quiet 3 days, a down week, stuck on a chapter, a missed batch test), and an "all fine" list kept short.
- **Actions:**
  - **cheer cards** (warm, ready-written, in the Mayura voice);
  - a **short note** (checked for pressure words such as "rank" or "fail");
  - a **goal agreed with the student** (for example "3 practice sessions this week"), which the student accepts or changes.
- **Weekly check-in record:** a few words for the mentor's own continuity, which other mentors see on handover.
- **What mentors never see:** wellbeing. If they are worried, a "Talk to the counsellor" referral goes to the counsellor portal (Sprint 11).

### Progress: 10C built (14 Dec 2026)

- Colleges give mentors their caseloads (Partner → Mentors): one button shares out students without a mentor, fewest-first, up to the caseload (default 30, an HQ setting); moving a student is a handover, and the earlier mentor's access ends.
- Mentor dashboard: "Needs you this week" only (quiet 3 days, a slower week than last, stuck on a chapter, missed a class test) with a suggested cheer; "All fine" kept to one line each.
- Mentors send ready-written cheer cards, short notes (pressure words, phone numbers and links held back with the reason) and a weekly goal the student accepts or changes; progress counts itself.
- Weekly check-in record, visible to later mentors on handover and to no one else.
- "Talk to the counsellor" from mentors and lecturers: a reason category only, one open referral per student, HQ → Counsellor referrals queue.
- App: "Your mentor" card in Me with cheers, notes and the goal.
- Checks: backend 242 tests pass; portal and app types and lint clean.

### 10D — Study groups
- **College groups:** one per batch, made automatically. Members are classmates.
- **Open groups (MVA-run):**
  - by exam, state and subject, for example "NEET 2027 · Karnataka · Biology";
  - up to 50 members, nickname only, joined from a list;
  - HQ can open, close and moderate them.
- **Friends groups:** made by a student with an invite code, up to 10 members.
- **Inside a group:**
  - a shared weekly goal (minutes or questions);
  - a **group challenge** of 10 questions at the group's level, showing "the group got 72% right, up from 64%", never who scored what;
  - cheers (preset reactions) and "studying now";
  - share a flashcard or question;
  - a preset messages bar ("Stuck on this one", "Done for today!").
- **Safety:**
  - no free-text chat, no phone numbers, nicknames in open groups;
  - **report and block** on every member and item; repeated reports hide a member until HQ looks;
  - HQ → Groups moderation;
  - a student can leave any group any time.

### Progress: 10D built (14 Dec 2026)

- College groups: one per batch, made automatically, first names only; leaving the batch leaves the group.
- Friends groups: started by a student (up to 3), invite code `GRP-XXXX-XX` (also works in the code box), up to 10 members; ownership passes on if the owner leaves.
- Open groups: created and closed by HQ (exam, year, state, subject), up to 50, nickname only (real first name, phone numbers and hurtful words refused).
- Inside: "studying now" (60 minutes), shared weekly goal (questions or minutes; the friends-group owner can change it), weekly challenge of 10 questions at the group's level showing only the group's percentage and last week's, quick messages, cheers, share a question or flashcard from practice and flashcards.
- Safety: no free-text chat; report on every member and item (two reporters hide an item, three hide a member, until HQ looks); block hides both people's posts from each other; HQ → Study groups for reports, hidden members and open groups; leave any group any time.
- Checks: backend 247 tests pass; portal and app types and lint clean; app tests 28 pass.

### 10F — The four rules as HQ settings, and the deferred items built now (added 14 Dec 2026)
- **HQ settings for the four agreed rules:**
  - what lecturers and mentors may see (each item can be switched off; wellbeing is never an option);
  - the words that hold back a note or message (pressure words list);
  - mentor caseload and MVA mentors on or off;
  - group sizes (open, friends) and whether open groups exist.
- **Friends chat, moderated:**
  - free-text chat inside **friends groups only**, switched on in HQ (off by default);
  - every message is screened before it shows (phone numbers, links, pressure and abusive words are blocked, with the reason);
  - report and block on every message; reported messages are hidden until HQ looks;
  - HQ moderation queue;
  - never in open or college groups.
- **MVA mentors:** HQ adds its own mentors and gives each a caseload of students (any college or none), on the same mentor dashboard.
- **Counsellor referral:** a mentor's or lecturer's "Talk to the counsellor" creates a referral that HQ sees now (HQ → Counsellor referrals), carrying only the reason category and no wellbeing detail. The Sprint 11 counsellor portal picks these up.
- **Checked against the code and tests:** each item above is verified before the sprint closes.

### Progress: 10F built and verified (14 Dec 2026)

| Item | Where | Verified by |
|---|---|---|
| What lecturers and mentors may see: each item can be switched off; wellbeing is never an option | HQ → Colleges, mentors and groups | `RulesTest::test_hq_settings_change_what_lecturers_see_and_wellbeing_is_never_an_option` (lecturer view, student's join card, invalid key refused) |
| Pressure words list (notes, group names, nicknames, chat) | same page | `RulesTest::test_pressure_words_caseload_and_group_sizes_follow_the_settings` |
| Mentor caseload; MVA mentors on/off | same page; HQ → MVA mentors | `RulesTest` (caseload 5; asking switched off returns 409) |
| Group sizes, open groups on/off, reports that hide a member | same page | `RulesTest` (friends group of 2), `GroupsTest` (open groups off) |
| Friends chat, moderated (off by default): friends groups only; phone numbers, links, pressure and abusive words held back; report hides; HQ queue | same page; HQ → Study groups | `RulesTest::test_friends_chat_is_screened_reportable_and_never_in_other_groups`; `GroupsTest` (off by default) |
| MVA mentors: HQ adds mentors; students without a college mentor ask; HQ assigns; removing a mentor puts students back in the queue | HQ → MVA mentors; app Me → "Want a mentor?" | `RulesTest::test_students_can_ask_for_an_mva_mentor_and_hq_assigns_one` |
| Counsellor referral: reason category only, from mentors and lecturers, one open per student, HQ queue | HQ → Counsellor referrals | `MentorsTest::test_checkins_pass_to_the_next_mentor_and_referrals_carry_only_the_reason` |
| Guard found while building: HQ → Team could change a lecturer's or mentor's role by direct request | HQ → Team now only changes HQ people | `RulesTest::test_hq_team_cannot_change_college_people` |

Checks: backend 252 tests pass; portal and app types and lint clean; app tests 28 pass.

### 10E — End review
The status of every requirement and the agreed changes, plus the leaders review.

## Questions for Srini
1. **What lecturers and mentors see:** academic detail (practice and tests by chapter, weak chapters, mistakes), only for students who agreed when joining the batch (the parent too, for under-18s). Never wellbeing, and no rank lists. Agree?
2. **Messages:** no free-text chat in Sprint 10. Lecturers and mentors send cheer cards and short notes screened for pressure words; groups use preset messages and shared questions. Free chat between friends can come later, with moderation. Agree?
3. **Mentors:** come from the college (default caseload 30). MVA's own mentors (HQ staff, later alumni in Sprint 23) use the same dashboard. Agree?
4. **Groups:** open groups run by MVA, nicknames, up to 50 members; friends groups up to 10 with an invite code; no individual ranks in challenges. Agree?

## End-of-sprint review (14 Dec 2026)

### Where MVA stands against the leaders
- **The college's own lecturers get a view no coaching app gives them.** PW and Allen build analytics for their own large batches. MVA gives a rural PU college's lecturers a chapter-by-chapter view of their batch, the week's most-missed questions with the tempting wrong option, and who needs a nudge and why. They can set a focus chapter that goes into every student's plan, pick a trap of the week for the night tip, and hold class tests in a time window. Students agree first, and a parent too for under-18s.
- **No ranks anywhere.** PW's batch analytics compare ranks, and study-room apps post daily rankings. MVA's batch view shows the batch as a whole, and each student only on their own page. Class-test results have no names. Group challenges show only the group's score ("72% right, up from 64%").
- **Mentoring that scales.** Allen gives every student a dedicated mentor, which is costly. MVA mentors see only the students who need them this week, with the reason, a suggested cheer, a goal the student agrees to, and a check-in record that passes on at handover. If a mentor or lecturer is worried, they refer to the counsellor with a reason category only.
- **Safe study groups instead of WhatsApp and Telegram.**
  - College, friends and MVA-run open groups, with nicknames in open groups and no phone numbers or links.
  - No free-text chat by default. Friends chat is moderated and is off until HQ switches it on.
  - Report and block on everything, with HQ moderation.

### Requirements

| Requirement | Status |
|---|---|
| College roles: lecturer and mentor (a lecturer can also mentor), two-step sign-in, never money | ✅ 10A |
| Batches: code, lecturers by subject, students join by code, by number or with a seat; students agree first, parent's yes for under-18s; leave any time | ✅ 10A |
| Faculty portal: active this week, coverage, chapter heatmap, most-missed with the tempting option, needs a nudge, student page with no comparison | ✅ 10B |
| Focus chapter into plans ("Your lecturer suggests"); class tests in a window, marked automatically, results with no names; trap of the week in the night tip | ✅ 10B |
| Mentor dashboard: caseload (default 30), this-week reasons, cheer cards, screened notes, agreed goals, check-in record, counsellor referral | ✅ 10C |
| Study groups: college, open (nicknames, 50), friends (code, 10); weekly goal, group challenge, cheers, studying now, share questions and flashcards, preset messages | ✅ 10D |
| Safety: no free-text chat by default, no phone numbers, report and block, hidden until HQ looks, HQ moderation, leave any time | ✅ 10D |
| **Agreed rule 1:** academic detail only for students who agreed, parent too for under-18s; never wellbeing; no rank lists | ✅ 10A, 10B; HQ can switch items off (10F) |
| **Agreed rule 2:** no free-text chat; screened cheer cards and notes; preset group messages | ✅ 10C, 10D; pressure words editable in HQ (10F) |
| **Agreed rule 3:** mentors from the college (caseload 30); MVA mentors on the same dashboard | ✅ 10C, 10F |
| **Agreed rule 4:** open groups by MVA, nicknames, up to 50; friends up to 10; no individual ranks | ✅ 10D; sizes in HQ (10F) |
| **10F:** the four rules as HQ settings | ✅ HQ → Colleges, mentors and groups |
| **10F:** moderated friends chat (off by default) | ✅ friends groups only, screened, reportable |
| **10F:** MVA mentors with their own caseload | ✅ HQ → MVA mentors; students ask from Me |
| **10F:** counsellor referral link | ✅ HQ → Counsellor referrals (the Sprint 11 counsellor portal picks these up) |

### Learner promises in this sprint
- **Toughness rises with correct answers.** A group challenge starts at the group's level. After a week when the group gets 75% or more right, the next challenge is a level tougher; after a hard week (under 40%), it eases back. A lecturer's focus chapter runs on the same adaptive ladder as all practice.
- **Cheering when a day or week goes down.**
  - Mentors see "no study in 3 days" or "a slower week than last" with a comeback cheer ready to send.
  - Group members are nudged to cheer anyone whose days have gone quiet. The member sees only "Your group is cheering for you", never that they fell behind.
  - Lecturers see the reason only, never a ranking.
- **Morning and night tips.** The night tip carries the batch's trap of the week, once per week, chosen from the lecturer's most-missed questions.

### Found and fixed during the sprint
- Seats given by number for a batch were not keeping the batch (10A).
- HQ → Team could change a lecturer's or mentor's role by a direct request. Now it changes HQ people only (10F).

### To do after deployment
- **WhatsApp template to submit to Meta:** `mva_batch_consent`.
- **Colleges:** add lecturers and mentors under Team, then create batches and share the class codes.
- **HQ:** review the settings (Colleges, mentors and groups), create the first open groups, and add MVA mentors if they will be offered from launch.

### Checks
- Backend: 253 tests pass.
- Portal and app: types and lint clean.
- App tests: 28 pass.
- CI green on every PR.

### Learning lens
_Added 15 Dec 2026 in the review catch-up (see `leader-tracker.md`)._
- Built: group challenges, focus chapter in the plan, batch tests in a time window, most-missed questions and traps, trap of the week.
- Open: lecturers answering escalated doubts (Sprint 20); optional live doubt sessions (Sprint 23).
