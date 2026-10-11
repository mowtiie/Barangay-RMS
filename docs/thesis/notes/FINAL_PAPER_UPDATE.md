
### 6. Chatbot no longer checks status (adviser, 2026-10-12)
- The chatbot cannot look up the status of a document request or a court reservation. The reference-code lookup was
  removed from `modules/resident/chatbot/controller.php`; a status question gets a reply pointing to My Documents and the
  Barangay Hall. The chatbot now reads no request data (only the public contact block).
- Paper: the chatbot description and the test row "how do I track my request" no longer expect a reference-code answer.
  The test script `testing/suite_system.py` was changed to expect "My Documents" and, for the census question, "census";
  re-run it before quoting the old pass counts for the Chatbot Module.
