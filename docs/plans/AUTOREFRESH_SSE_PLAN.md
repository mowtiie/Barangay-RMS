# Automatic updates by Server-Sent Events (defense item G11, step 2)

**Status:** BUILT 2026-11-08, not yet click-tested on MySQL. Host check passed on the live host (LiteSpeed: streams live, 10 open
connections fine), so the default cap is 8 (`SSE_MAX_CONNECTIONS`).
Step 1 (2026-11-08) is the timed refresh in `assets/js/ui.js` (`initAutoRefresh()`, 45 s staff, 15 s resident). The panelist
asked for "automatic, not interval", so this plan replaces the wait with a push from the server where the host allows it,
and keeps step 1 as the fallback.

## 1. Why SSE and not WebSockets

A WebSocket server is a program that must keep running and listen on its own port. Namecheap shared (cPanel) hosting runs
PHP per request, and Node apps only through Passenger, so a persistent WebSocket server is not available there. Options that
would work (a hosted WebSocket service, or a separate VPS) add a third party or a server to run. SSE needs only plain PHP:
the browser keeps one request open and the server writes a short message when something changed.

## 2. How it works

- `EventSource` in the page opens `events.php?topic=<name>`; the server answers `text/event-stream`.
- The endpoint releases the PHP session lock, checks the topic's permission, and about every 2 seconds runs one cheap query
  (a count plus the latest id or modified time) and compares it with the value it started with. On a difference it sends
  `event: changed` and ends; the page then runs the existing idle-or-note logic (reload when idle, a "Refresh now" note when
  busy). The stream also ends after about 25 seconds and the browser reconnects by itself.
- Watching the data (not hooking every write) means no write path can be forgotten, which a push service needs.
- No data is sent, only the word "changed". Permissions are the page's own. The request carries `X-Auto-Refresh`, so it never
  extends the 30-minute idle timeout.

## 3. The risk: shared hosting process limit

Namecheap limits concurrent PHP scripts per account (entry processes; about 20, 30 or 40 by plan, confirm on
[their guide](https://www.namecheap.com/support/knowledgebase/article.aspx/1127)). At the limit the whole site answers 508. An open
SSE connection is a running script, so:

1. SSE only on **staff** pages (bounded by the number of staff): Resident Verification, Document Requests, Court Reservations, and the bell.
2. A **hard cap** on open connections, enforced by the server with lock-file slots (`.env` `SSE_MAX_CONNECTIONS`, blank = a
   small safe number, now 8 after the host check passed at 10). When no slot is free the endpoint answers at once and the page keeps using the timed refresh.
3. A connection lasts about 25 seconds, and closes when the tab is hidden.
4. Residents stay on the 15 second refresh for now (unbounded count). They can move to SSE later with a short per-page limit
   and the same slot pool.

## 4. Check the host first

Output buffering is the other unknown (some servers hold the stream until the script ends). `scripts/diagnostics/sse-check.php`
is a standalone page for this:

1. Copy it to the web root of the host, set `$KEY` at the top to any private text, open `sse-check.php?k=YOUR_KEY`.
2. **Test 1** shows whether ten messages arrive one per second (PASS) or all at the end (buffered: FAIL).
3. **Test 2** opens N connections that stay open for a chosen time and then checks that a normal request still answers. Start at
   3 and raise it. The largest number that passes, minus a margin, is the cap for `SSE_MAX_CONNECTIONS`.
4. Delete the file when done. It refuses to run while `$KEY` is empty, so it is safe in the repo.

Locally on XAMPP the stream arrived one message per second with the headers set (checked 2026-11-08 with PHP's built-in server).

## 5. If the host fails the check

- Buffered output: try the host-specific fixes (`X-Accel-Buffering`, compression off, `.htaccess`), else ask the host; if it
  cannot be fixed, SSE is dropped and step 1 stays.
- Very low connection limit (under about 3 free slots): keep step 1 only.

## 6. Build outline (after a PASS)

| Piece | Work |
|---|---|
| `modules/shared/events.php` | Topic table (name, permission, signature SQL); slot lock; stream loop; sends `changed`. |
| `includes/sse.php` | Topic table and signatures, `SSE_MAX_CONNECTIONS`, lock-file slots under `uploads/.sse/`, the page attributes (`sse_region_attrs()`). |
| `assets/js/ui.js` | `initAutoRefresh()` uses `EventSource` when the page sets `data-autorefresh-topic`; on `changed` runs the same reload/note logic; falls back to timed checks on error, 'busy' reply or hidden tab. |
| Pages | Add `data-autorefresh-topic` next to the existing `data-autorefresh` on the three staff lists. |
| `.env` | `SSE_MAX_CONNECTIONS` (blank = 8) in `.env.example` and `docs/guides/ENV.md` section 4. |
| Docs | MODULE_SPEC "Automatic page refresh", regression checklist, DEPLOYMENT_GUIDE (the buffering check). |

## 7. For the adviser and the paper

State it as "server push using Server-Sent Events, with a timed refresh as the fallback". Do not call it WebSockets. The paper's
technology list gains Server-Sent Events (a browser feature, no library). No table or column changes.
