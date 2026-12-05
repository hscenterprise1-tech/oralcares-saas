<?php

namespace App\Services\Marketing;

use App\Models\MarketingContact;
use App\Models\MarketingContactImportRow;
use App\Models\MarketingTag;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ContactImportService
{
    /** Every column a file can carry; phone is the only one that must be present. */
    public const FIELDS = ['name', 'phone', 'organization', 'email', 'designation', 'type', 'website', 'address', 'area', 'city', 'state', 'pincode', 'source', 'notes', 'tags'];

    /**
     * Generate official CSV template content.
     */
    public function getCsvTemplate(): string
    {
        $headers = ['name', 'phone', 'organization', 'email', 'designation', 'type', 'website', 'address', 'area', 'city', 'state', 'pincode', 'source', 'notes', 'tags'];
        $rows = [
            ['Rahul Patel', '919876543210', 'Patel Dental Clinic', 'rahul@pateldental.in', 'Owner', 'Dental', 'pateldental.in', '12 Alkapuri Society', 'Alkapuri', 'Vadodara', 'Gujarat', '390007', 'IDA directory', 'Has 3 chairs', 'Dentist|Prospect'],
            ['', '919825012345', 'Shah Physio Care', '', '', 'Physiotherapy', '', '', 'Navrangpura', 'Ahmedabad', 'Gujarat', '380009', 'Justdial', '', 'Physio'],
        ];

        $output = fopen('php://temp', 'r+');
        fputcsv($output, $headers);

        foreach ($rows as $row) {
            fputcsv($output, $row);
        }

        rewind($output);
        $content = stream_get_contents($output);
        fclose($output);

        return $content;
    }

    /**
     * Parse uploaded file into raw data rows.
     */
    public function parseFile(UploadedFile $file): array
    {
        $extension = strtolower($file->getClientOriginalExtension());
        $path = $file->getRealPath();

        if ($extension === 'csv' || $extension === 'txt') {
            return $this->parseCsv($path);
        }

        if ($extension === 'xlsx') {
            return $this->parseXlsx($path);
        }

        return $this->parseCsv($path);
    }

    /**
     * Preview import file with validation, duplicate detection, and column mapping.
     */
    public function previewImport(UploadedFile $file, array $customMapping = [], ?int $orgId = null): array
    {
        $rawRows = $this->parseFile($file);

        if (empty($rawRows)) {
            return [
                'total_rows' => 0,
                'valid_rows' => 0,
                'invalid_rows' => 0,
                'duplicate_rows' => 0,
                'new_contacts' => 0,
                'columns' => [],
                'column_mapping' => [],
                'preview' => [],
                'rows' => [],
            ];
        }

        // Header row
        $headers = array_shift($rawRows);
        $cleanHeaders = array_map(fn ($h) => strtolower(trim((string) $h)), $headers);

        // Auto-detect or use custom column mapping
        $mapping = $this->resolveColumnMapping($cleanHeaders, $customMapping);

        // Fetch existing contacts for DB duplicate checks (phone is the authoritative match;
        // organization name is a secondary signal surfaced for human review, not auto-blocked).
        $existingContacts = MarketingContact::query()
            ->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
            ->select(['id', 'name', 'phone', 'normalized_phone', 'organization', 'created_at'])
            ->get();

        $existingByPhone = $existingContacts->keyBy('normalized_phone');
        $existingByOrg = $existingContacts
            ->filter(fn ($c) => ! empty($c->organization))
            ->groupBy(fn ($c) => Str::lower(trim((string) $c->organization)));

        $processedRows = [];
        $seenFilePhones = [];

        $totalRows = count($rawRows);
        $validRowsCount = 0;
        $invalidRowsCount = 0;
        $duplicateRowsCount = 0;
        $newContactsCount = 0;

        foreach ($rawRows as $index => $row) {
            $values = [];
            foreach (self::FIELDS as $field) {
                $values[$field] = isset($mapping[$field], $row[$mapping[$field]]) ? trim((string) $row[$mapping[$field]]) : '';
            }

            $phoneVal = $values['phone'];
            $orgVal = $values['organization'];
            $cityVal = $values['city'];
            $stateVal = $values['state'];
            $areaVal = $values['area'];
            $tagsVal = $values['tags'];

            /*
             * A clinic list often has only the clinic's name and a number. The
             * clinic name then stands in for the person, so those rows are
             * importable instead of being thrown out as "name required".
             */
            $nameVal = $values['name'] !== '' ? $values['name'] : $orgVal;
            $values['name'] = $nameVal;

            $normalizedPhone = PhoneNormalizer::normalize($phoneVal);
            $isValidPhone = PhoneNormalizer::isValid($phoneVal);
            $isValidName = $nameVal !== '';

            $status = 'VALID';
            $errorMsg = null;
            $existingContactInfo = null;

            $orgMatch = ! empty($orgVal) ? $existingByOrg->get(Str::lower(trim($orgVal))) : null;

            if (! $isValidName) {
                $status = 'INVALID';
                $errorMsg = 'Needs a name or an organization name.';
            } elseif (! $isValidPhone || empty($normalizedPhone)) {
                $status = 'INVALID';
                $errorMsg = 'Invalid phone number format.';
            } elseif (isset($seenFilePhones[$normalizedPhone])) {
                $status = 'FILE_DUPLICATE';
                $errorMsg = 'Duplicate phone number inside uploaded file.';
            } elseif ($existingByPhone->has($normalizedPhone)) {
                $status = 'EXISTS_IN_DB';
                $errorMsg = 'A contact with this mobile number already exists.';
                $existingContactInfo = $this->formatExistingContact($existingByPhone->get($normalizedPhone));
            } elseif ($orgMatch) {
                // Same organization name, different phone number — likely another
                // person at the same clinic/hospital. Flagged for review, not blocked.
                $status = 'POSSIBLE_DUPLICATE_ORG';
                $errorMsg = 'Another contact from this organization already exists — please confirm this is a different person.';
                $existingContactInfo = $this->formatExistingContact($orgMatch->first());
            }

            if ($status === 'INVALID') {
                $invalidRowsCount++;
            } elseif ($status === 'FILE_DUPLICATE' || $status === 'EXISTS_IN_DB') {
                $duplicateRowsCount++;
                $seenFilePhones[$normalizedPhone] = true;
            } else {
                // VALID and POSSIBLE_DUPLICATE_ORG rows are both importable —
                // the org-match is a heads-up, not a block.
                $validRowsCount++;
                $newContactsCount++;
                $seenFilePhones[$normalizedPhone] = true;
            }

            $processedRows[] = $values + [
                'row_number' => $index + 2, // 1-based + header
                'normalized_phone' => $normalizedPhone,
                'status' => $status,
                'error_message' => $errorMsg,
                'existing_contact' => $existingContactInfo,
            ];
        }

        return [
            'total_rows' => $totalRows,
            'valid_rows' => $validRowsCount,
            'invalid_rows' => $invalidRowsCount,
            'duplicate_rows' => $duplicateRowsCount,
            'new_contacts' => $newContactsCount,
            'columns' => $cleanHeaders,
            'column_mapping' => $mapping,
            /* What the file's columns were read as, and the ones nothing read — so a skipped column is visible, not silent. */
            'detected_columns' => collect($mapping)->map(fn ($index) => $cleanHeaders[$index] ?? null)->filter()->all(),
            'ignored_columns' => collect($cleanHeaders)->filter(fn ($header, $index) => $header !== '' && ! in_array($index, $mapping, true))->values()->all(),
            'preview' => array_slice($processedRows, 0, 20),
            'rows' => $processedRows,
        ];
    }

    /**
     * Process bulk import execution inside transaction.
     *
     * @param  array  $rows  Validated row data from the preview step
     * @param  ?int  $orgId  Tenant organisation ID
     * @param  ?int  $userId  Acting user ID
     * @param  ?int  $importId  The MarketingContactImport record ID to stamp on created contacts
     */
    public function processImport(array $rows, ?int $orgId = null, ?int $userId = null, ?int $importId = null, ?string $consentSource = null): array
    {
        $importedCount = 0;
        $skippedCount = 0;
        $duplicateCount = 0;
        $invalidCount = 0;

        /*
         * Membership rows are collected and inserted in one go rather than one
         * at a time: a ten-thousand-row file would otherwise mean ten thousand
         * round trips inside the transaction.
         */
        $memberships = [];
        $rowNumber = 0;

        /*
         * `$importId` has to be captured here. It is what stamps every created
         * contact with the batch it came from, and without it in the `use`
         * clause the closure raised an undefined-variable error on the first
         * row — so a small import returned 500 and a queued one silently wrote
         * contacts with no batch at all. Batch traceability is the whole point
         * of this argument.
         */
        DB::transaction(function () use ($rows, $orgId, $userId, $importId, $consentSource, &$importedCount, &$skippedCount, &$duplicateCount, &$invalidCount, &$memberships, &$rowNumber) {
            $existingDbPhones = MarketingContact::query()
                ->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
                ->pluck('id', 'normalized_phone')
                ->toArray();

            $processedFilePhones = [];

            foreach ($rows as $row) {
                $status = $row['status'] ?? 'VALID';

                if ($status === 'INVALID') {
                    $invalidCount++;
                    $rowNumber++;
                    $memberships[] = self::membershipRow($importId, null, $rowNumber, MarketingContactImportRow::OUTCOME_INVALID, $row, $row['error_message'] ?? 'Marked invalid during preview');

                    continue;
                }

                $normalizedPhone = PhoneNormalizer::normalize($row['phone'] ?? '');

                $displayName = trim((string) ($row['name'] ?? '')) !== '' ? trim($row['name']) : trim((string) ($row['organization'] ?? ''));

                if (empty($normalizedPhone) || $displayName === '') {
                    $invalidCount++;
                    $rowNumber++;
                    $memberships[] = self::membershipRow($importId, null, $rowNumber, MarketingContactImportRow::OUTCOME_INVALID, $row, 'Missing a name or a usable phone number');

                    continue;
                }

                if (isset($existingDbPhones[$normalizedPhone]) || isset($processedFilePhones[$normalizedPhone])) {
                    $duplicateCount++;
                    $skippedCount++;
                    $rowNumber++;

                    /*
                     * The contact is not created again — but this file did
                     * contain them, and that is the fact the batch page needs.
                     * A repeat *within the same file* has no membership row of
                     * its own: the unique index would reject it, and counting
                     * one person twice would inflate the batch.
                     */
                    /*
                     * Only a contact that existed *before* this run gets a
                     * membership row here. A phone repeated later in the same
                     * file already has one from the row that created it, and a
                     * second would violate the one-row-per-contact-per-import
                     * rule the batch's counts depend on.
                     */
                    if (isset($existingDbPhones[$normalizedPhone]) && ! isset($processedFilePhones[$normalizedPhone])) {
                        $memberships[] = self::membershipRow(
                            $importId,
                            $existingDbPhones[$normalizedPhone],
                            $rowNumber,
                            MarketingContactImportRow::OUTCOME_EXISTING,
                            $row,
                            null
                        );
                    }

                    continue;
                }

                // Create contact — stamp the import batch so it is traceable
                $contact = MarketingContact::create([
                    'organization_id' => $orgId,
                    'import_id' => $importId,
                    'name' => $displayName,
                    'phone' => trim($row['phone']),
                    'normalized_phone' => $normalizedPhone,
                    'organization' => $this->clean($row['organization'] ?? null),
                    'email' => $this->clean($row['email'] ?? null, 255),
                    'designation' => $this->clean($row['designation'] ?? null, 120),
                    'contact_type' => $this->clean($row['type'] ?? null, 40),
                    'website' => $this->clean($row['website'] ?? null, 255),
                    'address' => $this->clean($row['address'] ?? null, 500),
                    'city' => $this->clean($row['city'] ?? null),
                    'state' => $this->clean($row['state'] ?? null),
                    'area' => $this->clean($row['area'] ?? null),
                    'pincode' => $this->clean($row['pincode'] ?? null, 10),
                    'source' => $this->clean($row['source'] ?? null, 120) ?? $consentSource,
                    'notes' => $this->clean($row['notes'] ?? null, 2000),
                    'marketing_status' => 'active',
                    'consent_source' => $consentSource,
                    'consent_recorded_at' => $consentSource ? now() : null,
                    'consent_recorded_by' => $consentSource ? $userId : null,
                    'created_by_user_id' => $userId,
                ]);

                // Attach tags
                if (! empty($row['tags'])) {
                    $tagNames = preg_split('/[|,;]+/', (string) $row['tags']);
                    $tagIds = [];

                    foreach ($tagNames as $tagName) {
                        $cleanTag = trim($tagName);
                        if (empty($cleanTag)) {
                            continue;
                        }

                        $slug = Str::slug($cleanTag);
                        $tag = MarketingTag::firstOrCreate(
                            [
                                'organization_id' => $orgId,
                                'slug' => $slug,
                            ],
                            [
                                'name' => $cleanTag,
                                'color' => 'neutral',
                            ]
                        );

                        $tagIds[] = $tag->id;
                    }

                    if (! empty($tagIds)) {
                        $contact->tags()->sync(array_unique($tagIds));
                    }
                }

                $processedFilePhones[$normalizedPhone] = true;
                $importedCount++;
                $rowNumber++;
                $memberships[] = self::membershipRow($importId, $contact->id, $rowNumber, MarketingContactImportRow::OUTCOME_CREATED, $row, null);
            }

            if ($importId !== null && $memberships !== []) {
                foreach (array_chunk($memberships, 500) as $chunk) {
                    MarketingContactImportRow::insert($chunk);
                }
            }
        });

        return [
            'imported_count' => $importedCount,
            'skipped_count' => $skippedCount,
            'duplicate_count' => $duplicateCount,
            'invalid_count' => $invalidCount,
        ];
    }

    /** A trimmed, length-capped value, or null when the cell was empty. */
    protected function clean(mixed $value, int $max = 255): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : mb_substr($value, 0, $max);
    }

    /**
     * Shape an existing contact record for duplicate-review display in the import preview.
     *
     * @return array{id: int, name: string, phone: string, organization: ?string, added_on: string}
     */
    protected function formatExistingContact(MarketingContact $contact): array
    {
        return [
            'id' => $contact->id,
            'name' => $contact->name,
            'phone' => $contact->phone,
            'organization' => $contact->organization,
            'added_on' => $contact->created_at?->toDateString(),
        ];
    }

    /**
     * Resolve CSV/XLSX header column mapping.
     */
    protected function resolveColumnMapping(array $headers, array $customMapping): array
    {
        $mapping = [];
        $headerMap = array_flip($headers);

        $aliases = [
            'name' => ['name', 'contact_name', 'contact name', 'full_name', 'full name', 'first_name', 'client_name', 'doctor_name', 'doctor name', 'doctor', 'person', 'owner', 'owner name'],
            'phone' => ['phone', 'mobile', 'phone_number', 'phone number', 'contact_number', 'contact number', 'mobile_number', 'mobile number', 'mobile no', 'mobile no.', 'phone no', 'tel', 'whatsapp', 'whatsapp number', 'contact no', 'contact'],
            'organization' => ['organization', 'organisation', 'company', 'company name', 'clinic', 'clinic name', 'hospital', 'hospital name', 'business', 'business name', 'org', 'firm'],
            'email' => ['email', 'e-mail', 'email id', 'email address', 'mail'],
            'designation' => ['designation', 'role', 'title', 'position'],
            'type' => ['type', 'contact type', 'specialty', 'specialization', 'speciality', 'practice', 'practice type'],
            'website' => ['website', 'web', 'url', 'site', 'website url'],
            'address' => ['address', 'full address', 'street', 'location address'],
            'area' => ['area', 'locality', 'zone', 'neighbourhood', 'neighborhood', 'sector'],
            'city' => ['city', 'town', 'district', 'location'],
            'state' => ['state', 'province', 'region'],
            'pincode' => ['pincode', 'pin code', 'pin', 'zip', 'zipcode', 'postal code', 'postcode'],
            'source' => ['source', 'lead source', 'origin', 'list'],
            'notes' => ['notes', 'note', 'remarks', 'remark', 'comments', 'comment'],
            'tags' => ['tags', 'tag', 'category', 'categories', 'segment', 'group'],
        ];

        foreach (self::FIELDS as $field) {
            if (isset($customMapping[$field]) && is_numeric($customMapping[$field])) {
                $mapping[$field] = (int) $customMapping[$field];

                continue;
            }

            /*
             * A column the file does not have stays unmapped. It used to fall
             * back to column 0, so a file with no "phone" header quietly read
             * the first column — usually the name — as the phone number.
             */
            foreach ($aliases[$field] as $alias) {
                if (isset($headerMap[$alias])) {
                    $mapping[$field] = $headerMap[$alias];
                    break;
                }
            }
        }

        return $mapping;
    }

    /**
     * Parse CSV file with BOM stripping and delimiter detection.
     */
    protected function parseCsv(string $filePath): array
    {
        $content = file_get_contents($filePath);
        // Strip UTF-8 BOM
        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content);

        $lines = preg_split('/\r\n|\r|\n/', $content);
        $rows = [];

        // Auto-detect delimiter
        $sampleLine = $lines[0] ?? '';
        $delimiter = ',';
        if (substr_count($sampleLine, ';') > substr_count($sampleLine, ',')) {
            $delimiter = ';';
        } elseif (substr_count($sampleLine, "\t") > substr_count($sampleLine, ',')) {
            $delimiter = "\t";
        }

        foreach ($lines as $line) {
            if (trim($line) === '') {
                continue;
            }
            $parsed = str_getcsv($line, $delimiter);
            if (! empty($parsed)) {
                $rows[] = $parsed;
            }
        }

        return $rows;
    }

    /**
     * Parse basic XLSX worksheet XML if zip extension available, else fallback to CSV parser.
     */
    protected function parseXlsx(string $filePath): array
    {
        if (! class_exists('ZipArchive')) {
            return $this->parseCsv($filePath);
        }

        $zip = new \ZipArchive;
        if ($zip->open($filePath) !== true) {
            return $this->parseCsv($filePath);
        }

        /*
         * Text inside a cell can be split into formatted runs (<r><t>…</t></r>),
         * which a plain `->t` read returns as empty — so every rich-text cell
         * used to import blank. Concatenating all the <t> nodes covers both.
         */
        $sharedStrings = [];
        $sharedStringsXml = $zip->getFromName('xl/sharedStrings.xml');
        if ($sharedStringsXml) {
            $xml = simplexml_load_string($sharedStringsXml);
            if ($xml) {
                foreach ($xml->si as $val) {
                    $text = '';
                    foreach ($val->xpath('.//*[local-name()="t"]') ?: [] as $part) {
                        $text .= (string) $part;
                    }
                    $sharedStrings[] = $text;
                }
            }
        }

        $sheetXml = $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();

        if (! $sheetXml) {
            return [];
        }

        $xml = simplexml_load_string($sheetXml);
        if (! $xml) {
            return [];
        }

        $rows = [];
        foreach ($xml->sheetData->row as $row) {
            /*
             * Cells are placed by their reference (A1, C1…), not by order of
             * appearance. A blank cell is simply absent from the XML, so reading
             * them in order slid every later value one column to the left — a
             * missing email shifted the city into the email column.
             */
            $rowData = [];
            $highest = -1;

            foreach ($row->c as $cell) {
                $type = (string) $cell['t'];
                $value = $type === 'inlineStr' ? $this->inlineText($cell) : (string) $cell->v;

                if ($type === 's' && isset($sharedStrings[(int) $value])) {
                    $value = $sharedStrings[(int) $value];
                }

                $column = $this->columnIndex((string) $cell['r'], $highest + 1);
                $rowData[$column] = $value;
                $highest = max($highest, $column);
            }

            if ($highest >= 0 && array_filter($rowData, fn ($v) => trim((string) $v) !== '') !== []) {
                $filled = [];
                for ($i = 0; $i <= $highest; $i++) {
                    $filled[] = $rowData[$i] ?? '';
                }
                $rows[] = $filled;
            }
        }

        return $rows;
    }

    /** The zero-based column of a cell reference such as "C12"; the fallback when none is given. */
    protected function columnIndex(string $reference, int $fallback): int
    {
        if (! preg_match('/^([A-Z]+)/i', $reference, $m)) {
            return $fallback;
        }

        $index = 0;
        foreach (str_split(strtoupper($m[1])) as $letter) {
            $index = $index * 26 + (ord($letter) - 64);
        }

        return $index - 1;
    }

    /** The text of an inline-string cell, whether plain or split into runs. */
    protected function inlineText(\SimpleXMLElement $cell): string
    {
        $text = '';
        foreach ($cell->xpath('.//*[local-name()="t"]') ?: [] as $part) {
            $text .= (string) $part;
        }

        return $text;
    }

    /**
     * One membership row, shaped for a bulk insert.
     *
     * A bulk insert bypasses the model, so the timestamps are set by hand.
     */
    protected static function membershipRow(
        ?int $importId,
        ?int $contactId,
        int $rowNumber,
        string $outcome,
        array $row,
        ?string $reason
    ): array {
        $now = now();

        return [
            'import_id' => $importId,
            'contact_id' => $contactId,
            'row_number' => $rowNumber,
            'outcome' => $outcome,
            'name' => isset($row['name']) ? mb_substr(trim((string) $row['name']), 0, 255) : null,
            'phone' => isset($row['phone']) ? mb_substr(trim((string) $row['phone']), 0, 255) : null,
            'normalized_phone' => PhoneNormalizer::normalize($row['phone'] ?? '') ?: null,
            'reason' => $reason,
            'created_at' => $now,
            'updated_at' => $now,
        ];
    }
}
