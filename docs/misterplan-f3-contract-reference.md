# MisterPlan F3 Data Contract — Reference for F5.1

This document summarizes the F3 contract assumptions used by the F5.1 profiler.
Do not modify without human review.

## File formats

- MisterPlan exports may use extension `.xlsx` but contain HTML tabular content.
- Format must be detected by physical content, not extension.
- Real XLSX (OOXML) is also possible.

## Expected columns

| Raw name     | Normalized key   |
|--------------|------------------|
| Fecha Reserva| fecha_reserva    |
| Alojamiento  | alojamiento      |
| Elemento     | elemento         |
| Id reserva   | id_reserva       |
| Fecha entrada| fecha_entrada    |
| Fecha salida | fecha_salida     |
| noches       | noches           |
| Cliente      | cliente          |
| Importe      | importe          |
| Comisión     | comision         |
| Estado       | estado           |
| ¿Pagada?     | pagada           |
| Operador     | operador         |

## Internal HTML attributes

- `id_casa` — MisterPlan hotel identifier
- `id_reserva` — reservation identifier (never exported individually by F5.1)

## Known hotels (expected, not exhaustive)

| id_casa | Name              |
|---------|-------------------|
| 580392  | S30 Reina Victoria|
| 581286  | Prado Sastre      |
| 582165  | La Plaza          |
| 582720  | Velázquez         |
| 583819  | Mercado           |
| 584632  | La Plaza 2        |

## Date semantics for F5.1

- `first_seen` / `last_seen` on units: based on **Fecha entrada** (check-in).
- `booking_first_seen` / `booking_last_seen`: based on **Fecha Reserva**.

## Privacy

- Column `Cliente` may be read for null/presence counts only.
- Never write customer names to versionable outputs.
