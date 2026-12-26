# Personal data breach runbook (Sprint 25C)

Under the DPDP Act 2023 and Rules 2025 (rule 7), MVA must tell everyone affected without delay and
send the Data Protection Board of India an intimation without delay, with a full report within
72 hours. This page is what the on-call engineer and the grievance officer do.

## Roles
- **Incident lead:** the on-call engineer. They contain the breach and keep the timeline.
- **Grievance officer:** `MVA_GRIEVANCE_CONTACT`. They write to the Board and to families.
- **Director (Srini):** approves the messages and talks to colleges and partners.

## First hour
1. Contain the breach: rotate the exposed keys (HQ → Integrations stores them encrypted; replace each one), revoke tokens (`php artisan tinker` → `PersonalAccessToken::query()->delete()` signs every student out), and block the path at the firewall.
2. Preserve the evidence: snapshot the database and keep the logs. The security log keeps at least 1 year by design.
3. Open the timeline (UTC and IST): when it happened, when it was seen, who did what.

## Within 24 hours
4. Work out who is affected: which tables and which students. `AccountDeletion::studentTables()` lists every table with student data. Wellbeing tables (`wellbeing_checkins`, `saathi_messages`, `counselling_*`) count as the most sensitive.
5. Send the intimation to the Board: what happened, when, and how many people are affected, as far as is known.
6. Tell every affected student, and the parent of every student under 18, in plain Kannada and English by WhatsApp (SMS fallback). Say what happened, what data was involved, what MVA has done, what they can do (watch for calls asking for codes; MVA never asks for codes), and the grievance contact.

## Within 72 hours
7. Send the Board the full report: facts, cause, the measures taken, the steps to stop it happening again, and the people informed.
8. Write the post-incident review and fix the cause in code. Add a test that would have caught it.

## Message to families (template)
**English:** "Mayura Virtual Academy: on <date> some of your information (<what>) may have been seen by someone it was not meant for. We have stopped it and <what we did>. You do not need to do anything; never share a sign-in code with anyone. Questions: <grievance contact>."

**Kannada:** "ಮಯೂರ ವರ್ಚುವಲ್ ಅಕಾಡೆಮಿ: <ದಿನಾಂಕ> ರಂದು ನಿಮ್ಮ ಕೆಲವು ಮಾಹಿತಿ (<ಏನು>) ಬೇರೆಯವರಿಗೆ ಕಂಡಿರಬಹುದು. ನಾವು ಅದನ್ನು ನಿಲ್ಲಿಸಿದ್ದೇವೆ ಮತ್ತು <ಮಾಡಿದ್ದು>. ನೀವು ಏನೂ ಮಾಡಬೇಕಿಲ್ಲ; ಸೈನ್ ಇನ್ ಕೋಡ್ ಅನ್ನು ಯಾರಿಗೂ ಹೇಳಬೇಡಿ. ಪ್ರಶ್ನೆಗಳಿಗೆ: <ಸಂಪರ್ಕ>."

The WhatsApp template `mva_breach_notice` is registered with the other templates after deployment.
