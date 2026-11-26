# Full Regression Checklist

Click-through checklist for a full manual pass across the system. Written
2026-09-13; document request steps (A5–A7, B2, B4, D, Part K) rewritten
2026-10-05 for the document request revision (`docs/plans/DOCREQ_REVISION_PLAN.md`:
no staff review, instant issuance, numbered copies). Verified against the
current codebase.

**Order matters.** Part A and Part B share one continuous set of test
data (one resident, one document request, one census, one court
reservation), do them in order, not in isolation. Parts C–F are
independent and can run any time after A+B. **Backup/Restore (Part F)
must run LAST**, see its warning below.

**Setup** (once, before starting):
- [ ] XAMPP Apache + MySQL running, `census_db` reachable
- [ ] For real PayMongo checkout + real SMS: follow `docs/testing/TESTING_GUIDE.md`
      §1–5 (ngrok, PayMongo keys, Semaphore key). Without them, set one
      document's fee to ₱0 (Fees & Validity) and use it for A5: paid
      documents need PayMongo to be issued online (no counter fallback
      since the 2026-10 revision). SMS just logs to `sms_log` without
      sending, still functionally testable.
- [ ] Note current document fees via **Document Fee Settings** (any
      Chairman/Secretary login → sidebar → Document Fee Settings) 
      confirms which are ≥₱100 (payable via PayMongo) at test time.

---

## Part A: Resident journey (continuous walkthrough)

Use a **brand-new** resident account for this whole part, pick any
unused username, e.g. `qatest1`, so the Pending→Verified transition in
steps 2–4 actually happens live.

### A1. Register
- [ ] `modules/resident/register.php` → fill all fields, select a
      Government ID type, upload any JPG/PNG as the ID photo → **Create account** becomes
      available (there is no location step).
- [ ] The page has no "What you need" card and no small grey captions ("YOUR EMAIL", "YOUR NAME", "CONTACT AND LOGIN") inside the two
      numbered cards. The **Terms of Service** dialog opens by itself on arrival (not after a validation error where you already
      agreed, and not on the success page); behind it the form is dimmed and can't be clicked.
- [ ] **Read and accept** (or the dialog on arrival) shows the **Terms of Service** modal (Step 1 of 2). **I agree and continue** stays disabled until you
      scroll to the end of the text; Esc and clicking the backdrop do NOT close it.
- [ ] Scroll to the end → **I agree and continue** → **Privacy Policy** (Step
      2 of 2), its **I agree** disabled again until scrolled; **← Back**
      returns to the Terms with its button still enabled.
- [ ] **I do not agree** (either step) → back on Home with a warning
      that registration needs agreement; nothing saved.
- [ ] Accept both → modal closes, focus lands on First name, the bar
      above the form reads "✓ You agreed…"; **Review again** reopens the
      modal (now closable with Esc).
- [ ] Fill everything, submit with a taken username → the error page
      comes back already accepted (no modal, form unlocked).
- [ ] Submit for real → redirected with a success/pending message, no
      session created, and the consent modal does not pop over it.
- [ ] Phone width: the modal is a full-screen sheet and the buttons stay
      pinned at the bottom.

### A2. Blocked login while pending
- [ ] `modules/resident/login.php` → log in with the new account →
      "Your account is pending verification. You'll be notified once
      approved.", no session, stays on the login page.

### A3. Admin approves
- [ ] Staff login (`/staff` or `modules/admin/login.php`) as the Secretary
      (see `scripts/seed/seed-demo-data.php`) → sidebar → **Resident Verification** → find
      `qatest1` in the Pending queue → open it (**Review Registration**)
      → confirm the uploaded ID photo actually displays → click
      **Approve** → back on the queue, the account is no longer listed
      as Pending.

### A4. Login succeeds
- [ ] Log out of staff, go to resident login, log in as `qatest1` again
      → succeeds this time, lands on Home, "Welcome back, **qatest1**!"
      shown.

### A5. Document request (issued instantly)
- [ ] Services → **Document Request** → your details are read-only (from
      the verified record), no payment-method field → pick a document
      with a fee and a purpose → button reads **Continue to payment · ₱X**
      → one click (no confirmation dialog) → this same tab goes straight
      to the PayMongo checkout. **Return to merchant** (or the back arrow)
      lands on `view.php` in the same tab: **Awaiting Payment** with
      "Waiting for your payment", **Cancel request** and a small link back
      to the payment page. (No ngrok? Use the ₱0 document from Setup: it
      is issued on submit and you skip the payment step.)
- [ ] Pay with the success test card `4343 4343 4343 4345` → refresh the
      RMS tab → status **Issued**, "You can print 3 more copies". No staff
      step.
- [ ] Back on the form, pick the same document + purpose → warning and
      a disabled button ("You already have a valid ... with copies left").

### A6. Staff sees it (bridges into Part B: do this now, not later)
- [ ] As `secretary`: **Document Requests** opens on **Walk-in
      Issuance**; switch to **Issued Documents** → `qatest1`'s document is
      listed as Issued with its copies (0 / 3), amount and valid-until. No
      review buttons; the navbar bell has no Document Requests count.

### A7. My Documents + print + QR
- [ ] Back on the resident side as `qatest1`: **My Documents** (bottom of
      the Document Request page) → a card with the title, purpose, a large
      **Valid until** date and a **Print** button (no "Ready to print" badge, no
      print count) → open it → one panel: **Payment**, **Dates** (including "Your
      details are erased on ...") and a full-width **Print this document** button
      at the bottom → the printout has its own QR and no "Copy" line, and the
      browser print dialog opens.
- [ ] Print the same document several times → never refused, no limit message.
      A document expiring within 30 days shows an amber "Expires in N days" tag.
- [ ] Scan a copy's QR (or open its URL) in a new **incognito/no-login**
      tab → `modules/verify-document.php?code=...` shows the status banner,
      **Issued to** (the holder's full name), document type, ref code, release date and
      **Valid until**. An online document shows no "Copy" line (a hall-issued one
      still does). It must NOT show the purpose, any contact detail or the print time.
- [ ] **Verify a Document, landing (2026-11)**: with no code the page has the shield, "Verify a barangay document", the code box
      and two hints (scan the QR code; **What you will see**: name, document, code and dates, never the purpose or contact
      details). Typing `httv 5p` becomes `HTTV5P`; pasting the full verify link leaves only its code; the phone keyboard
      shows a "Go" key. At 390px nothing scrolls sideways.
- [ ] **Verify a Document, results (2026-11)**: a released code shows a green **Genuine document** banner, **Issued to** at 20px, the
      reference code in monospace at 18px, one divider line across both columns, a bordered **Compare it with the paper**
      callout and "Checked on ...". A revoked code shows a red **Revoked: not valid** banner with the details dimmed and
      Valid until struck through. A wrong or unreleased code (for example one still "Awaiting Payment") shows an **amber**
      **No matching document** banner with "Checked on" above a divider and the retry form; a code containing 0, 1, I or O adds
      a "Check your typing" line. Several wrong codes in a row show **Too many attempts**. All states are readable in dark mode.

### A8. Submit a census
- [ ] Services → **Census** → the six numbered cards (Personal, Background,
      Contact and address, Work, education and sectors, Voter information,
      ID photo) are pre-filled from `qatest1`'s profile → submit →
      the button shows "Submitting…" and a **Census submitted**
      confirmation card replaces the form. Open **Census** again: a **Waiting for review** status card shows, the form is pre-filled with what you submitted, and saving **Update census** replaces it (staff queue still shows one row, not two). (Not verification-gated by
      design, this would work even on a Pending account, but `qatest1`
      is already Verified at this point.)
- [ ] **Census page (design review 2026-11)**: with an **Approved** census, only the status card and **My details
      changed** show; the button opens the form. Waiting and Not accepted open it at once. Required fields (names, date
      of birth, gender, civil status, religion, nationality, sitio, **postal code**) turn red with a message when left empty
      or on Submit; postal code accepts digits only. **Nationality**: Filipino, **Dual citizen** (a box asks for the other
      citizenship; the saved nationality reads "Dual citizen (United States)") or **Other (please specify)** (a box asks
      for it). **Religion**: the usual choices or **Other (please specify)**. A filled-in Other box must not be empty.
      The place of birth shows **City** and **Province**; Contact number, Sitio and Role in the family have no helper
      text; the four sector rows sit two per row on a wide screen, one per row on a phone, under "Do any of these apply
      to you?". On a phone the Submit bar stays at the bottom. BHW Census Intake still saves a nationality typed in its
      own box and now requires the postal code.

### A9. Reserve the court (confirmed on payment, 2026-10 revision)
- [ ] Services → **Court Reservation** → pick any open (green) future
      date → fill a time range + purpose (the purpose box cannot be resized).
      The summary, total and **Continue to payment** button sit in the right
      panel under the form. With empty fields the button only shows the red
      messages. With everything filled it opens the **Reservation Policy**
      dialog: **I agree and pay** stays locked until the text is scrolled to
      the end; Cancel, Esc or a click outside closes it without booking.
      The header shows the date, time and total; a key points strip leads the
      text; a progress bar fills as you scroll and the hint turns green when
      the button unlocks. On a phone the buttons stack full width, main action
      on top.
- [ ] **I agree and pay** → this same tab goes straight to the PayMongo checkout. Use its
      back arrow: **My Reservations** (a tab beside **Reserve the Court**) shows
      it as **Pending Payment** with a full-width **Continue to payment** button
      and the hold time; the day turns blue (a "..." mark) on the calendar.
      **Active** and **Past & closed** filter the list (the count is on the pill
      only); the page opens on My Reservations when a payment is pending or
      there is an unseen change. A Confirmed card leads with its large reference
      code and has no "Requested" date.
- [ ] Pay in PayMongo test mode → back on **My Reservations**: a green
      "Your payment went through … is confirmed" line, an **Updated**
      badge and status **Confirmed**; reload → the badge is gone. The
      payment acknowledgement email says the reservation is confirmed.

### A10. Staff sees it, no approval step (bridges into Part B again)
- [ ] As `secretary`: **Court Reservations** → `qatest1`'s booking is in
      the default **Upcoming** list already, with no Approve / Reject
      anywhere; the date shows **red** on both calendars.
- [ ] As another resident, try to book a time that **overlaps** it
      (e.g. half an hour inside it) → refused with "already booked".

### A11. Notifications bell
- [ ] As `secretary` (or `chairman`): **Announcements** → post a new
      announcement.
- [ ] As `qatest1`: reload any portal page → the bell and the **Announcements**
      sidebar item (a megaphone icon, not a bell) both show the same unread number
      → open the bell: the badge stays, new posts have a blue dot, and a waiting
      document or court update is listed first under its own heading → click an
      announcement → its own page opens **inside the portal** (sidebar and bell
      still there) → open **View all announcements** → both numbers are gone.
      Opening an older announcement does not clear newer unread ones.
- [ ] **Several images**: post an announcement with 3 images → the grid
      card shows the first with a "3 photos" badge → the detail page shows
      Previous / Next, a "1 / 3" counter and a thumbnail strip, and clicking
      the big image zooms the current one. Edit it: tick **Remove** on one,
      choose another as **Cover**, add a new one → saved order and cover are
      right, and a 7th image is refused. An older single-image post still
      shows normally.

- [ ] **Announcements list (2026-11)**: signed out or as a resident, the page opens on the **current month** with a "‹ November 2026 ›"
      control beside the search (one 44px row; two rows on a phone). The month menu lists only months that have posts, with no
      "Any month" and no counts. ‹ and › move to the older and newer month and are greyed at the ends; changing the menu or typing
      in the search reloads the list by itself. Typing a word searches **every month**, greys out the month control and shows
      "Searching every month. Clear the search to browse by month."; a word with no match says so. A post with a photo shows it
      with a date tile; a text-only post has no picture and starts with its date line; posts newer than your last visit (a visitor:
      the last 7 days) have a green **New** tag. Cards end in "Read more", RSS is a labelled button, and the pager keeps the month or search.
- [ ] **Announcement page (2026-11)**: it is one centred column with a header (date tile, "ANNOUNCEMENT", the title), the text about 68
      characters wide, **Copy link** (the button says "Link copied" for two seconds), and **Newer** / **Older** links to the posts
      either side. There is no Print button and no "More announcements" list. Phone: nothing scrolls sideways and the two links stack.
- [ ] **Announcements, staff list (2026-11)**: a search and a **Posted** filter (All time, Last 7 days, Last 30 days, This year) work
      together and with sorting and paging; the table has **Announcement** (thumbnail or an icon box, title, "N photos" chip, one-line
      excerpt), **Posted by** (one full name) and **Posted** (date, and "Edited ..." under it when edited). No match says "No announcements
      match the current filters."
- [ ] **Announcements, staff form (2026-11)**: a new post with Email or SMS ticked and at least one resident on that channel asks
      **Alert residents?** naming the channel and the count (Cancel changes nothing); with 0 residents, or on edit, it saves without
      asking. From 1100px a "How residents will see it" card follows the title, text and first photo; dropping photos on the drop zone
      shows thumbnails and a Cover badge on the first; Save and Cancel stay visible at the bottom while you scroll.
- [ ] **Announcements, staff view (2026-11)**: **View** on a row opens the post as residents see it (date header, text, photo grid with
      the cover marked) with a **Posting** card (posted by, posted, last edited, photos) and **Edit** if you may edit.

### A12. Chatbot
- [ ] Click the floating chat bubble (bottom-right, any resident page,
      works while logged out too) → greeting appears with two suggestion
      chips: **Request a document** / **Reserve the court** → click one →
      a relevant reply with a working link appears, chips disappear.
- [ ] Type "track my request" or "status of my reservation" → the reply says the
      chatbot cannot check status and points to My Documents and the Barangay Hall.
      Type a real reference code → it does NOT reveal any request (normal fallback).
- [ ] Type "asdkjfh" (gibberish) → fallback response, not a crash/blank
      reply.

---

## Part B: Staff journey (continuing Part A's data)

Already partly done inline above (A6 doc request, A10 court reservation)
to keep one continuous story. What's left:

### B1. Verify the census submission
- [ ] As `secretary`: **Census Review** → find `qatest1`'s submission →
      open it → since it matches `qatest1`'s own existing record, confirm
      the side-by-side comparison shows against that record → choose
      **Verify & Merge** (update existing) → submission leaves the queue.
- [ ] **Input validation (2026-10, `includes/input-validation.php`)**: on the resident Census, BHW Intake, Resident Records edit and Register, each refuses with a clear message: a name with digits or symbols or over 50 characters; a date of birth before 1900 or in the future; a contact number that isn't a Philippine mobile (e.g. `abc`, `12345`) or landline; a government ID number with odd symbols; religion/sitio/house/precinct over 50 characters; occupation over 255; a Register email over 50 characters or a username over 30 / with spaces. A mobile typed as `+63 917 123 4567` is saved as `09171234567`. Submitting a census for a person who already has one waiting (same name + date of birth) is refused, for the BHW and for a resident (a resident's own pending census is simply updated).
- [ ] **BHW household intake**: as `bhw` (Households now in the sidebar, view/add/edit but no archive) → Census Review → **+ BHW Intake** → pick a household → fill a member → **Save and add another member** → the form returns with the household, sitio and house number kept and "N added so far"; a second member → **Submit Census** (ends the household). As the Secretary, **Review** shows "Household set by the BHW"; **Verify & Merge** puts the resident in that household (Household Records → members).
- [ ] **Census Review list (2026-11, BHW feedback)**: no check boxes and no Verify clean ones button; the first name is a link and a click anywhere on a row opens its review; the BHW still sees **+ BHW Intake**.
- [ ] **Census Review page**: one **Place of Birth** row (for example "Lian, Batangas"); PWD, Solo parent, OFW and Out-of-school youth show **None** or a number, in the Submitted and Existing columns, counting the household's active members.
- [ ] **Blotter Records**: Status offers Active, Scheduled, Settled, Unsettled (default Unsettled = Scheduled + Active); columns are ID, Status, Date Filed, Complainant, Complainee, Reason; sort by Complainant and Complainee works. The Blotter Report offers the same four statuses.
- [ ] **Household Records**: Size offers Small, Medium, Large and Custom range (From and To, with a chip); Status has only Active and Archived; the member view has no Family column; the household form refuses an empty "How many people usually live" (marked with an asterisk).
- [ ] **Landing page**: after login every staff role (System Administrator, Chairman, Secretary, Health Worker) opens **My Profile**, with every menu group folded. The seal and name in the top bar, and "Back to the admin panel" on a 404, go back to it.
- [ ] **Staff My Profile (2026-11)**: as each staff role, My Profile shows the header card (initials or photo, role, @username, Staff since) and tabs **My Details** and **Security**, like the resident's. Security: a wrong current password is refused for change password, email and phone; a correct one changes it, shows a toast, signs out remembered devices and sends a notice to the old email (saved in `uploads/mail-preview/` locally). Change email: the code arrives at the NEW address and the email changes only after the code. Email and phone changes also email the Chairman. The Audit Trail has "Changed own password / email address / phone number from My Profile". Remembered Devices is on the Security tab and sign-out returns there. The resident's My Profile looks and works as before. Phone width and light mode read well.
- [ ] **Sidebar groups**: every staff page starts with the menu groups folded, and only the group holding the current page is open. Opening one folds the others. Nothing is remembered: after a reload, or on My Profile, all groups are folded.
- [ ] **Row click**: on Resident Verification and the Population, Gender List, Employment, Senior Citizen, Vaccination, Voter Status and Deceased reports, clicking anywhere on a row opens the record (the Audit Trail rows stay plain). The sidebar item reads **Dispute Settlement Records**.
- [ ] **Walk-in registration (G7)**: as the Secretary, Records → **Walk-in Registration** → fill in with a new email and username → tick both confirmations (the **Create account** button stays off until you do) → **Create account** → the slip shows the username and a temporary password once; reload the page: the password is gone. The resident shows under Status **Approved**. Log in as that resident with the temporary password and the emailed code → you land on **Choose your own password**; any other portal URL sends you back there; the temporary password is refused as the new one; a valid new password lands on My Profile, and the old one no longer logs in. A duplicate username or email is refused. Register someone whose name matches a census record with no account: the form stops and lists that record, **Create account** stays off until one is chosen, choosing it keeps the birth date and sitio and adds no second row in Residents, and "None of these" creates a new record. As the BHW and as the Administrator the menu item and `modules/admin/walk-in-registration/` are not available (403). Census: as the BHW, Field Work → a household → a member without an account shows **Set up account** (a member with one shows "Has an account"); the form is prefilled, the button stays off until both boxes are ticked; for a member under 18 the guardian's name is required, and the slip then works as above. Run `migrate-resident-walkin.php --apply` first (it adds the guardian column too). The Secretary sees no Set up account button. Intake lookup: Field Work → a household → **Add a member who is not listed** → the page opens on a search of that household's members; typing filters them; picking someone without an account offers **Set up account** and **Just update census details**, picking one with an account says so; **Add person and create account** needs birth date and gender, shows the guardian field for a birth date under 18, creates the person in the household with an account (check Residents and the Household view), and refuses a name already in the household; **Add through the census form only** opens the form in sections: pinned to a household it shows the household header with no picker, sitio or postal code, and the green button is Save and add another member, with Finish household beside it; opened from the menu it shows the picker and Submit Census. Save and add another member returns to the form, not the search. On a phone (390px) the two main buttons stay pinned to the bottom of the screen while scrolling the intake form and the Field Work household screen, with Cancel after the form. The form opens with a one-line note about required fields, "Which family" is a Family 1 to 9 select, and the ID photo help is two short lines. The resident's own census page (`modules/resident/survey/`) only gets the shorter photo help. Required in the BHW form: Place of Birth, Highest education reached, Role in the family (when a household is pinned or picked) and Employment status from age 15 all show a red star, and leaving one out is refused with a clear message (a 5-year-old needs no employment status; "No formal education" is accepted). Voter status shows its star from age 18. After a refused save the page scrolls to the list of problems, marks every field the server refused, and keeps what was typed. The old "Adding members of one household" banner is gone; the household card shows how many were added this visit. Audit Trail has both entries. Run `migrate-resident-walkin.php --apply` first on each database.
- [ ] **Resident Records has no Add (2026-11)**: as the Secretary and the Chairman, Records > Residents shows no **+ Add Resident** button; `modules/admin/residents/form.php` without `?id=` answers 404; Edit, View, Weed and Archive still work. Role Permissions shows Residents with View, Edit, Archive, Weed and Detail, no Add.
- [ ] **Walk-in fee and counter payment (2026-11)**: Settings > Fees & Validity has a **Walk-in documents** row (₱10 per copy by default); change it and save. Walk-in Issuance: the document list shows no prices, there is no waiver box or reason field, and **Amount to collect** is plain text that cannot be clicked or tabbed into; it shows the walk-in fee × copies and changes as Copies changes. With **Cash** the button is Issue & Print and works as before. Choose **E-Wallet**: the button reads **Show payment QR**; confirm and a page shows a QR code, the amount and Open the payment page (the PayMongo page offers only GCash, Maya and GrabPay). **Bank Transfer** offers only BPI, UnionBank and Landbank. Pay in test mode: the page updates by itself to Payment received with a **Print** button for the numbered copies, and Revenue shows the method used. **Cancel payment** on an unpaid one archives it and nothing is issued. Run `php scripts/migrations/migrate-default-fees.php --apply` to set ₱50 per document, ₱100 for the court and ₱10 per walk-in copy.
- [ ] **Rejection reasons**: Settings → **Rejection Reasons** → add, rename, reorder and archive a reason. Resident Verification → open a Pending registration → the quick-pick buttons match the list; tap one, edit it, **Reject** → the resident gets an email with that reason (or the saved preview in `uploads/mail-preview/` when mail is not configured) and sees it on login.
- [ ] **Required fields (G1)**: on the resident Census and BHW Intake, leave Gender, Civil status or Sitio empty → the browser blocks the submit and the server refuses with "Please choose a gender / civil status / sitio". Religion (type or choose; **None** for a newborn) and Nationality are required there and on Resident Records edit. Voter status is required once the date of birth makes the person 18 or older (the label gains a red *), and Precinct number once Voter status is Registered; a child leaves both blank. My Household needs Civil status; Resident Records edit needs Civil status. Walk-in with a typed-in applicant needs Date of birth, Sitio and Civil status, plus Sex for a Clearance or Barangay ID; picking a resident from the search fills these from the record.
- [ ] **Postal code (G4)**: Resident Records edit shows Postal Code; "42" or "abcd" is refused ("Postal code must be 4 digits"); the resident's View page shows it. Census and BHW Intake also prefill 4216, and Verify & Merge keeps it. Issue a Barangay ID: the card's address ends "Lian, Batangas 4216".
- [ ] **Vaccine date and brand (G5)**: Resident Records edit: the Date and Brand boxes appear once a vaccinated status is picked and hide for Not Vaccinated or blank; a future date, a date before 2020 or an unknown brand is refused; saving a resident as Not Vaccinated clears both. View shows Latest dose and Vaccine brand. Reports → Vaccination has the two new columns and a Vaccine brand filter (More filters), and the CSV export has them.
- [ ] **Civil statuses (G2)**: Settings → **Civil Statuses** lists Single, Married, Widowed, Separated, Annulled (no Divorced). Add "Live-in", rename it, reorder it, archive it; a duplicate is refused. Residents, the census, My Household, walk-in documents, Barangay Employee and the report filters offer exactly the active list. Rename "Live-in" after giving a resident that status: the resident's record shows the new name. A resident whose status was archived keeps showing it until edited, and must pick an active one to save.
- [ ] **Religions (2026-11)**: Settings → **Religions** lists the ten starting religions. Add "Methodist", rename it, reorder it, archive it; a duplicate is refused. The edit form of a religion in use says how many records have it. The census, Resident Records, Barangay Employee and BHW intake show the same drop-down with **Other (please specify)**: choosing Other shows a text box that must be filled, and the typed text is what is saved (check the resident's record). Editing a record whose old religion is not on the list shows it under Other and saves it unchanged. Only the Chairman and Secretary see the menu item; the BHW and the System Administrator do not. Run `php scripts/migrations/migrate-religions.php --apply` first.
- [ ] **Court booking layout (T1)**: pick a date: choosing a start time makes the end box refuse anything earlier; both times filled shows the "Sat, Nov 14, 2:00 PM to 4:00 PM (2 hours)" line, and an end before the start shows the red message. The "Thursday, Nov 14, 2026" panel has no step bar; the checkout card at the end shows the date, the time line, the ₱ total, the agree box and the button (no Cancel button). The picked day is filled and ringed; reserved and closed days carry a cross at every width. My Reservations cards wrap on a 390px phone.
- [ ] **PayMongo checkout (G8)**: in test mode, file a paid document request and a court booking. The PayMongo page offers GCash, Maya, GrabPay and Card. Pay once by e-wallet and once by test card: Revenue Records shows `E-Wallet` / `Credit/Debit Card`, the request page and the acknowledgement email name the same method, and the document issues / the reservation confirms. A ₱20 to ₱99 fee can now be paid online. Re-send the webhook from the PayMongo dashboard: nothing is recorded twice.
- [ ] **Revenue Records (M1 to M6)**: columns are Service, Transaction ID, Ref Code, Particulars, Paid By, Payment Type, Amount, Transaction Date (no Status). IDs read `DOC-2026-000123` / `CRT-2026-000045`. A document row shows "Barangay Clearance, <purpose>", a court row "Court reservation, Nov 14, 2026, 2:00 PM to 4:00 PM" with a Refunded or Refund due tag when it applies. Searching a ref code, a transaction ID or part of a name finds the row. Payment Type filter lists Credit/Debit Card after the G8 migration. The total row still matches the filtered count.
- [ ] **ID screening, image checks (A3 phase 2)**: register with a normal sharp ID photo: it goes to the email code step. Upload a blank image, a tiny image (under 300 px) or a renamed text file: registration is refused with "We could not read an ID in this photo..." and no email is sent. A blurry, dark or very small (300 to 599 px) photo is accepted and, after the account exists, `id_screenings.verdict` is `Needs attention`. Registering twice with the same image: the second `checks` shows "Used before" as fail. A PDF is accepted and stored as `Not screened`. With `ID_SCREENING=0` nothing is screened and no row is saved; with `ID_SCREENING_BLOCK=0` the blank image is accepted but flagged. Registration still works if the `id_screenings` table is missing.
- [ ] **ID screening, text checks (A3 phase 3)**: with `TESSERACT_PATH` set, register with a clear photo of a (mock) ID of the chosen type and your real name: `checks` show C4 to C6 as pass. Choose a different ID type than the photo: C4 fails and names the type it looks like. Type a different last name: C6 fails. A photo with no text is refused. A resident with a census record and birth date whose ID shows that date: C10 passes; a different date: C10 fails. With `TESSERACT_PATH` blank, registration still works and C4 to C6 and C10 read "skipped". Registering a second account with an ID of the same number: C8 fails.
- [ ] **ID screening, measured results (A3 phase 5)**: `php docs/thesis/testing/id-screening-test.php` shows every acceptable photo as Looks valid and none refused, with and without Tesseract (needs GD with FreeType). Re-run after changing a threshold or a rule in `includes/id-screening*.php` and save with `--write`.
- [ ] **ID screening, staff side (A3 phase 4)**: after `migrate-id-screening.php --apply`, the Resident Verification queue shows an ID Check column and an ID check filter; filtering to Needs attention lists only flagged registrations; a registration made before screening shows "Not screened" or a dash. Open a review page: the ID Check card lists each check with Passed / Flag / Skipped and its note, and the census record with the same name and birth date (or "No resident in the census has this name"). For a PhilSys ID or a Voter's ID registration the hand-check step shows; pressing the button records "Checked by <name>" and one audit row, and the button is gone afterwards. It does not show for other ID types or after a decision. Before the migration is run, the queue and review page still open normally. Retention: `php scripts/cron/run-data-retention.php --dry-run` on an approved registration past the ID photo period lists it; after a real run the `id_screenings` row is gone with the photo, and a rejected registration past its period is deleted without a foreign key error. The Terms and Privacy Policy mention the automatic check and show "Last updated November 8, 2026".
- [ ] **Place of Birth block and household head-count (C3, C5)**: every form with a place of birth (Resident Records, Barangay Employee, Walk-in Issuance, Census, BHW intake) shows one "Place of Birth" label with the city box and the province list side by side; saving still stores both and a view shows "Lian, Batangas". Households form: "How many people usually live in this household?" saves a number from 1 to 60 (blank allowed, 0 and 61 refused) and the household view shows "People usually living here". Person forms say "Family number in the household". After `migrate-usual-residents.php --apply`.
- [ ] **Blotter fee (G10)**: Fees & Validity has a "Blotter" row (default ₱15.00) that saves and is audit-logged. Add a blotter and tick "needed the payment": the record view says "Paid, ₱15.00, <date>"; Revenue Records lists "Blotter", `BLT-<year>-<id>`, "Blotter filing fee (blotter #id)", the complainant, Cash, ₱15.00; the Audit Trail has "Blotter fee collected". Edit it and untick: the Revenue row disappears and the Audit Trail says "marked as not collected". Editing a paid blotter later keeps its original amount even if the fee setting changed. With the fee set to 0 the box is hidden on a new blotter. Run `migrate-blotter-fee.php --apply` first.
- [ ] **Automatic refresh (G11)**: open Resident Verification as staff in one tab; register a resident in another. Within about 45 seconds the first tab reloads itself with the new row and the bell count goes up. With a row checkbox ticked, or the cursor in the search box, it does not reload: a note "This page has new information. Refresh now" appears instead. Same for Document Requests and Court Reservations. As a resident with a request Awaiting Payment (or a reservation Pending Payment), pay in test mode: the page updates within about 15 seconds without pressing refresh, and the reservation still shows the "Updated" badge. Leave a staff list open for more than 30 minutes without touching it: the next check sends the tab to the login page (the background check must not keep the session alive). A flash message set in another tab is still there when you next open a page. **Server push:** with the staff list open, register a resident in another browser: the first tab reacts within a few seconds (not 45). In the browser's Network tab, `events.php?topic=...` stays open about 25 seconds and then reopens. Open more tabs than `SSE_MAX_CONNECTIONS` allows: the extra tabs get a `busy` event and keep working with the timed refresh. Set `SSE_MAX_CONNECTIONS=0`: no `events.php` request is made at all. Sign out in another tab: the stream request answers 401 and the page falls back.
- [ ] **Census status**: submit another census as the resident, then **Reject** it as staff with a plain reason → the resident's **Census** page shows **Not accepted** with "Reason from the barangay"; Verify one instead → **Approved**.
- [ ] **Census ID photo**: submit a census with a photo (resident online,
      and once as BHW intake) → the review page shows it next to the current
      photo → Verify **with** "I checked the ID photo" ticked → Resident
      Records shows the new photo and a new Barangay ID prints it. Repeat
      without ticking (or Reject) → the photo isn't used, and the file is
      gone from `uploads/survey-photos/`. Opening that folder's files
      directly → 403. A `.php` renamed to `.jpg` is refused on upload.

### B2. Revenue Records reflects the payment
- [ ] **Revenue Records** → the transaction from A5's payment (recorded
      by the PayMongo webhook when the document was issued) appears in the
      table → the **integrated total row** at the bottom
      of the table (not separate cards) includes it in both the count and
      the peso total.

### B3. Generate each of the 8 reports
- [ ] **Report printout layout**: **Print or save as PDF** on Population, Blotter and Household Composition shows the seal(s), a box with **Printed by** (name and
      username), **Role**, **Date and time**, **Total records**, **Filters applied** and **Breakdown**, the confidentiality note, a **No.** column, right-aligned numbers,
      one-line dates, a bold Total row (Household Composition), and **Prepared by** / **Noted by, Punong Barangay** lines at the end. More than 8 columns prints in
      landscape. Household Composition headers read "Without Mother or Female Guardian, With ..." (no "..." prefixes). Check page numbers in your own browser.
- [ ] Reports → **Population Report** → loads with data. **Print or save as PDF** opens the letterhead page in
      a new tab (compact columns, "Sorted by" line after you sort, no Email column); **Export CSV** offers
      **Data only** (first line is the column headings, opens cleanly in Excel) and **With report details**
      (letterhead, filters and totals above the data). Both CSVs keep every column. Each export appears in the
      Audit Trail as "(PDF)", "(CSV data only)" or "(CSV with details)". Press Escape or click away: the menu closes.
- [ ] Reports → **Gender List Report** → loads with data.
- [ ] Reports → **Voter Status Report** → loads with data.
- [ ] Reports → **Vaccination Report** → loads; the summary line counts
      fully / partially / not vaccinated / not recorded; each filter
      narrows the list; Export CSV works.
- [ ] Reports → **Employment Report** → opens on **Unemployed** only;
      choose **All** to see every status with its count; a Student or
      Retired resident is NOT in the Unemployed list; Export CSV works.
- [ ] **Census details (2026-10)**: Resident Records add + edit: set
      Employment Status, Highest Education and tick/untick each sector
      box → Save → reopen: the saved values show and an unticked box
      stays unticked. A BHW intake and an online census carry the same
      fields; on the census review page the sector flags read Yes/No.
      Verify a census **into an existing resident** that was filed
      before these fields existed (or leave them blank): the resident's
      saved employment/education/flags are NOT blanked.
      A BHW gets 403 on both new reports (not granted by default).
- [ ] Reports → **Senior Citizen Report** → loads with data.
- [ ] **Weeded accounts cannot sign in**: mark a resident with a portal account **Deceased** (or Moved Out) → the resident login shows "User not found or incorrect
      password." with the right password too, by username and by email, the same message as for an unknown account or a wrong password; **Forgot password** gives
      the usual reply and sends no code; a session already open is cut off within a minute; remembered devices are signed out and unused codes cleared (Audit Trail: "Logged
      out ... remembered device(s)"); the Audit Trail shows "Failed login on a Deceased account (refused)" for the attempt (Exports and views / logins filter). **Restore to Active**
      → the resident can sign in again.
- [ ] Reports → **Deceased Residents Report** → loads (may be empty if
      no seeded weeded residents, that's a valid pass, not a bug).
- [ ] Reports → **Blotter Report** → loads with data.
- [ ] **Blotter reasons**: Settings → **Blotter Reasons** → add "Loud karaoke", rename it, reorder it; adding "Other" or a duplicate is refused. **Blotter Records → + Add** shows a
      required **Reason** drop-down (the active reasons plus Other); choosing Other shows a text box. Saving with no reason is refused. The Blotter list
      and report show a **Reason** column. Rename or archive a reason → blotters already filed keep their wording; an older blotter opens with "Other" and its
      old title. The BHW and System Administrator get 403 on the settings page.
- [ ] **View pages**: on Residents, Blotter Records, Dispute Settlement Records, Barangay Employee, Households and Announcements, tick a row → **View** → the whole
      record shows read-only, with **Edit** only for roles that may edit. A report's first-name cell and a household's member names open the
      resident's View page. Audit Trail (filter Exports and views) shows "Viewed ... record #id" for residents, blotters, disputes and employees.
      As the BHW: a household's Members page links to the resident's View page; the Residents list, Blotter and Barangay Employee stay 403. The
      System Administrator gets 403 on every View page.
- [ ] Report columns (data minimisation): Gender List shows only name, DOB, age and gender; Voter Status shows name, DOB, age, precinct and
      voter status; Senior Citizen no civil status or voter status; Deceased Residents no cause or place of death; Blotter Report no
      description. Open the column picker → tick one → it appears. **Export CSV** still has every column.
- [ ] Revenue shows no payer name and searches by ref code; Issued Documents no purpose, copies or amount; Resident Verification no email;
      a household's member list no contact or occupation; Court Reservations no purpose; Residents no contact.
- [ ] **Dispute Settlement** (Records menu), as the Secretary: **+ Add** with the complainant, complainee, title, description, status and date → saved and listed; **Edit** it to Settled → it leaves the default Open list and shows under Settled; search by name or title; **Archive** it. The Chairman has the same access; the BHW and the System Administrator get 403. A Barangay Clearance is NOT blocked by an open dispute settlement.

- [ ] **Report layout (2026-10)**, on any report: the page shows its title and total; a filter shows a
      removable chip (click the x: the filter drops); a column header sorts the whole report (try Age, DOB,
      Name; page 2 follows the same order); **Columns** shows Email (Population, Gender List, Voter Status) and
      the CSV export still has every column; names read "Last, First M."; age 60 to 20 (or a start date
      after the end date) shows a red message and is not applied; on the Employment report the chip's x and
      Clear both show everyone; on a phone the table no longer wraps names or dates.

- [ ] **Report navigation (2026-10)**: each report shows "Reports > <name>" above its title and has no Back
      button. As Secretary or Chairman, click a name on the Population Report (also after sorting, and on page 2):
      Resident Records opens for that same person. On the Audit Trail, a "Resident #N" actor opens that resident;
      as the System Administrator the Audit Trail has no links at all.
      The **User type** filter (Staff, Residents, System) narrows the list and shows a "User type: ..." chip; each row has an Activity tag;
      entries sit under a day heading; at phone width each entry is a stacked card with no side scrolling.

- [ ] **Report filters (2026-10)**: on the Population Report change Gender (the list updates at once, no Apply
      click), type in Name or the Age boxes (it updates about a second after you stop), then sort a column and
      change a filter: the sort stays. Try Age group, Employment, Education and Sector; each shows a chip and the
      count matches Resident Records. Senior Citizen: Voter Status, Civil Status, Sector. Deceased: Cause of death.
      Audit Trail: Action "Everything except logins" hides the login rows; Search "resident #1" finds only
      matching rows; CSV and PDF exports follow the same filters.

### B4. Audit Trail shows everything above
- [ ] Reports → **Audit Trail** (as `secretary` or `chairman`, NOT
      `admin`, see Part C) → filter by date = today → confirm entries
      exist for: resident approval (A3), the document request (A5:
      "Submitted ..." by **Resident #n**, "Payment confirmed; issued ..."
      by **System**, each "Printed copy ..." by the resident), court
      reservation Approve (A10), census Verify & Merge (B1), and the
      announcement post (A11). The filter bar has **Search**, **Activity**,
      **User type**, **Staff** and **Period** (the User type filter, which replaced the removed Actor type filter, was added back in 2026-11).

---

## Part C: BHW boundary check

- [ ] Log in as the seeded BHW → sidebar shows **only Census Review**
      (no dashboard, no other items).
- [ ] Direct-URL test, while logged in as `bhw`, manually navigate to
      each of these; every one must **403**, not silently show data:
  - [ ] `modules/admin/residents/index.php`
  - [ ] `modules/admin/document-requests/index.php`
  - [ ] `modules/admin/revenue/index.php`
  - [ ] `modules/admin/reports/population.php`
  - [ ] `modules/admin/reports/audit-trail.php`
  - [ ] `modules/admin/users/index.php`
  - [ ] `modules/admin/permissions/index.php`
  - [ ] `modules/admin/utilities/backup-restore.php`
  - [ ] `modules/admin/document-settings/index.php`
  - [ ] `modules/admin/barangay-settings/index.php`
- [ ] Open `qatest1`'s census submission from B1 (now merged, so open any
      *other* Pending one, or a fresh test submission) as `bhw`, the
      page loads read-only, **no Verify & Merge / Reject buttons** (a BHW
      collects, only Secretary/Admin finalize, this is the Phase 11 H1
      fix, re-confirm it's still true).
- [ ] Log in as `admin` → confirm 403 on the SAME record-module list
      above (residents, document-requests, revenue, reports except Audit
      Trail), the "not a super-user" boundary, separate from BHW's but
      worth re-checking in the same pass. `admin` SHOULD reach System
      Users, Role Permissions, Backup & Restore, and Audit Trail.

---

## Part D: Cross-resident isolation

Need a second resident account, only one is seeded, so
use that one as `resident2` below, or register another and verify it.

- [ ] Note `qatest1`'s document request id from its tracker URL
      (`view.php?id=N`).
- [ ] Log in as `resident2`, edit the URL to that same
      `document-request/view.php?id=N` → blocked (404-style, must NOT
      show `qatest1`'s request details).
- [ ] Same test on `qatest1`'s census submission's implicit id, as
      `resident2`, check the "My Reservations" section at the bottom of
      `court-reservation/index.php` and confirm it only ever lists
      `resident2`'s own reservations, never `qatest1`'s confirmed one from
      A10, regardless of any id guessing on that page.
- [ ] Try opening `qatest1`'s copy as `resident2` via
      `document-request/download.php?id=N&copy=1` → blocked, not
      printable. A POST to `controller.php?action=print_copy&id=N` as
      `resident2` is refused the same way (no copy is used up).

---

## Part E: Newer modules

- [ ] **Place of birth is two fields** (City/Municipality text + Province
      dropdown) on: Resident Records add/edit, Officials add/edit (as
      `chairman`), Walk-in Issuance (when typing someone in by hand),
      the resident Census, and BHW intake. (The resident Document Request
      form shows place of birth read-only from the verified record.) Save one with "Tuy" / "Cavite" → My Profile shows
      "Tuy, Cavite"; a released document prints "Place of birth: Tuy,
      Cavite"; choosing "Outside the Philippines" prints "City (outside
      the Philippines)".
- [ ] As `secretary`: **Document Fee Settings** → change one fee by ₱1 →
      **Save changes** → success message → **Audit Trail** shows the
      exact old→new values → change it back the same way (also logged).
- [ ] As `admin`: try to reach `document-settings/index.php` directly →
      403 (pricing is a Chairman/Secretary decision, not Admin's).
- [ ] As `secretary`: **Barangay Settings** → change the contact phone
      number → **Save changes** → open the public **About** page → new
      number shows there.
- [ ] Change the court opening/closing hours → set open time later than
      close time → blocked with a validation error before saving.
- [ ] Public **Privacy Policy** and **Terms of Service** pages (footer
      links, every resident page) load with no login required.

### Announcement rich-text formatting (`docs/ANNOUNCEMENTS_FORMATTING_PLAN.md`)
- [ ] As `secretary`: **Announcements** → **New Announcement** → use every
      toolbar button (bold, italic, underline, H3, blockquote, ordered
      list, bullet list, link) → **Save** → confirm each renders correctly
      on the resident detail page (`announcements-view.php`), and the
      grid excerpt shows plain text with no literal tags.
- [ ] Open that same announcement in **Edit** → confirm the list/heading/
      link all still show correctly in the editor (not flattened to plain
      paragraphs) → save without changes → confirm the resident view is
      unchanged.
- [ ] Open an announcement posted *before* this feature shipped → confirm
      its line breaks still render correctly (legacy plain-text fallback,
      not raw HTML).
- [ ] Attempt an XSS payload, either paste `<script>alert(1)</script>`
      into the editor, or (more thorough) POST it directly to
      `controller.php?action=add` bypassing the toolbar, confirm the
      saved `announcement_desc` has no `<script>`, no `on*=` attributes,
      and no `javascript:`/`data:` link hrefs.

---

## Part K: Document request revision, staff side (`docs/plans/DOCREQ_REVISION_PLAN.md`)

- [ ] **Walk-in Issuance**: search Resident Records → pick someone →
      details fill and lock → document, purpose, 2 copies → amount =
      fee × 2; change it or tick **Waive the fee** → a reason is required
      → **Issue & Print** → COPY 1 OF 2 / COPY 2 OF 2 on separate pages →
      listed under **Issued Documents** (filter Issued: Today) → open it → **Reprint (new copy)** prints "Reprint, Copy 3".
      Revenue shows the amount collected with Cash.
- [ ] The same walk-in shows read-only in that resident's My Documents
      (no download).
- [ ] **Issued Documents** → open the walk-in → **Revoke** with a reason
      → its QR codes and ref code show **"Revoked: not valid"** on the
      verify page; no Reprint; no Archive button on issued documents.
      **Revoke & re-issue** on another one opens Walk-in Issuance with the
      details filled in.
- [ ] As a resident, print an issued online document 4 or more times →
      no limit message and no "Copy" wording on the resident side; staff see
      the count on the document's detail page.
- [ ] **Settings → Document Purposes**: add, rename, reorder, archive; an
      archived purpose disappears from both request forms; issued
      documents keep their wording.
- [ ] **Fees & Validity**: type ₱50 for a document → its tag turns
      **Walk-in only** before saving; set the court fee under ₱100 → **Booking
      off**; pick a validity preset and **Custom…** → the save bar counts
      both → **Save** lists old → new in the confirm dialog → saved and in
      the Audit Trail. Leaving the page with unsaved edits warns.
- [ ] **Barangay Settings → Punong Barangay signature** (as `chairman`):
      upload a PNG signature + change the name → the preview updates →
      **Save** → a newly issued document (walk-in or online) prints the
      signature over "HON. NAME". Reprint a document issued **before** the
      change → it still shows the old name/no signature.
- [ ] As `secretary`: the signature card is read-only; the contact,
      seal and court cards still save. Forging a `signatory_name` POST
      as secretary changes nothing.
- [ ] **Letterhead seals**: upload a barangay and a municipal seal → they
      appear left/right on every printout. Opening
      `/uploads/document-images/<file>` directly → 403.
- [ ] Upload a `.php` renamed to `.png`, or a 3 MB image, as a seal or
      signature → rejected with a message, nothing saved, typed values kept.
- [ ] **Printouts**: issue one of each document → the three certificates
      print as one A4 page each (TO WHOM IT MAY CONCERN, the right wording,
      issue line, signature, ~2 cm QR in the bottom strip; no blank second
      page). The Barangay ID prints front + back at card size; measure it:
      85.6 × 54 mm at 100% scale. Its QR scans from a phone.
- [ ] Barangay ID for a resident **with** a Resident Records photo → the
      photo is on the card; **without** → "Affix 1×1 photo here" box.
- [ ] Barangay ID requires an emergency contact (online and walk-in); the
      other three documents don't ask for one.
- [ ] Add an **Active** blotter with the respondent named like a test
      resident → online, Barangay Clearance is greyed out "request it at the
      barangay hall"; Walk-in Issuance stops with the case numbers and only
      issues after ticking the "different person" confirmation (the Audit
      Trail entry names the blotter case #). Settle the blotter → online
      works again, and walk-in issues with no confirmation.
- [ ] As `bhw`: Walk-in Issuance, Issued Documents, `resident-search.php`
      → 403. As `admin`: same.

---

## Part L: Court reservation revision (`docs/plans/COURT_REVISION_PLAN.md`)

Run after A9/A10 with `qatest1`'s confirmed booking, as `secretary`.

- [ ] Open the booking → **Reschedule** → pick a time that overlaps
      another booking → refused. Pick a time outside court hours →
      refused. Pick a free time on a date further ahead than residents
      can book → accepted; the reschedule history lists it; `qatest1`
      sees "was moved to …" + **Updated** and the old → new dates (not
      the staff reason).
- [ ] Reschedule again, **The resident** asked, for a booking less than
      3 days away (or a second resident request) → the page lists why
      it's outside the policy and refuses until **Exception for a valid
      reason** is ticked.
- [ ] **Cancel** with a reason → status **Cancelled**, **Refund due**;
      the slot is free on the calendar again; the staff bell shows
      "1 refund owed"; the list's red notice links to it; `qatest1` sees
      the reason and "the barangay will contact you".
- [ ] **Record refund** with a future date → refused; with today and a
      note → **Refunded**; `qatest1` sees "Refunded on …"; **Revenue
      Records** still lists the payment, marked **Refunded**, total
      unchanged.
- [ ] **Blocked Dates** → block a day that has a confirmed booking → the
      message says how many are on it; the "Reservations that day" link
      opens just those.
- [ ] Late payment: let a booking's payment window lapse (it shows
      **Expired**), then pay its PayMongo link → it becomes **Confirmed**
      if nobody took the time; if someone did, it stays Expired with
      **Refund due**.
- [ ] **Full reservation policy (T2)**: after picking a date on the Court Reservation page, the whole policy appears only in the dialog opened by **Continue to payment** (scroll-to-the-end lock on **I agree and pay**). After one agreement in the session, the next booking shows a short reminder of the key terms (with **Read the full policy**) instead; every booking still stores its own agreement time, and the full text returns if the policy wording changes. "Read the policy" under My Reservations opens the same text. The Terms and the FAQ answer "Can I cancel or get a refund?" use the same wording.
- [ ] **Terms of Service** section 3 shows the court reservation policy;
      **Barangay Settings** → change the reschedule notice days → the
      policy text on the booking form, My Reservations and Terms changes
      with it.
- [ ] Audit Trail: "Payment confirmed; confirmed court reservation …"
      (System), "Rescheduled / Cancelled court reservation #…", "Recorded
      refund for court reservation #…" (staff), "Booked court reservation
      #…, accepted the reservation policy" (resident).

---

## Part F: Backup & Restore

**Run this LAST.** Restoring overwrites the entire database, if you
back up before Parts A–E, restoring later erases all of that test data.
Do it in this order so only the one throwaway change gets reverted:

- [ ] As `admin`: open **Backup & Restore**. The header has **Backup Now**;
      the status strip shows Schedule and Next backup (green when the newest
      backup is recent, amber when overdue, red when none or no key).
- [ ] **Backup Now** → a new backup row appears under **Backup history**
      (Date, Backup tag, File, Made by; note its name/timestamp).
- [ ] **Automatic backups** form: pick a different "How often" and a new
      "Scheduled backups to keep" (1 to 60) → **Save schedule** → "Backup
      schedule saved", the form shows the new value and the status strip's Next
      backup follows it, and the Audit Trail has a "Backup schedule ..." row. Saving again with
      no change says "The schedule is unchanged". A retention of 0 or 61 is
      refused. Choosing Off shows a one-line hint; typing a keep-count below
      the scheduled backups on disk asks "Delete older backups?" first.
      **Restore Now** stays disabled until the confirm box is ticked.
- [ ] The new row has a **Download** button; scheduled and pre-restore
      safety rows carry their tag. On a phone width each row is a stacked card.
- [ ] Make one small, obviously-reversible change, e.g. archive a
      random test blotter entry, or edit Barangay Settings' phone number
      to a junk value.
- [ ] In the **Danger zone**: step 1 choose the backup file just created,
      step 2 tick "I understand this replaces all current data", step 3
      **Restore Now** → confirm the "this will overwrite the entire database"
      prompt.
- [ ] Confirm the throwaway change from the previous step is reverted
      (blotter un-archived / phone number back to what it was).
- [ ] Confirm everything from Parts A–E is still present (residents
      table still has `qatest1`, the document request/survey/reservation
      are all still there), restoring the backup taken *after* those
      steps should not have touched them.
- [ ] Check Backup history (the `backup_logs` table) shows both the manual
      backup and the automatic pre-restore safety backup Restore always
      takes first.

---

## Part G: Data retention (run on a THROWAWAY copy of the database)

Real deletions can't be undone. Copy the DB first (phpMyAdmin → Export,
then import into e.g. `census_retention_test`), point `.env`'s `DB_NAME`
at the copy, and set `DATA_RETENTION_ENABLED=1` there. Point it back
when done.

- [ ] `php scripts/cron/run-data-retention.php --dry-run` lists a count per
      rule and changes nothing (re-run: same counts).
- [ ] `php scripts/cron/run-data-retention.php` → "run complete" with the
      same counts; running it again says "Not due yet"; `--force`
      again → all zeros.
- [ ] Audit Trail (as `chairman`): one "Data retention: ..." row per
      record by user `system`, no names/emails/phone numbers in them,
      plus one "Data retention run" summary row.
- [ ] An issued request older than 30 days (counted from its issue
      date): staff view shows "Erased (data retention)" for
      DOB/POB/email/contact/purpose and no Reprint / Print button; every
      copy's QR still verifies with the original issue date.
- [ ] Same request as the resident: no **Print** button ("The printing
      period for this document has ended ..."). A document issued under
      30 days ago shows "Your details are erased on ..." in Dates.
- [ ] An online request left **Awaiting Payment** (never paid) or
      cancelled more than 30 days ago is deleted; one with a payment on
      record is kept.
- [ ] Resident Verification → a resident decided over 30 days ago: ID
      photo says "Erased under the data retention
      policy"; ID type / decided-on date still shown.
- [ ] Revenue Records totals unchanged; confirmed court reservations and
      anything with a payment still present.
- [ ] Privacy Policy → "How Long We Keep It" lists the same periods;
      Terms of Service section 6 links to it.
- [ ] **Settings → Data Retention** as `chairman` opens;
      as `secretary`, `bhw` and `admin` → 403, and the menu item isn't shown (2026-10-12 least-privilege review).
- [ ] **Fees & Validity** opens for the `chairman` only; the `secretary` gets 403 and no menu item but keeps **Document Purposes**.
- [ ] BHW resident page: shows only name, date of birth, gender, civil status, occupation, address, household, family role and employment/education/sectors,
      with no contact, email, ID number, voter, vaccination or photo; when its sitio belongs to another Health Worker, a resident of that
      household gives 404 and the Members page shows no link.
- [ ] Enter a value outside the allowed range (e.g. 3 for released
      documents) → rejected with the range in the message; nothing saved.
- [ ] Lengthen a period (e.g. SMS log 90 → 120) → saved straight away,
      Audit Trail row "Data retention period changed: ... 90 -> 120 days".
- [ ] Shorten a period (e.g. released documents 30 → 10) → NOT saved
      yet; a red "Confirm" panel shows "N existing records would be
      permanently erased..."; that N matches
      `php scripts/cron/run-data-retention.php --dry-run` after confirming.
      **Cancel** → nothing saved. Repeat and **Confirm & save** → saved.
- [ ] After the change, Terms §6, the Privacy Policy, the resident's
      "Your details are erased on ..." date and the staff "Reprintable until ..." date all
      show the new period.

---

## Part H: Document validity (also safest on a throwaway copy)

Distinct from Part G: this is how long an **issued** document stays
valid for its purpose, not how long we keep its data.

- [ ] **Fees & Validity** page shows a "Valid for (months)" column
      alongside the fee for each of the 4 documents; `0` shows "Never
      expires"; min/max are enforced (an out-of-range value is silently
      not saved, same as an invalid fee).
- [ ] Lengthen Barangay Clearance's validity (e.g. 6 → 12) → saved
      immediately, Audit Trail row "Document validity changed: Barangay
      Clearance: 6 -> 12 month(s)...".
- [ ] Issue a NEW Barangay Clearance now (Walk-in Issuance) → its detail
      view and printed copies all show "Valid until" = issue date + 12
      months (the period just set).
- [ ] Now shorten Barangay Clearance back down (e.g. 12 → 3) → the
      document issued in the step above is **unaffected** (still valid
      for 12 months, not retroactively cut to 3); only one issued
      *after* this change gets 3 months.
- [ ] On a copy of the DB, backdate that document's issue date past its
      validity (`UPDATE document_request SET issued_at = NOW() - INTERVAL
      13 MONTH WHERE id = ...`; validity counts from `issued_at`, not
      `date_modified`) → staff view and the resident's own view both show
      an **Expired** badge next to "Valid until"; the public
      QR verification page (no login) shows **"Genuine, but expired"**
      (amber, not red/green) with the same date and an EXPIRED mark, not
      the plain "Genuine document" state and not "No matching document".
- [ ] A document type set to `0` (e.g. Barangay ID) never shows Expired
      no matter how old the request, "Does not expire" everywhere instead.
- [ ] This is independent of Data Retention (Part G): a request whose
      personal fields were already erased by retention still verifies
      and still shows its correct issue/valid-until dates (only the
      Purpose line goes blank). A document past its validity gets no new
      copies (the resident's Print and staff Reprint both refuse),
      but its existing copies still verify as "Genuine, but expired".

---

## Part I: One-time codes (OTP) (`docs/plans/OTP_PLAN.md`)

Needs working email (`MAIL_*` in `.env`) and accounts with real email
addresses. Use your own inbox.

**Registration**
- [ ] Leave any required Register field empty and tab away (name, contact
      number, username, password, ID type, ID file): "This field is
      required." shows under it and clears once filled. Required labels
      end in a red asterisk (also on the other forms).
- [ ] Register page (codes on): fill the whole form and press **Create account** → the **Confirm Your Email** page shows a
      masked address, and no resident row exists yet (check Resident Verification: nothing new).
- [ ] An email or username that's already registered → refused on the form, no code is sent.
- [ ] The email arrives with the code **in the subject**; the Resend button counts down 60 s.
- [ ] Wrong code → "That code is incorrect. 4 tries left."; right code → the register page says "Your email is confirmed.
      Your account has been created and is pending verification", and the registration now appears in Resident Verification
      with its ID photo.
- [ ] **Start over** (wrong email) clears the waiting details and returns to an empty form. Opening
      `register-confirm.php` directly with nothing waiting bounces to the form with a message.
- [ ] Wait over 30 minutes on the confirm page, then enter a code → "Your registration expired. Please fill in the form again."
- [ ] Finish registering → account is Pending as before; its `email_verified_at` is set.

**Resident login**
- [ ] Correct password → the popup switches to "Enter your login code",
      showing a masked address (m•••@gmail.com) and a resend countdown.
- [ ] While on the code step, opening a resident-only page in another
      tab still bounces to login (not logged in yet).
- [ ] Wrong code → "N tries left"; 5 wrong codes → locked out for 15
      minutes (the password step says so too).
- [ ] After the countdown: "Resend code" works; "Didn't get the email?
      Send by SMS..." appears only if the account has a mobile number;
      with no number, "Still no code? Visit the Barangay Hall..." shows.
- [ ] Right code with **Remember this device** ticked → logged in; log
      out and back in → no code asked.
- [ ] My Profile → Remembered Devices lists it; "Sign out" → next login
      asks for a code again.
- [ ] A Pending or Rejected account gets its usual message and no code.

**Staff login (every role, including System Administrator)**
- [ ] Correct password → `verify-otp.php` code screen; an admin page
      opened directly meanwhile redirects to the login page.
- [ ] Right code → logged in; Audit Trail shows "Login code sent
      (email)" and "Logged in (login code verified)".
- [ ] "Remember this device" works the same as for residents; My Profile
      lists and signs out the staff member's own devices.

**Section 8a: changed login details**
- [ ] As System Administrator, edit another staff member's email and/or
      password in Staff Accounts → the OLD email receives "Security notice: your
      Barangay Balibago, Lian login details were changed"; that account's remembered
      devices are signed out; Audit Trail: "Changed login details (...)
      of user #N; remembered devices signed out".
- [ ] Staff Accounts edit page → "Sign out remembered devices" works.
- [ ] **Add a user with a temporary password** (run `migrate-staff-notice.php --apply` first): at their first login (after the code) they
      land on "Before you continue", not the menu. Every other staff URL sends them back there. A wrong box, a short or mismatched
      password, or the temporary password again is refused; ticking the box and choosing a new password opens their page, and
      the Audit Trail shows both lines. The next login goes straight in.
- [ ] An existing account (before the migration) sees only the responsibilities notice once, no password fields.
- [ ] Reset a user's password as the administrator: that user must change it at next login. Resetting your own does not.
- [ ] Raise `STAFF_NOTICE_VERSION`: every staff member sees the notice again once.
- [ ] **Consent record** (run `migrate-consent.php --apply` first): register a resident; the Resident Verification review page and the
      resident's record show "Agreed to the Terms and Privacy Policy: Version 1" with the date. A resident registered before the migration shows
      "Before consent tracking". The Audit Trail has a "Registered and agreed ... (version 1)" line.
- [ ] Staff login page → "Forgot your password?": an unknown username gets the same answer as a real one; a wrong or replayed code is
      refused; a correct code and a new password work and clear any temporary flag.
- [ ] Editing your own account: the Role box is disabled with a note; a forged role change is refused. Archiving yourself is refused.
- [ ] With two administrators, bulk-archive ticking both: you are skipped, the other is archived. The last active administrator can never be archived.
- [ ] The Chairman receives a "Staff account change" email for: add, role change, email change, password set by the administrator,
      devices signed out, archive. The person the change is about is not sent that notice.
- [ ] Resident Records: changing a portal account's email/mobile number
      → same notice to the old email + devices signed out; the
      "Portal Login: Remembered Devices" box shows the confirmed date.
- [ ] `php scripts/tools/reset-staff-email.php --username=<u> --email=<new>`
      → email changed, old address notified, Audit Trail row under `system`.

**Resident account recovery (2026-10, `includes/account-recovery.php`)**
- [ ] Login popup / mobile login page show **Forgot password?** →
      `forgot-password.php`, a three-step page (**Find account, Enter code,
      New password**) with the current step highlighted. Enter your username
      or email → "If an account matches, we emailed a 6-digit code..." and
      the code step appears. A made-up username shows the **same** message
      and step.
- [ ] Code step: "We sent a 6-digit code to ..." names the address masked
      (`j***@example.com`) when an email was typed, and "the email address on
      your account" when a username was typed (never the real address behind a
      username). Six boxes: typing moves forward, Backspace moves back, pasting
      the code fills all six, and the sixth digit submits by itself. "The code
      expires in m:ss" counts down; **Send a new code (in m:ss)** is disabled
      until the minute is up. With JavaScript off, a single code field is shown.
- [ ] Wrong code → "incorrect or has expired" and the code step stays; the
      new-password step cannot be reached without the right code (posting
      `action=reset` directly → "This reset timed out"). Right code → the
      **New password** step: the "At least 8 characters" line ticks and a Weak /
      Okay / Strong bar follows the typing; the eye icon shows the password;
      under 8 characters → refused; valid password → "Password changed" with a
      **Log in** button; the old password no longer works, the new one does.
- [ ] The old email receives "Security notice: your ... login details were
      changed"; remembered devices are signed out (next login asks for a code).
- [ ] With SMS on (`SMS_ENABLED` not 0): the code step shows **Text the code to my
      mobile number instead** → "If your account has a mobile number, we
      texted a code"; the text arrives and works the same as the email code;
      a made-up username and an account with no number get the identical
      message. With `SMS_ENABLED=0` the link is not shown.
- [ ] **Send a new code** works (once a minute); 5 wrong codes → locked
      out for 15 minutes; **Use a different account** returns to step 1. Reloading the code step keeps the countdowns correct (they come from the server, not from the page).
- [ ] My Profile → **Security → Change password**: wrong current
      password refused; same password refused; a valid change shows a success
      message and sends the notice email.
- [ ] **Change email address**: current password + a new address → a code
      goes to the **new** address; the profile still shows the old email until
      the code is entered; right code → email changes and the old address
      gets the security notice; an address already used by another account
      is refused; **Cancel this change** drops it.
- [ ] After changing the email, log out and back in with the new address
      (and the login code arrives there).
- [ ] **Change phone number** (Security tab): wrong current password refused; a malformed number ("123", letters)
      refused with the format message; the same number refused ("already your phone number"); a valid number
      saves, the Details tab shows it, the old email gets the security notice and remembered devices are signed out.
      The **Change** links next to Email and Phone number on My Details open the right fold.
- [ ] **My Profile redesign (2026-11)**: My Details shows only filled fields plus one "Not on record: ..." line per
      group (no "Not provided" rows); every group has a chevron and starts open, also at 390px; Government ID and
      voting and Health are masked, **Show details** reveals the whole group and it hides again after 15 seconds.
      Every group is a card with a tinted title band; sensitive groups show a lock; the Verified chip is pale
      green (not white on green); "Change" links are readable in both light and dark mode; there is no banner above
      the groups. Notifications: each switch reads On or Off, **Save preferences** is disabled until one changes, a hint says
      "You have unsaved changes.", and leaving the page then asks first. No horizontal scroll at 390px.

**Off-switch**
- [ ] `.env` `OTP_ENABLED=0` → logins skip the code, registration has no
      email-confirm box. Set it back to blank afterwards.

## Part J: Registration location check (removed 2026-11)

The location check was removed per the defense panel. Check instead that the Register page has no location section, that
Resident Verification has no Location column, and that Review shows no map.

## Part M: Household roster, reports and the quarterly CBMR (`docs/plans/CENSUS_FIELDS_PLAN.md` section 7)

Run `php scripts/migrations/migrate-roster-fields.php --apply`, `php scripts/migrations/migrate-cbmr.php --apply` and
`php scripts/migrations/migrate-permissions.php --apply` first. The save actions below were tested with
scripts, not by clicking, so this is the real click-through.

### M1. Roster fields
- [ ] Resident Records add/edit shows **Position in the Family** and **Family Number**, and the
      education list has undergraduate/graduate levels.
- [ ] Give a household a **Head**, then make a second resident of the same household a Head
      → blocked with "already has a head". Set the first one Deceased or archive them → now allowed.
- [ ] A resident whose education was saved before the split shows it as "(older entry: please update)" and
      saving the form without touching it keeps it.
- [ ] BHW intake with a household pinned and position **Head**, when it already has a head → blocked
      at intake.
- [ ] Households add/edit has **Toilet / Water source / Garbage disposal**; the "last updated" date
      only changes when one of them changes. Members page shows Position and Family.

### M2. Household Composition and Educational Attainment reports
- [ ] As Secretary, BHW and Chairman both appear under **Reports**; the System Administrator gets a 403.
- [ ] Household Composition: **By sitio** has a Total row; **Each household** lists households and a household with
      nobody's position recorded shows "No" and is counted under Not Yet Classified, not as "without a mother".
- [ ] Print shows the total row; **Export CSV, data only** does not.
- [ ] Educational Attainment: columns are only name, age, education, sitio, contact; the education, age and sitio
      filters work; an export appears in the Audit Trail.

### M3. CBMR (quarterly)
- [ ] As BHW, **Reports > CBMR**: start the current quarter; the bell shows a CBMR item when the
      last finished quarter is not submitted.
- [ ] Counted lines (population, houses, toilet/water/garbage, age and sex) are not editable; typed totals are.
- [ ] **Save draft** keeps the numbers; **Submit report** with a blank total lists what is missing and keeps what you typed.
- [ ] Submit with every total filled: the report locks, is marked **Late** if past the due date; **Enter totals**
      is gone; the BHW sees no Reopen box.
- [ ] As Chairman or Secretary, **Reopen** needs a reason (5+ characters), returns it to a draft, and the
      Audit Trail shows the reason. Submitting again freezes new counted figures.
- [ ] **Print** opens the print dialog with the letterhead; the Audit Trail logs it.
- [ ] Barangay Settings > **CBMR** changes the due days and the list/bell follow it.
- [ ] The System Administrator cannot open the CBMR pages.

### M5. Portal roster: My Household (resident side)
- [ ] As a verified resident linked to a household, the sidebar has **My Household**; the page names your household and
      offers the form. A resident who is not verified, or has no household, sees a clear message instead.
- [ ] If the household has a recorded Head who is someone else, you are told only the head can add members.
- [ ] Send a member: you land on the **Reports sent** tab and it appears there as **Waiting for review**. Sending the
      same name and date of birth again is refused. A second Head is refused when one is already recorded.
- [ ] **Design review (2026-11)**: two tabs above the title, **Report a person** and **Reports sent** with a count (the
      tab shows "You have not sent any reports yet." when empty). The form is three numbered cards in the same column
      as the title; empty required fields turn red with a message ("Enter their first name.") and the first is
      focused. A resident who cannot report sees one notice and no tabs. On a phone the **Send for review** bar stays at
      the bottom and no control is under 44px. Report cards show the name, role, a pale status chip, the dates, and a
      red reason block for **Not accepted**.
- [ ] The form never asks for an ID number, photo, voter details or any disability / health marker.
- [ ] As Secretary or BHW, the census queue shows the report as **Household report**; its review page says it was
      reported by a household member.
- [ ] Approving it as an update to someone already on file changes only what was reported: religion, voter details,
      ID number and the sector markers are unchanged. Approving as a new resident adds them to the household with the
      right position and sitio.
- [ ] After review, the resident's list shows **Approved** or **Not accepted** with the reviewer's reason.
- [ ] A **Not accepted** report shows a **Send again** button. It opens Report a person with that report's answers filled in and a note above; sending creates a new waiting report and leaves the old one as it was. A waiting or approved report has no button, and `?again=` with someone else's report id (or an approved one) shows an empty form.
- [ ] Switching off the Census e-service (Role Permissions) hides My Household too.
- [ ] Role Permissions layout: e-services card first, then Staff permissions. At phone width the
      Chairman / Secretary / Health Worker tabs pick which role's switches show (a dot on a tab
      means unsaved changes there); the search box does not submit the form on Enter; Reset to
      defaults is at the bottom and asks first.

### M4. Census rounds
Run `php scripts/migrations/migrate-survey-rounds.php --apply` and `php scripts/migrations/migrate-permissions.php --apply` first.
- [ ] As Chairman, **Census > Census Rounds** > schedule a round with a name and dates; scheduling a second
      one while it is open is refused. The Secretary and the BHW have no schedule form.
- [ ] On the round page the household list opens on **Not completed** and has no check boxes. Click a household to open its
      Field Work visit and press **Save and mark counted**: the progress bar, the per-sitio table and the household's "Counted"
      column update. **Remove counted mark** on that household's Field Work page undoes it.
- [ ] A household with no Head, or with members whose position is blank, shows that in the list.
- [ ] The BHW can mark but has no **Close round** button (the Head BHW does); the Chairman does too, and its
      confirmation names how many households are not yet counted.
- [ ] As Secretary, the round page and Census Rounds list have no **Start field work** button and no tick boxes to mark
      households. Opening `fieldwork.php?id=<round>` goes back to the round page with a message; a household opened from
      Census Review shows its checklist and waiting changes but no form, no "check with them" or "still update it" notes,
      and a back link to the round page. A direct POST of `controller.php?action=fw_save` or `action=mark` is refused (403).
- [ ] After closing, the round is read-only (no checklist, no mark buttons), shows "totals as of", and **Print** works.
      Edit a resident afterwards: the closed round's numbers do not move.
- [ ] The System Administrator cannot open Census Rounds.

### M4d. Sitio Health Workers in field work
Run `php scripts/migrations/migrate-sitio-bhw.php --apply` first on an existing database.
- [ ] As the Head BHW, **Census, Sitio Health Workers**: give a sitio to a Health Worker. The Secretary and a plain Health Worker see the list but no controls (403 if they post).
- [ ] As that Health Worker, **Start field work** opens on **Assigned fieldwork: Mine** (their sitios, with their name). **Everyone** shows the others' households with
      their owner's name; opening one shows a warning but still lets you edit.
- [ ] After **Save and mark counted**, the next household offered is one of your own.
- [ ] Open the same household as two people, change different facilities and save both: the second says the changes were
      combined. Choose different answers for the same one: nothing is saved and both answers are shown.
- [ ] Round page: a **Covered by** column shows the sitio's Health Worker, or Nobody.

### M4c. Near-duplicates and CBMR draft clashes
- [ ] In BHW Intake, enter someone whose name is spelled slightly differently from a resident with the same birth date.
      The entry does NOT appear in the Census Review queue: it appears under **Possible Duplicates** (the blue banner shows the count) with
      match **Similar**. Open it → **Not a duplicate** moves it to the queue; **Merge into the existing resident** (exact matches only)
      updates the resident; **Reject** needs a reason and the resident sees it. As the BHW the decision form is not shown. A resident editing
      their own census does not make it a duplicate of themselves. A decided entry's answers are cleared and it is deleted after the retention days.
- [ ] Entering the exact same person twice is still refused while the first is waiting.
- [ ] In Resident Records, add a person who looks like an existing one: refused with the names listed until you tick "This is a different person".
- [ ] Open the same CBMR draft in two browsers. Save a different line in each: the second save says the changes were combined.
      Type different numbers for the same line: nothing is saved and both numbers are shown. The draft shows who saved last.

### M4b. Sitios (managed list)
Run `php scripts/migrations/migrate-sitios.php --apply` first on an existing database.
- [ ] As Secretary, **Settings, Sitios** lists the seven sitios with household and resident counts. Adding a duplicate or a
      too-short name is refused. The BHW and the System Administrator get a 403.
- [ ] **Rename** a sitio: the message says how many records were updated, and Household Records shows the new name.
- [ ] **Hide** a sitio that people still use is refused; an unused one hides and **Show again** brings it back.
- [ ] Household, Resident, Officials, BHW Intake, Walk-in Issuance and the resident Census show Sitio as a drop-down.
      A record that holds an older name keeps it, shown as "(not in the list)".

### M4a. Field Work (BHW household visit)
- [ ] With a round open, **Census Rounds** shows **Start field work**. As BHW, the list shows cards grouped by sitio,
      opens on **Not completed**, and a house number or address search narrows it. Each card says what is missing.
- [ ] **Visit** opens one household: a "things left to fill in" checklist, toilet/water/garbage, and every active member
      with role, which family, highest education and work. On a phone width the fields stack in one column.
- [ ] Change a facility and press **Save**: it is saved at once. Change a member's education and press **Save**: the record
      does not change; one Pending BHW-Assisted submission per changed member appears in **Census Review**
      ("Proposed by a health worker during a household visit"), and approving it changes only the fields that were edited.
- [ ] Set a second **Head**: refused with a message, nothing saved. Saving the same member again while a change is waiting
      skips them and says so.
- [ ] **Save and mark counted** marks the household and opens the next one still to visit (a confirmation asks first
      if items are still open). **Add a member who is not listed** opens BHW intake with the household pinned and returns here.
- [ ] A closed round redirects to its results. The System Administrator gets a 403.
- [ ] As Secretary, a household with waiting visit changes shows them on its Field Work screen (old to new value) with
      **Approve the changes that are ready**; Census Review lists those households in a banner. A head swap proposed
      in one visit is approved together; a change that would leave two heads stays in Census Review. The BHW cannot approve.
- [ ] The CBMR draft shows "N of 35 totals still need a number" (it updates as you type) and "last quarter: N" under each box.
- [ ] Leaving the Field Work, CBMR, Household or BHW intake form after changing a field asks before discarding; saving does not.
- [ ] Hover a Reports menu item: a one-line description. Each report page shows the same line under its title.
- [ ] Forms say "Role in the family" and "Family number in the household" (Residents, BHW intake, Census, My Household), not "Position".
- [ ] **Resident top bar (2026-11)**: at 1536, 820, 640, 390 and 360px the bar is one 62px row and the page never scrolls sideways.
      The name reads "Barangay Balibago, Lian" (two lines at 360px). At 768px and up there is no menu button; the
      sidebar shows. At 600 to 767px the theme switch, an avatar-only profile button and **Log out** are in the bar and
      the menu button opens only the page links. Below 600px the bar has just the bell and the menu button; the menu
      lists the page links first, then an **Account** block (theme switch, username, Log out) with 48px rows; the chat
      bubble hides while it is open, and Escape closes it. Every bar control is at least 44px, the username shows as
      typed ("juan.delacruz"), and the bell's accessible label includes the unread count. The staff bar follows the next item.
- [ ] **Staff top bar (2026-11)**: at 1536, 820 and 390px the bar is one 62px row with the seal, "Barangay Balibago, Lian" and (from 768px) a "Records Management System" line; the brand opens the first page the role can use; the bell, theme switch, profile chip and Log out work; nothing scrolls sideways.
- [ ] **Staff menu behaviour (2026-11)**: with the saved menu settings cleared, a staff login opens the sidebar **expanded**. Opening one group closes the others, and the current page's group is open on load. **Collapse menu** (bottom of the sidebar) shrinks it to the icon rail and back, and the choice is remembered. Groups read as small uppercase labels, the current page is bold in the accent colour, "Dispute Settlement Records" stays on one line, and the menu has `aria-label="Main menu"` with `aria-current="page"` on the current link.
- [ ] **Staff menu has no counts (2026-11)**: no menu item or group header carries a red number in any role; waiting work shows only on the top-bar bell (as the Chairman: court refunds, resident registrations and the CBMR, as a BHW: only what that role can open).
- [ ] **Staff menu on a tablet (2026-11)**: at 820px the menu is the 64px rail; **Expand** floats the full menu over the page with a dimmed backdrop and the page does not move; Escape or a click on the backdrop closes it; the desktop collapse choice is unchanged afterwards.
- [ ] **Staff menu on a phone (2026-11)**: at 390px there is no panel under the top bar. The hamburger slides one drawer in from the left over the page (rows 44px, the page behind does not scroll or move); the **Account** block at the bottom has Switch theme, your name and **Log out**; Escape, a tap on the backdrop or a tap on a link closes it.
- [ ] **Sidebar stays in view (2026-11)**: on a long page (a staff list as each role, My Profile or the Census as a resident) at 768px or wider, scroll down: the menu stays under the top bar and fills the height, with no gap above it; a long staff menu scrolls inside itself; the collapse toggle (bottom of the staff menu) still shrinks it to the icon rail. Below 768px the staff menu is a slide-in drawer (see the staff menu items above) and the resident menu opens above the content as before.
- [ ] **Request a Document (design review)**: the page has a form on the left and a "Your document" card on the right. Before a document is chosen the card only says to choose one and there is no payment button. Choose Barangay ID: the card shows the fee, validity, who it is issued to, and "Continue to payment · ₱X"; Emergency contact appears with "Contact number". Leave Purpose empty and press the button: every empty or wrong field turns red with its own message ("Choose a purpose.", "Enter the contact person's name.", "Enter 11 digits, e.g. 09171234567.") and the first is focused; there is no browser pop-up. Leaving a required field empty and tabbing away shows its message at once.
- [ ] **Court booking errors (design review)**: pick a date and press **Continue to payment** with the times and purpose empty: each turns red with a message ("Choose a start time.", "Enter what the court is for.") and the start time is focused.
- [ ] **My Reservations cards (design review)**: a confirmed future reservation has no "Confirmed" badge, only its large reference code; a pending one shows "Waiting for payment" and a **Continue to payment** button; a past one under **Past & closed** shows "Completed", an expired one "Expired", a cancelled one "Cancelled by the barangay".

- [ ] **Public site wording (2026-11)**: signed out, the header buttons read **Create account** and **Log in**. The login dialog (desktop) and the login page (phone) share one text: title "Log in", "Log in to your barangay account.", "Username or email", "Forgot password?", "By logging in, you agree to our...", "or", **Create account**.
- [ ] **Public Home (2026-11)**: signed out, the hero shows only the headline and one line of text (no buttons and no "Verify a document" link; the header has **Create account** and **Log in**). Signed in, the hero shows only the greeting. The section is "Our services"; the cards end in "Request a document", "Take the census", "Reserve the court" and "Verify a document"; "Login required" shows on the first three only. No text says "court/hall".
- [ ] **Public About (2026-11)**: the Punong Barangay is shown first and larger, with a line under it, and the other officials follow in the grid (if no one has the Punong Barangay position, all show in the grid). History sits beside a stack of Mission and Vision (two equal columns from 768px, one column below), then About this portal is a tinted full-width strip with two text columns. Position lines are 14px. No em-dashes in the About text.
- [ ] **Public header at tablet width (2026-11)**: at 768 and 820px **Create account** and **Log in** each stay on one line (44px tall).
- [ ] **Public phone menu and targets (2026-11)**: at 390px the menu opened from the hamburger has full-width 48px rows (Home, Services, Announcements, About), then **Create account** and **Log in** as full-width buttons, then the theme switch; the page never scrolls sideways. At every width the header buttons, footer links and the login and registration form fields are at least 44px tall.
