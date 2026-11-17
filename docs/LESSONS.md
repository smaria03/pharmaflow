# Lessons

Recurring mistakes made by the agent (or by me) and the rule that prevents them. One line each.
When a lesson becomes a hard rule, move it into CLAUDE.md.

| Date | What went wrong | Rule from now on |
|------|-----------------|------------------|
| 2026-11-17 | "Files under 250 lines" clashed with "one CSS file": app.css passed 250 lines (313 after M2) and could not be split | The 250-line limit applies to PHP and JS. app.css may be longer but stays in commented sections; new rules go in the matching section (CLAUDE.md) |
| 2026-11-17 | A security finding (no Cache-Control on signed-in pages) was a false positive locally: PHP's default `session.cache_limiter=nocache` already sent no-store, so the new test passed before any code change | Don't rely on php.ini defaults (the FEUP server may differ). Set security headers in code (`Auth::guard`), and prove the test can fail, e.g. `php -d session.cache_limiter=public -S …` |
