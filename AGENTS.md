# Agent instructions — Reina Victoria Alicante Statistics

## Project context

Private hotel analytics platform on Laravel 13. Current phase: **F5.1 MisterPlan catalog profiling**.

## Rules

- Do not modify approved ADRs without human review.
- F3 MisterPlan data contract is authoritative for import assumptions.
- Never commit real MisterPlan exports or customer data.
- Profiling outputs go to gitignored paths: `var/f5-profile/`, `storage/analysis/`.

## F5.1 profiler

```bash
php tools/misterplan-profiler/profile.php "/path/to/source"
php tools/misterplan-profiler/tests/run_tests.php
```

See `tools/misterplan-profiler/README.md` and `docs/misterplan-f3-contract-reference.md`.

## Do not implement yet

Domain models, migrations, Laravel importers, dashboard, AI — those belong to later phases.
