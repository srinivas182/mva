# DPDP review before v1.0 (Sprint 25C, 27 Dec 2026)

Checked against the Digital Personal Data Protection Act 2023 and the DPDP Rules 2025 (notified
November 2025; notice, consent, safeguards and breach duties apply 18 months later). **This is an
engineering review, not legal advice: a lawyer should confirm it before public launch.**

| Duty | Where in the law | MVA | Status |
| --- | --- | --- | --- |
| Standalone, clear notice before consent, in English or a Schedule 8 language | s.5, rule 3 | Notice v3 in English and Kannada: what is collected, why, the promises, the rights, how long data is kept, and the grievance contact. A new version asks for fresh consent | ✅ Fixed in 25C (Kannada, rights, retention, breach and Board added) |
| Verifiable parental consent for anyone under 18 | s.9, rule 10 | The parent gets a link on their own mobile number (proving the phone is theirs), reads the notice and agrees. The record keeps the method and the notice version. Learning starts only after | 🟡 Rule 10 also lets a fiduciary check that the parent is an adult through reliable details it holds or a DigiLocker token. **For the lawyer:** confirm the phone link suffices for an education platform, or add DigiLocker age tokens (needs MeitY/DigiLocker onboarding) |
| No tracking, behavioural monitoring or targeted ads for children | s.9(3) | No ads and no third-party analytics. Adaptive learning uses answers only to teach (the educational purpose), and crash reports carry no personal details | ✅ |
| Withdraw consent as easily as giving it | s.6(4) | The student withdraws in the app; the parent through their link. Withdrawal stops processing and signs out | ✅ |
| Right to a summary of the data held | s.11 | Me → My data (`GET /account/data`): account, choices, counts by kind, data kept by law, consents | ✅ New in 25C |
| Correction and erasure | s.12 | Correction through Help. Erasure through Me → Delete my account | ✅ **Fixed in 25C:** deletion reached only 17 of the 71 tables that hold student data; it now finds every table at run time (tested) |
| Nominee | s.14 | The notice tells students they can name someone; Help handles requests | 🟡 By request through support at launch |
| Erase when the purpose is served; tell 48 hours before | s.8(7), rule 8 | Accounts unused for 3 years get a WhatsApp notice and are deleted 48 hours later unless the student signs in (`mva:retention`, daily) | ✅ New in 25C |
| Security safeguards; logs kept 1 year | s.8(5), rule 6 | Encryption, access control, monitoring and backups (see `checklist.md`). The security log is kept at least 1 year and removed after 2 | ✅ |
| Breach: tell people and the Board (72 hours) | s.8(6), rule 7 | `docs/security/breach-runbook.md`: roles, the first hour, 24 hours, 72 hours, and messages in Kannada and English | ✅ New in 25C |
| Grievance contact published | s.8(10), rule 9 | `MVA_GRIEVANCE_CONTACT` is shown in the notice; Help replies within the time the law sets | 🟡 Srini appoints the person before launch |
| Processors bound by contract | s.8(2) | AI provider (no training on our data), WhatsApp/SMS, Razorpay, video host, cloud | 🟡 Sign data-processing terms with each before launch |
| Data in India | — | Stored in India; questions go to the AI provider to answer them, stated in the notice | ✅ |

## Before public launch (Srini)
1. Appoint the grievance officer and set `MVA_GRIEVANCE_CONTACT`.
2. Have a lawyer review the notice v3 text (both languages) and the parental consent method.
3. Sign data-processing terms with every processor.
4. Register the WhatsApp templates `mva_account_retention` and `mva_breach_notice`.
