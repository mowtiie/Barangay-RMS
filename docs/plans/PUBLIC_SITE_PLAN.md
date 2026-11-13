# Public resident site: design review plan

Status: BUILT 2026-11 (items 1 to 9; the visual check in a browser is still to do). Open decisions were settled with the recommended answers: design approved, the footer phone setting left alone, no scroll-spy highlight.
Source: web-design-reviewer audit of the public pages (Home, About, Register, Log in, footer, phone menu), 2026-11-09.

## Mock-up

`mockups/public.html` is kept on purpose while this plan is open. It is disposable and untracked: delete the `mockups/` folder when the build is finished. It shows Home, Register and Log in at Desktop, Tablet 820 and Phone 390, with a "Menu open" toggle and Dark/Light.

Not yet checked in the mock-up: tablet width, dark mode, FAQ, Terms, Privacy, forgot-password and OTP screens.

## Changes after the build (2026-11, defense review)

The hero buttons and the "Verify a document" link under them were removed (pick 1), the "What you need" card was removed and the Terms dialog now opens on arrival (pick 6), and About is now History beside Mission and Vision with the portal note as a strip (picks 7 and 9). `docs/MODULE_SPEC.md` has the current wording.

## Accepted picks

1. Hero buttons: **Create account** (filled) and **Log in** (outlined), with "Verify a document" as a link below. Full width on phones.
2. One vocabulary: "Log in", "Create account", "Services" / "Our services", "Census", sentence-case labels, "court" instead of "court/hall".
3. Service card links named after the job: "Request a document", "Take the census", "Reserve the court", "Verify a document". The "Login required" chip stays on the first three.
4. Login modal and login page use identical wording (title "Log in", subtitle "Log in to your barangay account.", "Forgot password?", "or", "Create account").
5. 44px targets on header actions, footer links and login/register inputs.
6. Registration: a "What you need" card (email, mobile number, ID photo, about 3 minutes); the consent dialog opens from a "Read and accept" bar, not at page load; the form stays dimmed until accepted. Remove the duplicate captions ("YOUR EMAIL", "YOUR NAME", "CONTACT AND LOGIN"); two numbered cards, "Account details" and "Your ID".
7. About: the Punong Barangay featured above the other officials, history in a narrower reading column, 14px sub-lines.
8. Phone menu: 48px full-width rows, then **Create account** and **Log in** as full-width buttons, then the theme switch.
9. Mission, Vision and "About this portal" merged into one three-column card.
10. Footer phone number is a MOCK, "(043) 555-0100". The real value comes from Barangay Settings.

## Open decisions

- Footer phone: leave the Barangay Settings value alone and wait for the real number (recommended, so a made-up number never shows on the live site), or set the mock.
- Nav highlight for Services and About on Home: build a small scroll-spy, or drop the highlight on those two links. The mock-up highlights only "Home" on Home and nothing on Register or Log in.
- Approval of the mock-up design.

## Build order (one commit per item, tick the checklist in the same commit)

1. Vocabulary pass and login modal/page wording.
2. Home: hero buttons, service card links.
3. Registration: "What you need", consent bar and dialog, caption cleanup.
4. About: featured Punong Barangay, narrower history, merged card.
5. Phone menu and 44px targets.
6. Footer contact (after the phone decision).
7. Docs: `docs/MODULE_SPEC.md`, `README.md`, `docs/testing/REGRESSION_CHECKLIST.md`; delete `mockups/`.

No schema change and no new `.env` setting.
