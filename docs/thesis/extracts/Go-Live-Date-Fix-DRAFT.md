# Go-live date and domain: fix for the Final Candidate (fix 3)

The paper gives three different dates for the deployment (Sept 18, Sept 27, "week 3 of September"), names a
domain that does not exist, and describes a training session that did not happen. This file sets out what the
evidence supports and the exact text to use.

## 1. What the evidence shows

| Fact | Evidence | Checked on |
|---|---|---|
| The live domain is **balibago-rms.online**, not `barangay-rms.online` | `balibago-rms.online` answers (HTTP 200, HTTPS). `barangay-rms.online` does not resolve. The repo changed its example domain to balibago-rms.online on 12 Oct (`4b8d62a`). | 21 Oct |
| The domain was **registered on 15 September 2026** (expires 15 Sept 2027) | RDAP record. The weekly report (ACR) for Sept 14 to 18 lists, on Sept 15, "Contribution for buying a Domain" and the Semaphore SMS subscription, 250.00 each. | 21 Oct |
| **HTTPS was available from 19 September 2026, 17:12 UTC (20 September, 01:12 in the Philippines)** | The certificate (SSL.com) is valid from 19 Sep 2026 17:12 UTC to 5 Apr 2027. | 21 Oct |
| The **first deployment on shared hosting was on about 20 September 2026** | Commits on 20 Sept: "Rewrite the production deploy guide with the tested Namecheap walkthrough" and "Add a root index.php so the domain root actually serves the portal". The domain's record changed on 20 Sept. | 21 Oct |
| The live system was **re-imported and re-seeded between 12 and 18 October** | Commits: 12 Oct "Drop the user_logs CHECK so the schema imports on the live MariaDB", 16 Oct "Defense seed ... --allow-live", 18 Oct "Seeding on shared hosting". | 21 Oct |
| The live site **is up and current** | HTTP redirects to HTTPS. `/.env` is 403. The public host returns 404 for `/staff` and the admin login. `staff.balibago-rms.online` answers. The live register page and `ui.js` already have this week's changes. | 21 Oct |
| **No training session happened**, and nothing supports go-live on 27 Sept or support to 1 Oct | You confirmed there was no training. The only ACRs end on 18 Sept, and the dates text file had `[week and month]` placeholders. | 21 Oct |
| **A signed approval letter exists** | You confirmed it. The repo only has the template with `[Date of the demonstration]` placeholders, so the dates come from the signed letter. | 21 Oct |

So the supportable date is **September 20, 2026** for the first deployment. "September 18" is two days before
HTTPS existed. "September 27" has no evidence at all.

## 2. Your answers

| Question | Answer | What it means for the paper |
|---|---|---|
| Are there weekly reports (ACRs) after Sept 18? | No | Nothing else in writing supports the later dates. |
| Was there a training session? | No | Delete every sentence about training and the support period. Only Phase 4 has them. |
| What happened on Oct 8? | There is a signed letter | The paper may say the barangay accepted the system **in the signed letter**. Use the dates written in the letter. |

Still needed from the letter itself (open it and read two dates):
- the **date of the letter**, and
- the **date and place of the presentation** that the letter says the developers gave to the Punong Barangay and
  the staff. The letter template has the line "on [date of the demonstration] ... presented the system ... at
  [place]".

If the demonstration date in the letter is October 8, 2026, the paper's date is right, but the event must be called
a **presentation**, not a "user acceptance test". The paper itself says it reports no ratings, and a test with
users would need them.

## 3. Replacement text

Fill the two dates from the letter. Nothing below mentions training.

### a. Calendar of Activities, Methodology (p. 50)

**System Development.** Replace the paragraph with:

> From week 1 of June to October 2026 the developers developed the system. The records modules were built first,
> followed by the resident portal and the e-services, and the revisions requested by the thesis adviser were
> applied along the way.

**System Testing.** Replace the paragraph with:

> From week 2 of September to October 2026 the developers tested the system, which included a security review of
> the code and a click-through of every module for each type of user. The automated tests were last run on October
> 21, 2026. The developers presented the system to the Punong Barangay and the barangay staff on [date in the
> letter], and the Punong Barangay signed an approval letter for its implementation on [date of the letter].

**Deployment.** Replace the paragraph with:

> On September 20, 2026, the developers deployed the system on shared web hosting under the registered domain
> balibago-rms.online with an SSL certificate (HTTPS), using anonymized sample data for the demonstration. The
> system was updated on the same hosting with the adviser's later revisions in October 2026.

### b. Phase 4: Cutover (p. 77)

Replace the paragraph with:

> In the final phase, the developers deployed the completed system on shared web hosting with a registered domain
> and SSL (HTTPS) on September 20, 2026, following a deployment guide that was tested on the hosting provider, and
> loaded anonymized sample data for the demonstration. The adviser's later revisions were applied to the same
> installation in October 2026. The developers presented the system to the Punong Barangay and the barangay staff
> on [date in the letter], and the Punong Barangay signed an approval letter for its implementation on [date of the
> letter] (Appendix [letter]).

This also removes the contradiction in Phase 2: the revisions of October 2026 came after the first deployment,
which is exactly what the new text says.

### c. User Acceptance (p. 186)

Replace the first paragraph with:

> The barangay accepted the system in an approval letter for its implementation that the Punong Barangay signed
> on [date of the letter] (Appendix [letter]). The letter states that the developers presented the system to the
> Punong Barangay and the barangay staff on [date in the letter]. This paper reports the acceptance through that
> letter and the results of the automated tests above. It does not report questionnaire ratings or task counts of
> individual users.

### d. Implementation Results (p. 215)

Replace the first sentence with:

> The system was installed on balibago-rms.online and opened on September 20, 2026, and the Punong Barangay signed
> an approval letter for its implementation (Appendix [letter]).

Two changes: the domain name (the old one does not exist) and the date.

### e. Search the whole paper afterwards

Search for `barangay-rms.online`, `September 18`, `September 27`, `September 26`, `October 1, 2026`,
`support period`, `training of the users` and `user acceptance test`. None may remain. In the Abstract, the line
"The barangay accepted the system (Appendix F)" only needs the new appendix letter.

## 4. Before Friday: the live site

- The domain registration runs to 15 Sept 2027 and the certificate to 5 Apr 2027, so neither expires near the
  defense.
- If a panelist asks when the site went live, the domain record (registered 15 Sept) and the certificate (valid
  from 19 Sept, 17:12 UTC) are independent proof.
- Open the live site on a phone before Friday and run the demo from `https://balibago-rms.online`, not from
  localhost. The `BEFORE_DEFENSE_CHECKLIST` items still open are the cron jobs, retention on the live host, and one
  real backup and restore.
