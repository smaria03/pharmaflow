# Lessons

Recurring mistakes made by the agent (or by me) and the rule that prevents them. One line each.
When a lesson becomes a hard rule, move it into CLAUDE.md.

| Date | What went wrong | Rule from now on |
|------|-----------------|------------------|
| 2026-11-17 | "Files under 250 lines" clashed with "one CSS file": app.css passed 250 lines (313 after M2) and could not be split | The 250-line limit applies to PHP and JS. app.css may be longer but stays in commented sections; new rules go in the matching section (CLAUDE.md) |
| 2026-11-17 | A security finding (no Cache-Control on signed-in pages) was a false positive locally: PHP's default `session.cache_limiter=nocache` already sent no-store, so the new test passed before any code change | Don't rely on php.ini defaults (the FEUP server may differ). Set security headers in code (`Auth::guard`), and prove the test can fail, e.g. `php -d session.cache_limiter=public -S …` |
| 2026-11-22 | Two security items deferred from M9 (session id regeneration after a password change, and the password-change race with an admin reset) were never tracked and only got done in M6 after a reminder | Deferred security items go into TRACEABILITY as a Planned row the moment they're deferred |
| 2026-11-22 | Twice in one session a new e2e test passed alone and failed in the full run: it measured styles right after a click, before the new page's CSS had loaded, and it assumed only seed rows in a table that other specs add to | Run a new e2e test inside the full suite before calling it done. After a click that navigates, wait for `load` before reading styles or sizes. Never assume a list holds only seed rows; find rows by name. Third time (S4/S5): the wait now lives in the `signIn()` helpers of every spec that reads styles, so a test can't forget it. Spec files run in parallel workers on one database: a value read twice can change in between, so compare reads taken together, or test the invariant in an integration test |

- **A3, test stubs:** never make a stub slow for a value the app under test can reach (a ward code that e2e tests may
  give a nurse). `php -S` serves one request at a time, so one 3 s wait stalls every parallel browser and unrelated
  WebKit tests time out at random. Slow/failure scenarios that only unit or integration tests need go on values no
  seeded or test-created data uses (the MedAsset stub's `SLOW`).
