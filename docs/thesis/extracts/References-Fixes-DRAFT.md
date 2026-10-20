# References: fixes for the Final Candidate (fix 6)

Base file: `paper/Web-Based Census Record Management with E-Services Portal Final Candidate.docx` (the PDF was
built from it). The corrected list is `extracts/References.docx` (built by `build-references.php`): 34 entries,
alphabetical, hanging indent 0.5", double spaced, REFERENCES centered and bold on a new page, as in the
coordinator's guide. Replace the whole old list with it.

Format choices that follow the guide: "Retrieved from URL" with no retrieval dates (the guide's examples have
none), DOIs as `https://doi.org/...`, more than six authors = first six then `et al.`, non-journal titles in
sentence case, journal names in Title Case and italic (with the volume italic), and the same author and year
split as 2021a and 2021b by title. If the coordinator also wants retrieval dates, add "Retrieved <date>, from".

## 1. What changed in the list

| Change | Why |
|---|---|
| Sorted alphabetically (it was in order of appearance) | Guide: alphabetize by the first author's last name |
| Removed "Date Retrieved: ..." lines and the `[08/10/2026]` brackets | Not in the guide's format; mixed date formats |
| Khatun, F. (2022), PhD thesis, University of Dhaka, with the working link | The repository gives the author as KHATUN, FATEMA and the date 2022-04-13. The old link had `xmlui/xmlui` and returned 404. |
| Tejwok, S. (2024), KeMU thesis | The KeMU page lists the author as Tejwok, Simon (September 2024). The list said "Simon, T." |
| Bithay, Aranas, Aranas & Armas (2025), with volume, issue and pages | Crossref lists four authors and pages 1704-1719. The old entry said "et al." for four authors. |
| Ramos, Lorenzo, Ancheta & Ballesteros (2021) | Four authors, so all are listed (the guide allows up to six) |
| Gas & Regla (2025) as a conference paper, pp. 399-404 | Crossref: 2025 IEEE 15th ICSET, DOI 10.1109/ICSET65917.2025.11283998 |
| Singgalen (2024) with journal, volume and pages | Crossref: *Journal of Information System Research (JOSH)* 5(2), 520-530 |
| Lim et al. (2021): first six authors, then et al. | arXiv lists nine authors |
| Temoshok et al. (2025): first six authors, then et al. | NIST lists seven authors; the old entry listed all seven |
| OWASP 2021a is now the Application Security Verification Standard, 2021b is the Top 10 | Guide: same author and year are ordered by title (A before O). The two letters swap in the text, see 3d. |
| Ferrariz: removed the typo "Espia, D. A. P.P." | Authors are Dorothy Arlene Paz Espia, so D. A. P. |
| Widiyatmoko: "Open StreatMap" corrected to "OpenStreetMap" in the title | Typo; added an English translation in brackets |
| Added: Apache Friends, Chacon & Straub, PayMongo, Swaine & Freiberger, OpenStreetMap contributors, The PHP Documentation Group | They replace sources that could not be confirmed (ITU Online, Spinellis, Palana, Freiberger) or were cited but missing |
| Added: Becker (2019), the QR code library, and OpenStreetMap contributors (n.d.), the map license | The Development section states their licenses with no citation (see section 5) |
| Added: Republic of the Philippines (2012) as the author of RA 10173 | Guide: government documents and organizations are listed under the organization |
| Removed: World Bank (2023) and Luna & Reyes (2024) | No such source could be found (see `notes/REFERENCE_AUDIT.md`). The sentences that cite them are deleted in 3a. |

## 2. Cited but missing, and listed but not cited

Every citation below now has an entry, and every entry is cited once the edits in section 3 are made.
Cited but missing before: UN DESA 2022, OpenStreetMap contributors, The PHP Documentation Group, Lim (the old
entry was present but malformed), Luna & Reyes and World Bank (now deleted), Palana and Spinellis (replaced).
Listed but never cited before: Nurillah & Alfin and Widiyatmoko et al. (now cited in 3c).

## 3. In-text edits (find, then replace)

### a. Introduction, Project Context (p. 9)
- "According to the United Nations E-Government Survey (2022)," becomes
  "According to the United Nations Department of Economic and Social Affairs (2022),".
- Delete the sentence "Similarly, World Bank (2023) reports that digital record management systems help local
  governments improve data accuracy, streamline administrative processes, and enhance public service delivery."
- Delete the whole paragraph that starts "Another study conducted by Luna & Reyes (2024)".

### b. Related Literature (pp. 40 to 47)
| Find | Replace with |
|---|---|
| According to Khatun, Fatema. (2022) Study explains that | According to Khatun (2022), the study explains that |
| According to Tejwok. (2024) System examines that | According to Tejwok (2024), the study examines that |
| According to Badu. (2022) Study explains that | According to Badu (2022), the study explains that |
| According to Bithay, L., et al., (2025) The study explains | According to Bithay et al. (2025), the study explains |
| According to Ramos, T. P., et al., (2021) study explains | According to Ramos et al. (2021), the study explains |
| According to Gas, J. C., & Regla, A. I. (2025) this study explains | According to Gas and Regla (2025), this study explains |
| According to Republic Act No. 10173 (2012), the Data Privacy Act | According to the Republic of the Philippines (2012), Republic Act No. 10173, the Data Privacy Act |
| Synthesis: Fatema (2022), four times | Khatun (2022) |
| Synthesis: Republic Act No. 10173 (2012) | the Republic of the Philippines (2012) |
| "Khatun, Fatema." in any heading or sentence | Khatun |

### c. Methodology, Resources (pp. 51 to 55)
- **Laptop paragraph:** "According to Freiberger, P. (2022)," becomes "According to Swaine and Freiberger (n.d.),".
  The rest of the paragraph stays.
- **XAMPP paragraph:** replace the first paragraph with:
  "According to Apache Friends (n.d.), XAMPP is a completely free, easy-to-install Apache distribution containing
  MariaDB, PHP, and Perl. The XAMPP open source package has been set up to be easy to install and to use."
  Keep the second paragraph ("The developers used XAMPP as the local server...").
- **PayMongo paragraph:** replace the first paragraph with:
  "According to PayMongo (n.d.), PayMongo is a financial infrastructure provider. Through a single API and a
  single dashboard, businesses can accept payments, and its products include Payment Links and Checkout."
  Keep the second paragraph. The old text (Atome, over the counter, credit and debit cards) is not on the PayMongo
  documentation page, so it should not be attributed to it.
- **Version control paragraph:** replace the first paragraph with:
  "According to Chacon and Straub (2014), version control is a system that records changes to a file or set of
  files over time so that specific versions can be recalled later. Git is a version control system that the
  developers used to manage the source code of the project."
  Keep "In line with this, the developers used Git..." or merge it into the sentence above.
- **PHPMailer paragraph:** after the sentence that ends "...STARTTLS connections.", add:
  "Nurillah and Alfin (2024) likewise used PHPMailer with the SMTP method to develop a website-based
  announcement information system."
- **OpenStreetMap and Leaflet paragraph:** after the sentence about Leaflet, add:
  "Widiyatmoko et al. (2023) used OpenStreetMap to build a web-based application that maps villages prone to
  poor sanitation."
- **Visual Studio Code, phpMyAdmin:** no change. Use "Wibowo and Putra (2024)" when it is in a sentence.

### d. Design, Standard Cybersecurity (pp. 141 to 142)
- "(OWASP Foundation, 2021a)" after the OWASP Top 10 sentence becomes "(OWASP Foundation, 2021b)".
- "(OWASP Foundation, 2021b)" after the verification-requirements sentence becomes "(OWASP Foundation, 2021a)".
- Check that every other in-text citation matches an entry: (Temoshok et al., 2025), (Ferrariz et al., 2025),
  Villaraza & Angangco (2025), National Privacy Commission (2023) and the Intellectual Property Office of the
  Philippines (2023).

## 4. Still to verify by a person (I could not confirm these)

| Entry | What to check |
|---|---|
| Badu (2022) | Only an Academia.edu listing exists. The year, the type of thesis and the university are not shown. Add them or drop the year. |
| Swaine & Freiberger (Britannica) | britannica.com returned 403. The Laptop paragraph appears to be Britannica's opening paragraph on "computer". Open the page and confirm. If it does not match, delete the Laptop paragraph's citation and say "the developers' own description". |
| Nurillah & Alfin (2024) | The article page would not open. The entry and the added sentence come from the title only. Read the abstract and adjust the sentence. |
| Gas & Regla (2025) | IEEE blocks fetching. Confirm the "average overall score of 4.25" in the RRL against the abstract. |
| Tejwok (2024) | The page says only "dissertation". The audit's second pass said MSc. Confirm "Master's thesis". |
| Wibowo & Putra (2024) | Crossref lists the second author as Toni Wijanarko Adi Putra. Confirm how the surname is written on the paper. |
| Kashyap et al. (2023) | Not in Crossref. Authors and pages are as in the old list. Open the PDF link and compare. |
| Ferrariz et al. (2025) | Crossref gives only the first page (3622). The old list said 3622-3630. |
| Mustafeez (2021) | The page matches the paragraph word for word, but no author name is shown on it. |
| Becker (2019) | The author is taken from the copyright line in `includes/lib/qrcode.php` ("Donald Becker, 2019"). GitHub shows the project as `psyon/php-qrcode`, MIT, a stripped-down version of kreativekorp/barcode, but does not show a real name. Confirm that psyon is Donald Becker. |
| NPC circular, IPO circular, Villaraza & Angangco | The IPO circular and the Mondaq article were opened and match. The NPC circular PDF returned 403, so its wording comes from summaries. |

## 5. The Development section (pp. 140 to 142) and the RAD section (pp. 75 to 77)

### a. Data Privacy, first paragraph (p. 140)
Replace the paragraph with:

> Republic Act No. 10173, known as the Data Privacy Act of 2012, protects personal information in the
> Philippines. It requires that personal data in government and in the private sector be collected for a stated
> purpose, kept secure and protected, and that the National Privacy Commission oversees compliance and handles
> data privacy issues (Republic of the Philippines, 2012). The National Privacy Commission (NPC, 2023) further
> requires organizations that process personal data, in government and in the private sector, to apply
> organizational, physical and technical security measures, such as secure authentication and a plan for business
> continuity.

The old text said "access controls". The summaries of the circular I could read mention authentication and
business continuity but not that exact phrase, so check the official text before putting "access controls" back.

### b. Third-party components (p. 141)
Replace the paragraph that starts "Because a work cannot be assumed to be free to use" with:

> Because a work cannot be assumed to be free to use, the developers adhered to the Intellectual Property Code by
> writing the code of the system themselves and by using third-party components only under their open licenses.
> The QR code encoder is php-qrcode (Becker, 2019), a single-file library under the MIT license that is based on
> code by Kreative Software. PHPMailer, which sends the emails, is under the GNU Lesser General Public License
> (The PHPMailer Project, 2025), and Leaflet, which draws the map of the registration location check, is under the
> BSD 2-Clause license (Agafonkin & Leaflet contributors, 2023); the license text of each is kept with its files.
> The map tiles come from OpenStreetMap, which is open data under the Open Database License (ODbL) and must be
> credited to OpenStreetMap and its contributors, so the map shows that credit (OpenStreetMap contributors, n.d.).
> PayMongo (n.d.) and Semaphore (2026) are used through their public interfaces under the terms of the services.
> The seals, photos and documents in the system are the barangay's own or were made for the system, and the
> residents, names and records in the demonstration data are made up.

Checked: the MIT header of `includes/lib/qrcode.php`, the LGPL file in `includes/lib/phpmailer/`, the BSD 2-Clause
file in `assets/vendor/leaflet/`, and the OpenStreetMap copyright page (ODbL, "credit OpenStreetMap and its
contributors").

### c. Anti-Plagiarism (p. 141)
Replace "A study of Filipino students found that they knew what plagiarism is but that some still copied text
without citing it, mostly because of the pressure of time (Ferrariz et al., 2025)." with:

> A study of nursing students at a public nursing school in Iloilo, Philippines, found that they generally knew
> what plagiarism is, yet about one in four sometimes used tables, graphs or pictures or copied information without
> citing the sources, and the reasons they gave included tight deadlines and a lack of time (Ferrariz et al., 2025).

The study covers one school, so the old "Filipino students" claimed more than the source shows.

### d. Standard Cybersecurity (p. 142)
- In the last sentence of the section, replace "(see Chapter 4, Table 32 and the security tests)" with
  "(see Tables 85 and 86 in Chapter 4)".
- The two OWASP letters swap, see 3d above.

### e. The approval letter is not Appendix F
The Table of Contents lists the appendices as A Resource Persons, B Relevant Source Code, C Evaluation Tool/Test
Documents, D Sample Input/Output/Reports, E User's Guide, F Personal Technical Vitae. The paper cites "Appendix F"
for the signed approval letter in five places (Abstract p. v, User Acceptance p. 186, Implementation Results
p. 215, Conclusion pp. 217 and 219). Decide where the letter goes (Appendix C, which holds the acceptance
documents, is the natural place), then change all five to that letter.

### f. RAD section (pp. 75 to 77)
- **Figure 12.** If the diagram was adapted from the source, write the caption as
  "Figure 12: Rapid Application Development in Methodology (adapted from Singgalen, 2024)".
- **Phase 1.** After "The interview was transcribed" add "(Appendix [letter of the transcript])".
- **Phase 3.** After "a separate review of every SQL query found no SQL injection" add
  "(Appendix [letter of the audit reports])". The reports are `docs/testing/SQLI_AUDIT.md` and the security audit
  report. Attach them or drop the sentence.
- **Optional.** Singgalen (2024) is the only source for RAD itself. The usual origin is James Martin's book
  *Rapid application development* (Macmillan, 1991). I have not verified its details, so confirm them before adding
  it to the list.
