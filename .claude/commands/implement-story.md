---
description: Implement one SPEC.md requirement with the explore → plan → test → implement → verify loop
argument-hint: <requirement ID, e.g. M3>
---

Implement requirement $ARGUMENTS from SPEC.md.

1. **Explore:** read SPEC.md (the requirement, section 5 data model, section 6 status model if relevant),
   docs/ARCHITECTURE.md and only the existing files this requirement touches. Do not change anything yet.
2. **Plan:** list the files you will create or change, the service methods and their rules, and the tests
   (unit, integration, e2e) that prove every acceptance criterion. List any question where the spec is
   silent. STOP and wait for my approval.
3. **Tests first:** write the tests. Run them and show me that they fail for the right reason.
4. **Implement:** follow the layer rules in CLAUDE.md. Keep files under 250 lines.
5. **Verify:** run `composer test` (and `npx playwright test` if the requirement has an e2e test).
   Paste the real output. Run `php -l` on every changed PHP file.
6. **Review:** ask the `security-reviewer` subagent to review the changed files. Fix High and Medium findings.
7. **Record:** update docs/TRACEABILITY.md for $ARGUMENTS and propose a commit message
   `$ARGUMENTS: <what it does>`. Do not commit; I will review the diff and commit myself.
