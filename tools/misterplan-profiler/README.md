# MisterPlan Catalog Profiler (F5.1)

Local read-only utility to discover and profile MisterPlan export catalogs.

## Requirements

- PHP 8.1+ with extensions: `dom`, `mbstring`, `zip` (for real XLSX)

## Usage

```bash
php tools/misterplan-profiler/profile.php "/path/to/info hoteles"
```

Optional output directory (defaults to `var/f5-profile/` at repo root):

```bash
php tools/misterplan-profiler/profile.php "/path/to/source" --output=/path/to/output
```

## Outputs

Generated under `var/f5-profile/` (gitignored):

- `summary.json`
- `files.csv`, `hotels.csv`, `units.csv`
- `operators.csv`, `statuses.csv`, `payment_statuses.csv`
- `columns.csv`, `anomalies.csv`

## Tests

```bash
php tools/misterplan-profiler/tests/run_tests.php
```

Uses synthetic fixtures only — never real customer exports.

## Privacy

- Source directory is read-only; originals are never modified.
- Customer names are never written to outputs or logs.
