<?php

namespace App\Services\Governance;

use App\Models\Clinic;
use App\Support\CsvCell;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use ZipArchive;

/**
 * Everything a clinic has typed into the portal, as one ZIP of spreadsheet
 * files for its owner. Each table is read with this clinic's id and only the
 * columns named here, so nothing secret or belonging to another clinic can
 * come along. Uploaded files (X-rays, documents) are not part of it.
 */
class ClinicDataExport
{
    /** File name => what it is, the table it comes from, and its columns. */
    private const FILES = [
        'patients' => ['label' => 'Patients', 'table' => 'patients', 'columns' => ['id', 'uhid', 'name', 'phone', 'alternate_phone', 'email', 'gender', 'date_of_birth', 'age', 'blood_group', 'status', 'created_at']],
        'medical-history' => ['label' => 'Medical history', 'table' => 'patient_medical_histories', 'columns' => ['patient_id', 'allergies', 'medical_alerts', 'medical_conditions', 'chronic_conditions', 'current_medications', 'previous_surgeries', 'diabetes', 'hypertension', 'cardiac_condition', 'blood_disorder', 'pregnancy_status', 'tobacco_use', 'alcohol_use', 'notes', 'updated_at']],
        'appointments' => ['label' => 'Appointments', 'table' => 'appointments', 'columns' => ['id', 'patient_id', 'branch_id', 'practitioner_id', 'scheduled_at', 'duration_minutes', 'status', 'appointment_type', 'notes', 'cancellation_reason']],
        'visits' => ['label' => 'Visits', 'table' => 'patient_visits', 'columns' => ['id', 'patient_id', 'branch_id', 'doctor_id', 'visit_date', 'registration_type', 'visit_reason', 'visit_status', 'notes']],
        'treatments' => ['label' => 'Treatments', 'table' => 'patient_treatments', 'columns' => ['id', 'patient_id', 'branch_id', 'practitioner_id', 'title', 'status', 'agreed_amount', 'started_at', 'completed_at', 'cancelled_at', 'status_reason']],
        'clinical-notes' => ['label' => 'Doctor notes', 'table' => 'clinical_notes', 'columns' => ['id', 'patient_id', 'encounter_id', 'note_type', 'content', 'status', 'signed_at', 'created_at']],
        'prescriptions' => ['label' => 'Prescriptions', 'table' => 'prescriptions', 'columns' => ['id', 'patient_id', 'prescription_number', 'status', 'notes', 'finalized_at', 'created_at']],
        'prescription-medicines' => ['label' => 'Medicines on prescriptions', 'table' => 'prescription_items', 'columns' => ['prescription_id', 'drug_name', 'form', 'strength', 'dosage', 'frequency', 'duration', 'timing', 'instructions']],
        'bills' => ['label' => 'Bills', 'table' => 'patient_billings', 'columns' => ['id', 'billing_number', 'patient_id', 'branch_id', 'status', 'total_amount', 'discount_amount', 'tax_amount', 'final_amount', 'paid_amount', 'refunded_amount', 'outstanding_balance', 'issued_at', 'cancelled_at', 'cancellation_reason']],
        'bill-lines' => ['label' => 'What was billed', 'table' => 'patient_billing_items', 'columns' => ['patient_billing_id', 'description', 'item_type', 'quantity', 'unit_price', 'discount_amount', 'tax_amount', 'final_amount']],
        'payments' => ['label' => 'Payments received', 'table' => 'patient_billing_payments', 'columns' => ['id', 'patient_billing_id', 'receipt_number', 'paid_at', 'payment_method', 'amount', 'status', 'transaction_reference', 'notes']],
        'expenses' => ['label' => 'Expenses', 'table' => 'clinic_expenses', 'columns' => ['id', 'branch_id', 'title', 'amount', 'spent_on', 'payment_method', 'reference', 'status', 'notes']],
        'lab-orders' => ['label' => 'Lab work', 'table' => 'lab_orders', 'columns' => ['id', 'lab_order_number', 'patient_id', 'laboratory_name', 'status', 'lab_charge', 'delivery_due_date', 'sent_at', 'received_at', 'fitted_at', 'notes']],
        'stock-items' => ['label' => 'Stock items', 'table' => 'inventory_items', 'columns' => ['id', 'sku', 'name', 'category', 'unit', 'brand', 'minimum_stock', 'is_active']],
        'team' => ['label' => 'Team', 'table' => 'clinic_employees', 'columns' => ['id', 'name', 'email', 'phone', 'staff_type', 'status', 'joining_date']],
        'branches' => ['label' => 'Branches', 'table' => 'branches', 'columns' => ['id', 'name', 'status', 'address_line1', 'city', 'state', 'pincode', 'phone', 'gstin']],
    ];

    /**
     * What the download holds, with how many lines each file has now.
     *
     * @return list<array{key: string, label: string, rows: int}>
     */
    public function contents(Clinic $clinic): array
    {
        return collect(self::FILES)
            ->map(fn (array $file, string $key) => ['key' => $key, 'label' => $file['label'], 'rows' => DB::table($file['table'])->where('clinic_id', $clinic->id)->count()])
            ->values()->all();
    }

    /**
     * Writes the ZIP and returns its path. The caller deletes it after sending.
     */
    public function build(Clinic $clinic): string
    {
        $zipPath = tempnam(sys_get_temp_dir(), 'clinic-data-');
        $zip = new ZipArchive;
        if ($zipPath === false || $zip->open($zipPath, ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('The data file could not be created.');
        }

        $parts = [];
        try {
            foreach (self::FILES as $key => $file) {
                $parts[] = $part = (string) tempnam(sys_get_temp_dir(), 'clinic-csv-');
                $this->writeCsv($clinic, $file['table'], $file['columns'], $part);
                $zip->addFile($part, "{$key}.csv");
            }
            $zip->addFromString('read-me.txt', "Data of {$clinic->name}, downloaded on ".now()->format('d M Y').".\r\n\r\nEach file opens in Excel. A number such as patient_id is the \"id\" in patients.csv.\r\nUploaded files (X-rays, photos, documents) are not in this download.\r\nKeep this file safe: it holds patient information.\r\n");
            // The files are read when the archive is closed, so they are removed only after it.
            $zip->close();
        } finally {
            foreach ($parts as $part) {
                @unlink($part);
            }
        }

        return $zipPath;
    }

    /**
     * @param  list<string>  $columns
     */
    private function writeCsv(Clinic $clinic, string $table, array $columns, string $path): void
    {
        $handle = fopen($path, 'w');
        fwrite($handle, "\xEF\xBB\xBF");
        fputcsv($handle, $columns);

        $select = array_values(array_unique(['id', ...$columns]));
        DB::table($table)->where('clinic_id', $clinic->id)->select($select)->chunkById(1000, function ($rows) use ($handle, $columns) {
            foreach ($rows as $row) {
                fputcsv($handle, array_map(fn (string $column) => CsvCell::from($row->{$column}), $columns));
            }
        });

        fclose($handle);
    }
}
