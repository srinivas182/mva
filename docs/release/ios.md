# iOS release checklist (Sprint 24F)

The iPhone and iPad app is built from the same code as Android and web. Everything below is ready
except the steps that need the Apple Developer account (Apple's yearly fee, US$99 or the local price Apple shows, paid when Srini
decides to release on iOS).

## Ready in the code
- Bundle identifier `com.mayura.virtualacademy`; iPad supported (shared tablets, 23F).
- Permission texts in English and Kannada (`apps/student/locales/en.json`, `kn.json`): camera, photos, microphone, speech recognition. The app shows "ಮಯೂರ" as its name on a Kannada iPhone.
- Privacy manifest (required by Apple since 2024): user defaults, file timestamps, disk space, system boot time, each with the approved reason; no tracking.
- `ITSAppUsesNonExemptEncryption: false`: MVA uses only standard HTTPS and the AES encryption of downloaded lessons, which is exempt.
- EAS build profiles: `preview` (iOS simulator build), `production` (store build, auto-incremented build numbers).
- Accessibility: VoiceOver labels and roles on every button (checked by the app test), text that grows with the phone's font size, 44-point touch targets on new controls, reduce motion respected, and right and wrong answers marked by symbol as well as colour.

## When the Apple account exists
1. Enrol in the Apple Developer Program as MCSpoorthi IT Solutions Private Limited (needs the D-U-N-S number).
2. Create the app in App Store Connect with bundle ID `com.mayura.virtualacademy`.
3. Put the Apple ID, App Store Connect app ID and team ID in `apps/student/eas.json` → `submit.production.ios` (they are placeholders now).
4. `npx eas-cli@latest build --platform ios --profile production`, then `npx eas-cli@latest submit --platform ios`.
5. App privacy answers in App Store Connect: phone number (account), learning progress (app function); no tracking, no ads. The DPDP review in S25 gives the final wording.
6. Push notifications: EAS creates the APNs key during the first build; nothing to enter in HQ.
7. TestFlight with the pilot college first; expert accounts review the whole journey as learners.
