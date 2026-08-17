<?php

declare(strict_types=1);

namespace MisterPlanProfiler;

final class CatalogAggregator
{
    /** @var array<string, mixed> */
    private array $summary = [];

    /** @var list<array<string, mixed>> */
    private array $files = [];

    /** @var array<string, array<string, mixed>> */
    private array $hotels = [];

    /** @var array<string, array<string, mixed>> */
    private array $units = [];

    /** @var array<string, array<string, mixed>> */
    private array $operators = [];

    /** @var array<string, array<string, mixed>> */
    private array $statuses = [];

    /** @var array<string, array<string, mixed>> */
    private array $paymentStatuses = [];

    /** @var array<string, array<string, mixed>> */
    private array $columns = [];

    /** @var list<array<string, mixed>> */
    private array $anomalies = [];

    /** @var array<string, true> */
    private array $reservationHashesGlobal = [];

    private int $duplicateReservationIdsTotal = 0;
    private int $invalidBookingDates = 0;
    private int $invalidCheckinDates = 0;
    private int $invalidCheckoutDates = 0;
    private int $invalidMoneyGross = 0;
    private int $invalidMoneyCommission = 0;
    private int $nullMoneyGross = 0;
    private int $nullMoneyCommission = 0;
    private int $validMoneyGross = 0;
    private int $validMoneyCommission = 0;
    private int $nightMismatches = 0;
    private int $rowsWithCustomer = 0;
    private int $rowsWithoutCustomer = 0;
    private int $rowsWithIdReserva = 0;
    private int $rowsWithoutIdReserva = 0;

    /** @var array<string, true> */
    private array $unexpectedColumns = [];

    /** @var array<string, true> */
    private array $missingExpectedColumns = [];

    public function __construct(
        private readonly string $sourceDirectory,
    ) {
    }

    /**
     * @param array<string, mixed> $fileMeta
     */
    public function addFileResult(
        array $fileMeta,
        ?ParseResult $parseResult,
        string $detectedFormat,
    ): void {
        $meta = FilenameMetadata::extract($fileMeta['relative_path']);
        $parseStatus = $parseResult?->parseStatus ?? 'failed';
        $rowsDetected = $parseResult !== null ? count($parseResult->rows) : 0;
        $columnsCount = $parseResult !== null ? count($parseResult->rawColumns) : 0;
        $expected = $parseResult !== null
            ? count(array_intersect($parseResult->normalizedColumns, ColumnNormalizer::expectedKeys()))
                === count(ColumnNormalizer::expectedKeys())
            : false;

        $this->files[] = [
            'relative_path' => $fileMeta['relative_path'],
            'extension' => $fileMeta['extension'],
            'size_bytes' => $fileMeta['size_bytes'],
            'detected_format' => $detectedFormat,
            'folder_hotel_slug' => $meta['folder_hotel_slug'],
            'period_from_filename' => $meta['period_from'],
            'period_to_filename' => $meta['period_to'],
            'downloaded_at_from_filename' => $meta['downloaded_at'],
            'rows_detected' => $rowsDetected,
            'columns_detected_count' => $columnsCount,
            'has_expected_columns' => $expected ? 'yes' : 'no',
            'has_id_casa' => ($parseResult?->hasIdCasa ?? false) ? 'yes' : 'no',
            'has_id_reserva' => ($parseResult?->hasIdReserva ?? false) ? 'yes' : 'no',
            'parse_status' => $parseStatus,
            'warning_count' => $parseResult?->warningCount ?? 0,
            'error_count' => $parseResult?->errorCount ?? ($parseStatus === 'failed' ? 1 : 0),
        ];

        if ($parseResult !== null) {
            foreach ($parseResult->anomalies as $anomaly) {
                $this->anomalies[] = $anomaly;
            }

            foreach ($parseResult->rawColumns as $idx => $rawCol) {
                $norm = $parseResult->normalizedColumns[$idx] ?? ColumnNormalizer::normalize($rawCol);
                $this->trackColumn($rawCol, $norm, $fileMeta['relative_path']);
            }

            foreach ($parseResult->rows as $row) {
                $this->aggregateRow($row, $fileMeta['relative_path'], $meta['folder_hotel_slug'], $parseResult);
            }
        }
    }

    public function addAnomaly(array $anomaly): void
    {
        $this->anomalies[] = $anomaly;
    }

    private function trackColumn(string $raw, string $norm, string $relativePath): void
    {
        if (!isset($this->columns[$norm])) {
            $this->columns[$norm] = [
                'column_raw' => $raw,
                'normalized_column' => $norm,
                'files_count' => 0,
                'first_file' => $relativePath,
                'last_file' => $relativePath,
                'expected' => in_array($norm, ColumnNormalizer::expectedKeys(), true) ? 'yes' : 'no',
                '_files' => [],
            ];
        }

        $this->columns[$norm]['column_raw'] = $raw;
        $this->columns[$norm]['last_file'] = $relativePath;
        $this->columns[$norm]['_files'][$relativePath] = true;

        if ($this->columns[$norm]['expected'] === 'no') {
            $this->unexpectedColumns[$norm] = true;
        }
    }

    /**
     * @param array<string, mixed> $row
     */
    private function aggregateRow(
        array $row,
        string $relativePath,
        string $folderSlug,
        ParseResult $parseResult,
    ): void {
        $hotelName = trim((string) ($row['alojamiento'] ?? ''));
        $idCasa = trim((string) ($row['id_casa'] ?? $parseResult->idCasaFileLevel ?? ''));
        $elementRaw = trim((string) ($row['elemento'] ?? ''));
        $operatorRaw = trim((string) ($row['operador'] ?? ''));
        $statusRaw = trim((string) ($row['estado'] ?? ''));
        $paymentRaw = trim((string) ($row['pagada'] ?? ''));
        $customer = trim((string) ($row['cliente'] ?? ''));

        if ($customer !== '') {
            $this->rowsWithCustomer++;
        } else {
            $this->rowsWithoutCustomer++;
        }

        $resId = trim((string) ($row['id_reserva'] ?? ''));
        if ($resId !== '') {
            $this->rowsWithIdReserva++;
            $hash = hash('sha256', $idCasa . '|' . $resId);
            if (isset($this->reservationHashesGlobal[$hash])) {
                $this->duplicateReservationIdsTotal++;
            }
            $this->reservationHashesGlobal[$hash] = true;
        } else {
            $this->rowsWithoutIdReserva++;
        }

        $checkIn = DateParser::parse(isset($row['fecha_entrada']) ? (string) $row['fecha_entrada'] : null);
        $checkOut = DateParser::parse(isset($row['fecha_salida']) ? (string) $row['fecha_salida'] : null);
        $bookingDate = DateParser::parse(isset($row['fecha_reserva']) ? (string) $row['fecha_reserva'] : null);
        $nightsRaw = trim((string) ($row['noches'] ?? ''));

        if (isset($row['fecha_reserva']) && trim((string) $row['fecha_reserva']) !== '' && $bookingDate === null) {
            $this->invalidBookingDates++;
            $this->anomalies[] = [
                'relative_path' => $relativePath,
                'severity' => 'warning',
                'code' => 'invalid_booking_date',
                'message' => 'Invalid booking date format',
                'row_number' => (string) ($row['_row_number'] ?? ''),
                'hotel_slug' => $folderSlug,
            ];
        }

        if (isset($row['fecha_entrada']) && trim((string) $row['fecha_entrada']) !== '' && $checkIn === null) {
            $this->invalidCheckinDates++;
            $this->anomalies[] = [
                'relative_path' => $relativePath,
                'severity' => 'warning',
                'code' => 'invalid_checkin',
                'message' => 'Invalid check-in date format',
                'row_number' => (string) ($row['_row_number'] ?? ''),
                'hotel_slug' => $folderSlug,
            ];
        }

        if (isset($row['fecha_salida']) && trim((string) $row['fecha_salida']) !== '' && $checkOut === null) {
            $this->invalidCheckoutDates++;
            $this->anomalies[] = [
                'relative_path' => $relativePath,
                'severity' => 'warning',
                'code' => 'invalid_checkout',
                'message' => 'Invalid check-out date format',
                'row_number' => (string) ($row['_row_number'] ?? ''),
                'hotel_slug' => $folderSlug,
            ];
        }

        if ($checkIn !== null && $checkOut !== null && $checkOut <= $checkIn) {
            $this->anomalies[] = [
                'relative_path' => $relativePath,
                'severity' => 'warning',
                'code' => 'invalid_checkout',
                'message' => 'Check-out is not after check-in',
                'row_number' => (string) ($row['_row_number'] ?? ''),
                'hotel_slug' => $folderSlug,
            ];
        }

        if ($checkIn !== null && $checkOut !== null && $nightsRaw !== '') {
            $expectedNights = (int) $checkIn->diff($checkOut)->days;
            $actualNights = is_numeric($nightsRaw) ? (int) $nightsRaw : null;
            if ($actualNights !== null && $actualNights !== $expectedNights) {
                $this->nightMismatches++;
                $this->anomalies[] = [
                    'relative_path' => $relativePath,
                    'severity' => 'warning',
                    'code' => 'night_count_mismatch',
                    'message' => 'Nights value does not match date range',
                    'row_number' => (string) ($row['_row_number'] ?? ''),
                    'hotel_slug' => $folderSlug,
                ];
            }
        }

        $grossClass = MoneyParser::classify(isset($row['importe']) ? (string) $row['importe'] : null);
        match ($grossClass) {
            MoneyParser::VALID => $this->validMoneyGross++,
            MoneyParser::INVALID => $this->invalidMoneyGross++,
            default => $this->nullMoneyGross++,
        };
        if ($grossClass === MoneyParser::INVALID) {
            $this->anomalies[] = [
                'relative_path' => $relativePath,
                'severity' => 'warning',
                'code' => 'invalid_money',
                'message' => 'Invalid gross amount format',
                'row_number' => (string) ($row['_row_number'] ?? ''),
                'hotel_slug' => $folderSlug,
            ];
        }

        $commClass = MoneyParser::classify(isset($row['comision']) ? (string) $row['comision'] : null);
        match ($commClass) {
            MoneyParser::VALID => $this->validMoneyCommission++,
            MoneyParser::INVALID => $this->invalidMoneyCommission++,
            default => $this->nullMoneyCommission++,
        };
        if ($commClass === MoneyParser::INVALID) {
            $this->anomalies[] = [
                'relative_path' => $relativePath,
                'severity' => 'warning',
                'code' => 'invalid_money',
                'message' => 'Invalid commission amount format',
                'row_number' => (string) ($row['_row_number'] ?? ''),
                'hotel_slug' => $folderSlug,
            ];
        }

        $hotelKey = ($idCasa !== '' ? $idCasa : 'unknown') . '|' . TextNormalizer::fold($hotelName);
        if (!isset($this->hotels[$hotelKey])) {
            $this->hotels[$hotelKey] = [
                'folder_slug' => $folderSlug,
                'misterplan_hotel_id' => $idCasa,
                'hotel_name_raw' => $hotelName,
                'files_count' => 0,
                'rows_count' => 0,
                'first_seen' => DateParser::format($checkIn),
                'last_seen' => DateParser::format($checkIn),
                'name_variants_count' => 0,
                'status' => KnownHotels::status($idCasa !== '' ? $idCasa : null),
                '_files' => [],
                '_name_variants' => [],
            ];
        }

        $this->hotels[$hotelKey]['rows_count']++;
        $this->hotels[$hotelKey]['_files'][$relativePath] = true;
        if ($hotelName !== '') {
            $this->hotels[$hotelKey]['_name_variants'][TextNormalizer::fold($hotelName)] = $hotelName;
        }
        $this->updateDateRange($this->hotels[$hotelKey], 'first_seen', 'last_seen', $checkIn);

        if ($idCasa !== '' && KnownHotels::status($idCasa) === 'unknown_hotel') {
            $this->anomalies[] = [
                'relative_path' => $relativePath,
                'severity' => 'info',
                'code' => 'unknown_hotel',
                'message' => 'Unknown MisterPlan hotel id: ' . $idCasa,
                'row_number' => (string) ($row['_row_number'] ?? ''),
                'hotel_slug' => $folderSlug,
            ];
        }

        if ($elementRaw !== '') {
            $unitKey = ($idCasa !== '' ? $idCasa : $folderSlug) . '|' . $elementRaw;
            $inferred = TextNormalizer::inferExternalCode($elementRaw);
            if (!isset($this->units[$unitKey])) {
                $this->units[$unitKey] = [
                    'hotel_slug' => $folderSlug,
                    'misterplan_hotel_id' => $idCasa,
                    'hotel_name_raw' => $hotelName,
                    'element_raw' => $elementRaw,
                    'normalized_element' => TextNormalizer::normalizeElement($elementRaw),
                    'inferred_external_code' => $inferred['code'] ?? '',
                    'inference_confidence' => $inferred['confidence'],
                    'first_seen' => DateParser::format($checkIn),
                    'last_seen' => DateParser::format($checkIn),
                    'booking_first_seen' => DateParser::format($bookingDate),
                    'booking_last_seen' => DateParser::format($bookingDate),
                    'occurrences' => 0,
                    'files_count' => 0,
                    'potential_alias_group' => '',
                    'notes' => '',
                    '_files' => [],
                ];
            }
            $this->units[$unitKey]['occurrences']++;
            $this->units[$unitKey]['_files'][$relativePath] = true;
            $this->updateDateRange($this->units[$unitKey], 'first_seen', 'last_seen', $checkIn);
            $this->updateDateRange($this->units[$unitKey], 'booking_first_seen', 'booking_last_seen', $bookingDate);
        }

        if ($operatorRaw !== '') {
            $opKey = TextNormalizer::normalizeOperator($operatorRaw);
            if (!isset($this->operators[$opKey])) {
                $this->operators[$opKey] = [
                    'operator_raw' => $operatorRaw,
                    'normalized_operator' => $opKey,
                    'occurrences' => 0,
                    'files_count' => 0,
                    'first_seen' => DateParser::format($checkIn),
                    'last_seen' => DateParser::format($checkIn),
                    '_files' => [],
                ];
            }
            $this->operators[$opKey]['occurrences']++;
            $this->operators[$opKey]['_files'][$relativePath] = true;
            $this->updateDateRange($this->operators[$opKey], 'first_seen', 'last_seen', $checkIn);
        }

        if ($statusRaw !== '') {
            $stKey = TextNormalizer::fold($statusRaw);
            if (!isset($this->statuses[$stKey])) {
                $this->statuses[$stKey] = [
                    'status_raw' => $statusRaw,
                    'normalized_candidate' => $stKey,
                    'occurrences' => 0,
                    'files_count' => 0,
                    'first_seen' => DateParser::format($checkIn),
                    'last_seen' => DateParser::format($checkIn),
                    '_files' => [],
                ];
            }
            $this->statuses[$stKey]['occurrences']++;
            $this->statuses[$stKey]['_files'][$relativePath] = true;
            $this->updateDateRange($this->statuses[$stKey], 'first_seen', 'last_seen', $checkIn);
        }

        if ($paymentRaw !== '') {
            $payKey = TextNormalizer::fold($paymentRaw);
            if (!isset($this->paymentStatuses[$payKey])) {
                $this->paymentStatuses[$payKey] = [
                    'payment_status_raw' => $paymentRaw,
                    'normalized_candidate' => $payKey,
                    'occurrences' => 0,
                    'files_count' => 0,
                    'first_seen' => DateParser::format($checkIn),
                    'last_seen' => DateParser::format($checkIn),
                    '_files' => [],
                ];
            }
            $this->paymentStatuses[$payKey]['occurrences']++;
            $this->paymentStatuses[$payKey]['_files'][$relativePath] = true;
            $this->updateDateRange($this->paymentStatuses[$payKey], 'first_seen', 'last_seen', $checkIn);
        }

        $expectedKeys = ColumnNormalizer::expectedKeys();
        foreach ($expectedKeys as $expectedKey) {
            if (!in_array($expectedKey, $parseResult->normalizedColumns, true)) {
                $this->missingExpectedColumns[$expectedKey] = true;
            }
        }
    }

    /** @param array<string, mixed> $target */
    private function updateDateRange(array &$target, string $firstKey, string $lastKey, ?\DateTimeImmutable $date): void
    {
        if ($date === null) {
            return;
        }

        $formatted = DateParser::format($date);
        if ($target[$firstKey] === '' || ($target[$firstKey] !== '' && $formatted < $target[$firstKey])) {
            $target[$firstKey] = $formatted;
        }
        if ($target[$lastKey] === '' || ($target[$lastKey] !== '' && $formatted > $target[$lastKey])) {
            $target[$lastKey] = $formatted;
        }
    }

    public function assignAliasGroups(): void
    {
        /** @var array<string, list<string>> $groups */
        $groups = [];

        foreach ($this->units as $key => $unit) {
            $groupKey = ($unit['misterplan_hotel_id'] ?: $unit['hotel_slug']) . '|' . $unit['normalized_element'];
            if (($unit['inferred_external_code'] ?? '') !== '') {
                $groupKey = ($unit['misterplan_hotel_id'] ?: $unit['hotel_slug'])
                    . '|code:' . $unit['inferred_external_code']
                    . '|' . preg_replace('/^\d+\s+/u', '', $unit['normalized_element']);
            }
            $groups[$groupKey][] = $key;
        }

        $groupNumber = 1;
        foreach ($groups as $members) {
            if (count($members) < 2) {
                continue;
            }

            $rawValues = array_map(fn (string $k): string => $this->units[$k]['element_raw'], $members);
            if (count(array_unique($rawValues)) < 2) {
                continue;
            }

            $aliasId = 'alias_group_' . $groupNumber++;
            foreach ($members as $memberKey) {
                $this->units[$memberKey]['potential_alias_group'] = $aliasId;
                $this->units[$memberKey]['notes'] = 'Potential alias candidates share normalized identity';
            }
        }
    }

    /**
     * @param array<string, int> $filesByExtension
     * @param array<string, int> $filesByFormat
     */
    public function finalizeSummary(
        array $filesByExtension,
        array $filesByFormat,
        int $totalFiles,
        int $parsedFiles,
        int $emptyFiles,
        int $failedFiles,
        int $totalRows,
        int $filesWithInternalHotelId,
        int $filesWithoutInternalHotelId,
    ): void {
        foreach ($this->hotels as &$hotel) {
            $hotel['files_count'] = count($hotel['_files']);
            $hotel['name_variants_count'] = count($hotel['_name_variants']);
            unset($hotel['_files'], $hotel['_name_variants']);
        }
        unset($hotel);

        foreach ($this->units as &$unit) {
            $unit['files_count'] = count($unit['_files']);
            unset($unit['_files'], $unit['inference_confidence']);
        }
        unset($unit);

        foreach ($this->operators as &$operator) {
            $operator['files_count'] = count($operator['_files']);
            unset($operator['_files']);
        }
        unset($operator);

        foreach ($this->statuses as &$status) {
            $status['files_count'] = count($status['_files']);
            unset($status['_files']);
        }
        unset($status);

        foreach ($this->paymentStatuses as &$payment) {
            $payment['files_count'] = count($payment['_files']);
            unset($payment['_files']);
        }
        unset($payment);

        foreach ($this->columns as &$column) {
            $column['files_count'] = count($column['_files']);
            unset($column['_files']);
        }
        unset($column);

        $this->summary = [
            'source_directory' => $this->sourceDirectory,
            'generated_at' => (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format(DATE_ATOM),
            'total_files' => $totalFiles,
            'files_by_extension' => $filesByExtension,
            'files_by_detected_format' => $filesByFormat,
            'parsed_files' => $parsedFiles,
            'empty_files' => $emptyFiles,
            'failed_files' => $failedFiles,
            'total_rows' => $totalRows,
            'hotels_detected' => count($this->hotels),
            'units_detected' => count($this->units),
            'operators_detected' => count($this->operators),
            'statuses_detected' => count($this->statuses),
            'payment_statuses_detected' => count($this->paymentStatuses),
            'files_with_internal_hotel_id' => $filesWithInternalHotelId,
            'files_without_internal_hotel_id' => $filesWithoutInternalHotelId,
            'rows_with_customer' => $this->rowsWithCustomer,
            'rows_without_customer' => $this->rowsWithoutCustomer,
            'rows_with_id_reserva' => $this->rowsWithIdReserva,
            'rows_without_id_reserva' => $this->rowsWithoutIdReserva,
            'valid_gross_amount_rows' => $this->validMoneyGross,
            'invalid_gross_amount_rows' => $this->invalidMoneyGross,
            'null_gross_amount_rows' => $this->nullMoneyGross,
            'valid_commission_rows' => $this->validMoneyCommission,
            'invalid_commission_rows' => $this->invalidMoneyCommission,
            'null_commission_rows' => $this->nullMoneyCommission,
            'duplicate_misterplan_reservation_ids' => $this->duplicateReservationIdsTotal,
            'unexpected_columns' => array_keys($this->unexpectedColumns),
            'missing_expected_columns' => array_keys($this->missingExpectedColumns),
            'quality' => [
                'invalid_booking_dates' => $this->invalidBookingDates,
                'invalid_checkin_dates' => $this->invalidCheckinDates,
                'invalid_checkout_dates' => $this->invalidCheckoutDates,
                'night_mismatches' => $this->nightMismatches,
                'unknown_hotels' => count(array_filter($this->hotels, static fn (array $h): bool => $h['status'] === 'unknown_hotel')),
            ],
            'potential_unit_alias_groups' => count(array_filter(
                $this->units,
                static fn (array $u): bool => ($u['potential_alias_group'] ?? '') !== '',
            )),
            'date_semantics' => [
                'first_seen_field' => 'fecha_entrada',
                'last_seen_field' => 'fecha_entrada',
                'booking_first_seen_field' => 'fecha_reserva',
                'booking_last_seen_field' => 'fecha_reserva',
            ],
        ];
    }

    /** @return array<string, mixed> */
    public function getSummary(): array
    {
        return $this->summary;
    }

    /** @return list<array<string, mixed>> */
    public function getFiles(): array
    {
        return $this->files;
    }

    /** @return list<array<string, mixed>> */
    public function getHotels(): array
    {
        return array_values($this->hotels);
    }

    /** @return list<array<string, mixed>> */
    public function getUnits(): array
    {
        return array_values($this->units);
    }

    /** @return list<array<string, mixed>> */
    public function getOperators(): array
    {
        return array_values($this->operators);
    }

    /** @return list<array<string, mixed>> */
    public function getStatuses(): array
    {
        return array_values($this->statuses);
    }

    /** @return list<array<string, mixed>> */
    public function getPaymentStatuses(): array
    {
        return array_values($this->paymentStatuses);
    }

    /** @return list<array<string, mixed>> */
    public function getColumns(): array
    {
        return array_values($this->columns);
    }

    /** @return list<array<string, mixed>> */
    public function getAnomalies(): array
    {
        return $this->anomalies;
    }
}
