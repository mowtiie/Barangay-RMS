# Objectives and Recommendations: paste-ready text (fixes 2 and 4)

Base file: `paper/Web-Based Census Record Management with E-Services Portal Final Candidate.docx`. The wording
follows the Scope and Limitations section, which is already up to date, so the two sections agree. The
Objectives keep their original future tense ("The developed project will ...").

## Part 1. Objectives (pp. 13 to 15) and the Residents paragraph (p. 16)

Replace each paragraph below as a whole. Objective titles that are not listed stay as they are.

### Objective: "To develop and implement a security module"
Old text starts: "The developed project will have a login module that will only let authorized users pass through. The
System Administrator, Barangay Secretary and the Barangay Chairman are only the people allowed..."

New text:

> The developed project will have a login module that only lets authorized users pass through. The Barangay
> Chairman, the Barangay Secretary, the Barangay Health Worker and the System Administrator are the staff roles
> allowed to use the Record Management System, and each role can open only the modules that its work needs. The
> System Administrator is an IT role that looks after the staff accounts and the backups and cannot open resident
> records. Private information such as resident records is off limits to unauthorized users and personnel, and every
> action that changes data is written to an audit trail.

### Objective: "To develop and implement a backup for all the records of every resident"
Old text starts: "The developed project will have a backup feature that will allow the Barangay Secretary to back up all the
records and restore it..."

New text:

> The developed project will have a backup feature that allows the System Administrator to back up all the records
> in an encrypted file and to restore them in case someone accidentally deletes a record, or an attacker does an
> exploit that messes up the files.

### Objective: "To develop and implement a module that will allow residents to reserve the barangay court online"
Old text starts: "The developed project will include a court reservation module that allows residents to check the
availability of the barangay court and submit reservation requests online..."

New text:

> The developed project will include a court reservation module that allows residents to check the availability of
> the barangay court and book it online. With this feature, residents will no longer need to visit the barangay hall
> personally just to check availability or reserve the court. Instead, they can access the website, choose their
> preferred date and time slot, state the purpose of the reservation, accept the reservation policy, and pay the
> reservation fee through e-wallet or bank transfer. The reservation is confirmed as soon as the payment is
> confirmed, with no staff approval step, and the resident receives an electronic payment acknowledgement by email.
> The Barangay Chairman and the Barangay Secretary can close the court on dates for barangay events and holidays,
> and can reschedule or cancel a reservation if the court becomes unavailable. The resident is then told by text
> message, and the refund of a cancelled paid reservation is tracked in the system.

### Objective: "To develop and implement a system that will provide e-services for the residents"
Old text starts: "The developed project will serve as an interface for the residents to apply for the services that the
barangay is providing... pay for the necessary documentation fee using E-wallet or bank transfer then wait for the
email notification on when to claim their request."

New text:

> The developed project will serve as an interface for the residents to apply for the services that the barangay is
> providing, such as the online application and issuance of barangay documents. Through these e-services, the
> residents will no longer need to go to the hall personally to request barangay documents. Instead, they can apply
> on the website using the details from their own verified record and choose the purpose of the request. A document
> with a fee is paid through e-wallet or bank transfer and is issued as soon as the payment is confirmed, and a free
> document is issued right away, with no waiting for staff to review it. The resident can print numbered copies,
> each with a QR code that anyone can verify. Residents who cannot use the portal can still be served on the spot
> at the barangay hall. Also, important announcements will be posted on the website for a public notice.

### Objective: "To develop and implement a module that will generate reports efficiently"
Only the last two sentences change. Old text: "In addition, the proposed project will include a feature that allows
residents to provide their personal information through an online survey form, which will be directly stored in the
developed project to support accurate data collection and report generation." New text:

> In addition, the developed project will include a feature that allows residents to provide their personal
> information through an online census form. Every submission is checked for duplicates and reviewed by the
> Barangay Secretary or the Barangay Chairman before it is merged into the resident records, to support accurate
> data collection and report generation. This feature will help reduce the workload of barangay personnel,
> particularly the Barangay Health Workers (BHW), while ensuring that resident data is continuously updated.

### Beneficiaries: "Residents" (p. 16)
Old text starts: "With the help of the developed project, residents will no longer need to go to the barangay hall
personally for their services like requesting of barangay certificates but instead they can just apply on the website,
fill out the form and pay for the necessary documentation fee using E-wallet or Bank transfer then wait for the email
notification on when to claim their request."

New text:

> With the help of the developed project, residents will no longer need to go to the barangay hall personally for
> their services like requesting of barangay certificates but instead they can just apply on the website, fill out
> the form and pay for the necessary documentation fee using E-wallet or Bank transfer, and the document is issued
> as soon as the payment is confirmed.

### Checks after pasting
- No objective may still say "approve or reject", "wait for the email notification" or "Barangay Secretary ... to back
  up". Search the document for those three phrases.
- The Barangay Chairman is named in the court and census objectives because the Scope section gives the
  Chairman the same access as the Secretary.

## Part 2. Recommendations (new section, after the Conclusion and before the References)

The Abstract and the Implementation Results already say "see the recommendations", and the paper has none. Add this
heading and text. Items 1 to 4 come from what the paper itself says; items 5 to 7 are my suggestions, so keep or delete
them as the group decides.

**Recommendations**

> Based on the results of the study, the developers recommend the following:
>
> 1. **Offline data entry for the house visits.** The Barangay Health Workers need an internet connection during
>    the house visits. A version that saves the entries on the phone and sends them later would let them work in
>    places with no signal.
> 2. **A printable resident information sheet.** A sheet that the Barangay Health Workers can print and fill in on
>    paper during a visit, and that matches the census fields, would help households that do not use the portal.
> 3. **Checks on the live site of what the automated tests could not cover.** The real PayMongo checkout, the
>    delivery of emails and text messages, the location check on a phone with GPS, and the use of other browsers and
>    devices should be tested on the live site before the system is relied upon. The barangay should also decide
>    how the online payments reach its bank account and who reconciles them against the Revenue Records.
> 4. **A wider evaluation by the users.** The acceptance of the system rests on the approval letter of the Punong
>    Barangay. A later study should ask more officials, Barangay Health Workers and residents to rate the system with
>    the ISO/IEC 25010 questionnaire and the task checklist, and should use the results to improve it.
> 5. **Protection of sensitive blotter cases.** Cases that involve minors or violence against women and children
>    may need to be readable by fewer people than the Chairman and the Secretary. The barangay should decide the
>    rule, and the system can then restrict those cases.
> 6. **A named person to look after the system.** The barangay should assign someone to keep the hosting and the
>    domain paid, to check that the backups run, to train new staff, and to keep the downtime copy ready for an
>    internet failure.
> 7. **Exchange of data with the LGUSS-BIMS of the DILG.** A later version could study how the resident and
>    household records can be exported to the format that the barangay must report to the DILG.

Two things to settle before the group keeps item 5 and item 7: item 5 comes from the open question in
`notes/TODO.md` about VAWC and minors' blotters (say so only if the adviser or Captain agrees), and item 7 is only a
suggestion because the paper does not say how BIMS accepts data.

After pasting, change the sentence in the Implementation Results ("These were taken into the recommendations of this
paper") only if the group removes items 1 to 4, and keep the Abstract line "they recommend offline data entry and a
printable resident information sheet", which items 1 and 2 now back up.
