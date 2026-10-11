# Reference Audit

Audited 2026-10-07 against the paper's text (17 distinct in-text citations, 14
entries in the reference list). Method: one or two web searches per citation.
**"Could not confirm" means my searches did not find it, not that it does not
exist.** The search tool is limited (it often returned only summaries, and
paywalled sites like IEEE can't be read), so every "could not confirm" must be
checked by a person who opens the link. I did **not** check Freiberger (2022);
see the last section.

## 1. Summary

| Result | Count | Citations |
|---|---|---|
| Confirmed to exist | 7 | UN E-Government Survey 2022, Ramos et al. 2021, Lim et al. 2021, Singgalen 2024, Badu (the "Nagesh" thesis), DILG LGUSS-BIMS 2025, PayMongo (via its own docs) |
| Could not confirm | 9 | Khatun/Fatema 2022, Tejwok/Simon 2024, Bithay et al. 2025, Gas & Regla 2025, Luna & Reyes 2024, World Bank 2023, Palana 2022, Spinellis 2021, Mustafeez 2021 |
| Could not confirm, and no longer needed | 1 | GeeksforGeeks 2025 (it supports SQL Server Management Studio, which the paper no longer uses) |
| Found nothing useful | 1 | ITU Online 2024 (XAMPP) |
| Not checked | 1 | Freiberger 2022 |

## 2. Citation by citation

| In the text | In the reference list | Status | What I found | Action |
|---|---|---|---|---|
| Khatun, Fatema (2022) / "KHATUN" | "Fatema (2022)" | Could not confirm | The exact title was not found. Related Union Digital Center studies exist (BRAC University, BCS Administration Academy). The name differs between text ("Khatun") and list ("Fatema"). | Open the Dhaka University link, copy author and title exactly, make text and list match. |
| Tejwok (2024) | "Simon, T. (2024)" | Could not confirm | No KeMU thesis with this title found (results showed Kenyatta University KRA studies). Name differs between text and list. | Open the KeMU link; decide which is the surname. |
| Nagesh (2022) | "Badu, N. (2022)" | **Confirmed** | The thesis exists: "An Assessment of Data Management in Local Governments: With an introduction to a 'Data Management Assessment Framework' at the Municipal Level in Nepal", by **Nagesh Badu**, 200 local governments surveyed. Matches your summary. | **Badu is the surname.** Change "Nagesh" to "Badu" in the text (done as a tracked change). Year and institution not confirmed. |
| Bithay et al. (2025) | "Bithay, L., et al., (2025)" | Could not confirm | No result for this title. The journal (Edelweiss Applied Science and Technology) exists. DOI in the paper: 10.55214/2576-8484.v9i7.8998. | Open the DOI; check authors, title, volume, issue. |
| Ramos et al. (2021) | "Ramos, T. P., et al., (2021)" | **Confirmed** | PIDS Discussion Paper No. 2021-33, December 2021, by Tatum P. Ramos, Pauline Joy M. Lorenzo, Jenica A. Ancheta and Marife M. Ballesteros. On EconStor as https://www.econstor.eu/handle/10419/256868 | Use the exact EconStor link (the paper has only "econstor.eu"). |
| Gas & Regla (2025) | "Gas, J. C., & Regla, A. I. (2025)" | Could not confirm | Searches returned nothing relevant. IEEE pages could not be opened. | Open the IEEE link; check authors, title, and the ISO 25010 average (4.25) you quote. |
| Singgalen (2024) | "Singgalen (2024)" | **Confirmed** | Yerik Afrianto Singgalen, "Implementation of Rapid Application Development (RAD) for Community-based Ecotourism Monitoring System": https://ejurnal.seminar-id.com/index.php/josh/article/view/4749. It uses the same four RAD phases you describe. | Fix the typo "Devvelopment" in the reference. Copy journal name, volume and year from the article page. |
| Lim et al. (2021) | "Lim, J., et al., (2021)" | **Confirmed** | Jungwon Lim et al., "SoK: On the Analysis of Web Browser Security", arXiv:2112.15561, 31 December 2021. | None. |
| Mustafeez (2021) | "Mustafeez, A. Z. (2021)" | Could not confirm | Nothing found. Educative's "Edpresso" pages have been moved. | Check that the link still opens; otherwise cite Microsoft's VS Code documentation. |
| GeeksforGeeks (2025) | GeeksforGeeks, SSMS | Could not confirm, now unused | No such article found. | Delete it (SSMS is replaced by phpMyAdmin in the revised paper). |
| ITU Online (2024) | ITU Online, "What is XAMPP?" | Found nothing | Only the site's glossary index appeared. | Better source: the official XAMPP site, https://www.apachefriends.org |
| Palana (2022) | (not in the list) | Could not confirm | No "Palana" source found. The paper's PayMongo description matches PayMongo's own documentation. | Cite PayMongo's documentation instead (see section 3). |
| Spinellis (2021) | (not in the list) | Could not confirm | No 2021 Spinellis version-control source found. | Cite a source you can open, for example the Pro Git book (see section 3). |
| United Nations E-Government Survey (2022) | (not in the list) | **Confirmed** | 12th edition, "The Future of Digital Government", UN DESA, launched 28 September 2022. | Add it to the list. |
| World Bank (2023) | (not in the list) | Could not confirm | No specific 2023 World Bank report matching "digital record management improves data accuracy" was found. The World Bank has a Records Management Roadmap and related blog posts, which do not say that. | Cite an exact World Bank document or remove the sentence. |
| Luna & Reyes (2024) | (not in the list) | **Could not confirm; high risk** | Nothing found. The paper attributes specific findings and a recommendation to it. | Do not keep the claim unless you can open the source. Also missing from the list. |
| (not cited) | DILG (2025), LGUSS-BIMS, "PIA, View Article" | **Confirmed**, but never cited | DILG Calabarzon: "DILG Pushes Full Digital Shift in Barangays Through Nationwide LGUSS-BIMS Adoption" (also reported by the Daily Tribune, 27 December 2025). | Cite it and discuss it (section 4). Replace "View Article" with a URL. |

## 3. Draft reference entries (APA style) for the confirmed sources

Check every detail before using. Items in square brackets must be copied from
the source page.

- United Nations Department of Economic and Social Affairs. (2022). *E-Government survey 2022: The future of digital government*. United Nations. https://publicadministration.un.org/egovkb/en-us/Reports/UN-E-Government-Survey-2022
- Ramos, T. P., Lorenzo, P. J. M., Ancheta, J. A., & Ballesteros, M. M. (2021). *Readiness of Philippine cities to smart city development* (PIDS Discussion Paper No. 2021-33). Philippine Institute for Development Studies. https://www.econstor.eu/handle/10419/256868
- Lim, J., et al. (2021). *SoK: On the analysis of web browser security*. arXiv. https://arxiv.org/abs/2112.15561
- Singgalen, Y. A. ([year]). Implementation of Rapid Application Development (RAD) for community-based ecotourism monitoring system. *[Journal name]*, *[volume]*([issue]), [pages]. https://ejurnal.seminar-id.com/index.php/josh/article/view/4749
- Badu, N. ([year]). *An assessment of data management in local governments: With an introduction to a "Data Management Assessment Framework" at the municipal level in Nepal* [[type of work], [institution]]. https://cffn.academia.edu/NageshBadu
- Department of the Interior and Local Government. (2025). *DILG pushes full digital shift in barangays through nationwide LGUSS-BIMS adoption*. https://calabarzon.dilg.gov.ph/dilg-pushes-full-digital-shift-in-barangays-through-nationwide-lguss-bims-adoption/
- PayMongo. (n.d.). *Product overview*. https://docs.paymongo.com/docs/get-started-product-overview
- Apache Friends. (n.d.). *XAMPP*. https://www.apachefriends.org (official site; not opened during this audit)
- Chacon, S., & Straub, B. (2014). *Pro Git* (2nd ed.). Apress. https://git-scm.com/book (a well-known free book; not opened during this audit)

## 4. The DILG LGUSS-BIMS: what the paper must say

The DILG has ordered every barangay to adopt its own web-based **Barangay
Information Management System (LGUSS-BIMS)**. What the sources say:

- DILG Memorandum Circular No. 2025-104 contains the implementation guidelines.
- It is a web platform made of 11 connected sub-systems, covering resident
  profiles, barangay property, financial transactions, ordinances and disaster
  response, with reporting to higher local government levels.
- Adoption is partial: 9,774 of 42,011 barangays (23%) were actively using it
  at the time of the report, and 14,008 (33%) had been oriented.

A panelist will likely ask how this system differs from BIMS. A short
paragraph in the Related Literature and a line in the Scope should answer
that. What this system has that BIMS (as described in these summaries) is not
reported to have: resident self-service (online documents with payment,
court reservation, census, chatbot), the resident portal with GPS and ID
verification, and a BHW-assisted census review workflow. Check BIMS's actual
feature list before claiming any difference.

## 5. Not checked

- **Freiberger (2022)**, "What is computer?" (an IJMRAP article in the list).
  The sentence quoted in the paper reads like the Encyclopaedia Britannica
  entry on "computer" (authors Peter Freiberger and Michael Swaine), not an
  IJMRAP article. Open the link and confirm that the article says what the
  paper quotes.

## 6. What was changed in the revised copy

In `...-revised.docx` (tracked changes by "Claude"):
- "Nagesh" is now "Badu" in the two in-text citations.
- "Devvelopment" is corrected in the Singgalen reference.
- A comment sits on each citation that could not be confirmed, saying what to check.

Not changed (needs a person with the source open): author names, titles, years,
DOIs and the reference list itself.

## 7. Second pass (2026-10-08, Crossref and page fetches)

Checked by opening the real records (Crossref API, KeMU repository, the Educative page, Apache Friends,
Pro Git). Applied as tracked changes in `... Main - Contents v3.docx`.

| Citation | Result | Change made |
|---|---|---|
| Tejwok (2024) | **Confirmed.** KeMU thesis, author "Tejwok, Simon" (surname Tejwok), MSc CIS | List entry now "Tejwok, S."; title fixed |
| Bithay et al. (2025) | **Confirmed** via DOI: Bithay, Aranas, Aranas, Armas; Edelweiss Appl. Sci. Technol. 9(7), 1704-1719 | Full entry written |
| Gas & Regla (2025) | **Confirmed** (Crossref): Jasmin C. Gas, Alfio I. Regla; 2025 IEEE 15th ICSET; DOI 10.1109/ICSET65917.2025.11283998. The "4.25 ISO 25010 average" is still unchecked (IEEE blocks fetching) | Entry now cites the conference and DOI |
| Mustafeez (2021) | Page exists at educative.io/answers/... (old /edpresso/ link is dead); quoted sentence matches word for word. Author name not visible on the page | Link fixed |
| ITU Online (2024) | Page returns 404 | Replaced by Apache Friends (n.d.), whose site says what the paragraph says |
| Spinellis (2021) | No such source found | Replaced by Chacon & Straub (2014), Pro Git; the paragraph's definition matches the book |
| Palana (2022) | No such source found | Replaced by PayMongo (n.d.) developer docs; page not fetched (403), so check the paragraph against it |
| World Bank (2023) | No matching report found | Sentence deleted (tracked) |
| Luna & Reyes (2024) | Nothing matching; the real "Luna-Reyes" 2024 paper is about digital service delivery in Mexico | Paragraph deleted (tracked) |
| Khatun / Fatema (2022) | Dhaka repository would not open. The author is probably Fatema Khatun (University of Dhaka public administration; UDC papers), so the surname is likely Khatun | NOT changed: open the link and confirm |
| Freiberger (2022) | Link returns 404. The text reads like Britannica's "computer" entry (Swaine and Freiberger) | NOT changed: confirm the source |
