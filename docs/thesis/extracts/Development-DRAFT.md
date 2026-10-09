# Methodology, Development (draft in the reference format)

The reference (and the school template, "Development") asks for one thing: how the developers
developed the system **in accordance with standards**, as the ethical and legal standards followed.
The headings are Data Privacy, Anti-Copyright Infringement, Anti-Plagiarism and Standard
Cybersecurity, each a short paragraph that names the law or standard and then says what the
developers did. v9 has only a part of this (the data privacy paragraph and a list of coding rules).

**Where it goes:** replace the text under "Development" in `... Contents v9.docx`. The tools list
(XAMPP, PHP, MariaDB and so on) and the coding standards of v9 can stay as they are or move to
Technical Background, because the reference's Development does not describe them. The census paragraph
of `Appendix-Updates-DRAFT.md` (section 1) is optional and fits after "Standard Cybersecurity" as one
short paragraph if you want to keep it.

---

## Development

In this part, the developers describe how they developed the system in accordance with standards.
The development and implementation of the Web-Based Census Record Management System with E-Services
Portal followed the relevant laws and ethical standards, to protect the rights of the residents and
of the barangay. This included safeguarding personal data, using only licensed or original materials,
making sure that the work is original, and building the system with accepted security practices.

### Data Privacy

Republic Act No. 10173, known as the Data Privacy Act of 2012, protects personal information in the
Philippines. It requires that personal data in government and in the private sector be collected for
a stated purpose, kept secure and protected, and that the National Privacy Commission oversees
compliance and handles data privacy issues.

In alignment with this law, the system collects only the personal data that the barangay needs for
its census records and services. The record of a resident can be seen only by the roles that need it:
the Barangay Chairman, the Barangay Secretary and, for the household data they collect, the Barangay
Health Workers. The System Administrator, who looks after the accounts and backups, cannot open the
resident records. A resident who registers must read and accept the Terms and the Privacy Policy
before the account is created. Every action that changes data is recorded in the audit trail, and
personal data is erased on a published schedule while the record of what was done is kept.

### Anti-Copyright Infringement

Republic Act No. 8293, or the Intellectual Property Code of the Philippines, safeguards the rights of
creators and innovators and established the Intellectual Property Office to protect them.

The developers adhered to the Intellectual Property Code by writing the code of the system
themselves and by using third-party components only under their open licenses. The QR code encoder
is under the MIT license, PHPMailer, which sends the emails, is under the GNU Lesser General Public
License, and Leaflet, which draws the map of the registration location check, is under the BSD
2-Clause license; the license text of each is kept with its files. The map tiles come from
OpenStreetMap and show its credit, as its license (ODbL) requires. PayMongo and Semaphore are used
through their public interfaces under the terms of the services. The seals, photos and documents in
the system are the barangay's own or were made for the system, and the residents, names and records in
the demonstration data are made up.

### Anti-Plagiarism

The Anti-Plagiarism Law aims to prevent the unauthorized copying or use of someone else's intellectual
property. It protects the rights of creators and requires proper citation for any borrowed content.

The developers wrote the text, the design and the code of the system and of this paper
in their own words and cited every source that they used in the Related Literature and the
References. The paper was checked citation by citation against its sources, and the ones that could
not be confirmed were fixed or removed.

### Standard Cybersecurity

The developers applied common cybersecurity practices so that the system protects the data it keeps.
All queries to the database use prepared statements, so a typed value is never part of the query,
and every place where the code reaches the database was audited for SQL injection. Every form that
changes data carries a token against forged requests, and everything shown on a page is escaped.
Passwords are saved only as hashes, and staff and residents sign in with a password and a one-time
code, with a lockout after repeated wrong attempts. Sessions use secure cookies and end after a
period of inactivity. Each page and each action is checked on the server against the role and the
permission of the user, and hiding a menu link is not treated as protection. Uploaded files are
checked again on the server for the real file type, extension and size, and are stored where the web
server cannot run them. The system is meant to be served over HTTPS. Backups can be made and restored
by the System Administrator only. Before the demonstration the developers also ran a security review
of the code and tested the access rules of every role (see Chapter 4, Table 32 and the security
tests).

---

## Notes for you (not part of the paper)

1. **Claims to confirm before you keep them:**
   - "Sessions end after a period of inactivity", "lockout after wrong attempts", "HTTPS": all in
     the code (`includes/session.php`, `login_attempts`); HTTPS depends on the live host.
   - "The paper was checked citation by citation": true of `notes/REFERENCE_AUDIT.md`, but 10
     citations are still marked "could not confirm". Delete that sentence or finish the audit first.
   - "The seals and photos are the barangay's own": the seals were uploaded by the barangay
     settings; confirm that they gave permission.
2. **Standard Cybersecurity:** the template names no standard. The paragraph describes practices.
   If your adviser wants a named one, the usual choices are the OWASP Top 10 (web application risks)
   or ISO/IEC 27001. I did not name one because no review in the project was done against it.
3. **Plagiarism:** if the school runs a similarity check (Turnitin or similar), add the report
   number and percent here, like the references that cite one.
4. No dates, names or numbers were invented.
