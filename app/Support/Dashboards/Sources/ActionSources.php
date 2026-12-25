<?php

namespace App\Support\Dashboards\Sources;

use App\ClinicPermission;
use App\Services\Clinical\DoctorToday;
use App\Support\Dashboards\Block;

/**
 * The quick actions. Each is offered only where what it opens exists for this
 * member; the registry has already decided who may be offered it.
 */
class ActionSources extends Source
{
    private string|false|null $consultation = false;

    public function newCase(): ?array
    {
        return $this->may([ClinicPermission::PatientCreate]) ? Block::action('new_case', 'New Case', 'user-plus', 'teal', intake: 'new') : null;
    }

    public function repeatCase(): array
    {
        return Block::action('repeat_case', 'Repeat Case', 'repeat', 'blue', intake: 'repeat');
    }

    public function findPatient(): array
    {
        return Block::action('find_patient', 'Search Patient', 'search', 'violet', popup: 'search');
    }

    public function bookAppointment(): ?array
    {
        return $this->opens('book_appointment', 'Book Appointment', 'calendar', 'amber', 'clinic.appointments.index', ['book' => 1]);
    }

    public function doctorAvailabilityAction(): array
    {
        return Block::action('doctor_availability_action', 'Doctor Availability', 'stethoscope', 'green', popup: 'doctors');
    }

    public function frontDesk(): ?array
    {
        return $this->opens('front_desk', 'Check-in, Doctor & Floor', 'door', 'slate', 'clinic.reception');
    }

    public function startConsultation(): ?array
    {
        $queue = $this->link('clinic.consultations.index');
        $current = $this->currentConsultation();

        return $queue ? Block::action('start_consultation', $current ? 'Continue Consultation' : 'Start Consultation', 'stethoscope', 'violet', $current ?? $queue) : null;
    }

    /* Chart, diagnosis, plan and prescription are written inside the open consultation, so they are offered while one is open. */

    public function dentalChart(): ?array
    {
        return $this->inConsultation('dental_chart', 'Dental Chart', 'tooth', 'teal');
    }

    public function addDiagnosis(): ?array
    {
        return $this->inConsultation('add_diagnosis', 'Add Diagnosis', 'activity', 'rose');
    }

    public function treatmentPlan(): ?array
    {
        return $this->inConsultation('treatment_plan', 'Treatment Plan', 'clipboard', 'amber');
    }

    public function prescription(): ?array
    {
        return $this->inConsultation('prescription', 'Prescription', 'pill', 'green');
    }

    public function receivePayment(): ?array
    {
        return $this->opens('receive_payment', 'Receive Payment', 'wallet', 'green', 'clinic.billing.index');
    }

    public function createInvoice(): ?array
    {
        return $this->opens('create_invoice', 'Create Invoice', 'receipt', 'teal', 'clinic.billing.index');
    }

    public function patientOutstanding(): ?array
    {
        return $this->opens('patient_outstanding', 'Patient Outstanding', 'hand-coins', 'amber', 'clinic.billing.outstanding');
    }

    public function processRefund(): ?array
    {
        return $this->opens('process_refund', 'Process Refund', 'undo', 'rose', 'clinic.billing.reversals');
    }

    public function dayClosing(): array
    {
        return Block::action('day_closing', 'Day Closing', 'check', 'violet', popup: 'closing');
    }

    public function addExpense(): ?array
    {
        return $this->access->allows(['route' => 'clinic.expenses.store']) ? Block::action('add_expense', 'Add Expense', 'hand-coins', 'rose', popup: 'expense') : null;
    }

    public function expenses(): ?array
    {
        return $this->opens('expenses', 'Expenses', 'receipt', 'amber', 'clinic.expenses.index');
    }

    public function financialSummaryPage(): ?array
    {
        return $this->opens('financial_summary_page', 'Financial Summary', 'chart', 'violet', 'clinic.billing.summary');
    }

    public function uploadImaging(): array
    {
        return Block::action('upload_imaging', 'Upload Imaging', 'arrow-up', 'teal', popup: 'upload');
    }

    public function imagingGallery(): ?array
    {
        return $this->opens('imaging_gallery', 'All Images', 'image', 'violet', 'clinic.imaging.index');
    }

    public function stock(): ?array
    {
        return $this->opens('stock', 'Stock In / Out', 'package', 'teal', 'clinic.inventory.index');
    }

    public function purchaseOrders(): ?array
    {
        return $this->opens('purchase_orders', 'Purchase Orders', 'clipboard', 'amber', 'clinic.inventory.index', ['tab' => 'orders']);
    }

    public function markAttendance(): ?array
    {
        return $this->opens('mark_attendance', 'Mark Attendance', 'check', 'green', 'clinic.attendance.index');
    }

    public function leaveRequestsPage(): ?array
    {
        return $this->opens('leave_requests_page', 'Leave', 'calendar', 'violet', 'clinic.leave.index');
    }

    public function payroll(): ?array
    {
        return $this->opens('payroll', 'Payroll', 'wallet', 'teal', 'clinic.payroll.index');
    }

    public function staff(): ?array
    {
        return $this->opens('staff', 'Staff', 'users', 'blue', 'admin.employees.index');
    }

    public function settings(): ?array
    {
        return $this->opens('settings', 'Settings', 'clipboard', 'slate', 'admin.settings.index');
    }

    public function reports(): ?array
    {
        return $this->opens('reports', 'Reports', 'chart', 'slate', 'clinic.reports.index');
    }

    public function myAttendance(): ?array
    {
        return $this->opens('my_attendance', 'My Attendance', 'check', 'green', 'clinic.attendance.index');
    }

    public function requestLeave(): ?array
    {
        return $this->opens('request_leave', 'Request Leave', 'calendar', 'violet', 'clinic.leave.index');
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>|null
     */
    private function opens(string $key, string $label, string $icon, string $tone, string $route, array $query = []): ?array
    {
        $url = $this->link($route, $query);

        return $url ? Block::action($key, $label, $icon, $tone, $url) : null;
    }

    private function currentConsultation(): ?string
    {
        if ($this->consultation === false) {
            $branch = $this->context->branch();
            $employee = $this->context->currentEmployee();
            $day = $branch && $employee ? app(DoctorToday::class)->build($this->clinic(), $branch, $employee) : null;
            $this->consultation = collect($day['in_consultation'] ?? [])->first()['encounter']['url'] ?? null;
        }

        return $this->consultation;
    }

    private function inConsultation(string $key, string $label, string $icon, string $tone): ?array
    {
        $current = $this->currentConsultation();

        return $current ? Block::action($key, $label, $icon, $tone, $current) : null;
    }
}
