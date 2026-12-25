<?php

namespace App\Support\Dashboards\Sources;

use App\ClinicPermission;
use App\Models\Appointment;
use App\Models\PatientFollowUp;
use App\Models\PatientTreatment;
use App\Services\Appointments\AppointmentAvailabilityService;
use App\Services\Appointments\AppointmentSettingsService;
use App\Services\Clinical\DoctorToday;
use App\Support\ClinicClock;
use App\Support\Dashboards\Block;
use Illuminate\Support\Facades\DB;

/**
 * A practitioner's own day: their patients, schedule, unfinished clinical work
 * and the safety notes of who they are about to see. No money figure is here.
 */
class OwnDaySources extends Source
{
    /** @var array<string, mixed>|null */
    private ?array $day = null;

    /** @return array<string, mixed> */
    private function day(): array
    {
        return $this->day ??= app(DoctorToday::class)->build($this->clinic(), $this->context->requireBranch(), $this->context->currentEmployee());
    }

    /** @return array<string, mixed> */
    public function myPatients(): array
    {
        $day = $this->day();
        $rows = collect($day['in_consultation'])->concat($day['waiting'])->concat($day['completed']);
        $tones = ['in_consultation' => 'violet', 'waiting' => 'amber', 'called' => 'blue', 'completed' => 'green'];

        return Block::list('my_patients', 'My patients today', 'users', 'violet', $rows->take(12)->map(fn (array $row) => [
            'id' => $row['key'],
            'primary' => $row['patient']['name'] ?? 'Patient',
            'secondary' => implode(' · ', array_filter([
                $row['patient']['uhid'] ?? null,
                $row['visit']['reason'] ?? $row['visit']['type'] ?? null,
                $row['wait_minutes'] !== null ? $row['wait_minutes'].' min waiting' : null,
            ])),
            'badge' => str_replace('_', ' ', ucfirst($row['status'])),
            'tone' => $tones[$row['status']] ?? 'slate',
            'href' => $row['encounter']['url'] ?? $row['links']['patient'],
        ])->values()->all(), 'No patients for you yet today.', $this->link('clinic.consultations.index'), $rows->count());
    }

    /** Allergies, serious conditions and unfinished treatment of the patients waiting or in the chair. @return array<string, mixed> */
    public function patientAlerts(): array
    {
        $day = $this->day();
        $rows = [];
        foreach (collect($day['in_consultation'])->concat($day['waiting']) as $row) {
            if (! $row['patient']) {
                continue;
            }
            foreach ($row['safety'] as $index => $flag) {
                $rows[] = [
                    'id' => $row['key'].'-s'.$index,
                    'primary' => $row['patient']['name'],
                    'secondary' => $flag['label'],
                    'badge' => ['allergy' => 'Allergy', 'condition' => 'History'][$flag['kind']] ?? 'Alert',
                    'tone' => $flag['kind'] === 'allergy' ? 'rose' : 'amber',
                    'href' => $row['links']['patient'],
                ];
            }
            foreach ($row['treatments'] as $index => $treatment) {
                $rows[] = [
                    'id' => $row['key'].'-t'.$index,
                    'primary' => $row['patient']['name'],
                    'secondary' => $treatment['title'] ?? $treatment['name'] ?? 'Treatment',
                    'badge' => 'Pending treatment',
                    'tone' => 'blue',
                    'href' => $row['links']['patient'],
                ];
            }
        }

        return Block::list('patient_alerts', 'Patient alerts', 'alert', 'rose', array_slice($rows, 0, 10), 'No alerts for the patients now waiting.');
    }

    public function myWaiting(): array
    {
        return $this->mine('my_waiting', 'Waiting for you', count($this->day()['waiting']), 'clock', 'amber');
    }

    public function myPatientsToday(): array
    {
        $day = $this->day();

        return $this->mine('my_patients_today', 'My patients today', count($day['waiting']) + count($day['in_consultation']) + count($day['completed']), 'users', 'blue');
    }

    public function myInConsultation(): array
    {
        return $this->mine('my_in_consultation', 'In consultation with you', count($this->day()['in_consultation']), 'stethoscope', 'violet');
    }

    public function myCompleted(): array
    {
        return $this->mine('my_completed', 'Completed by you', count($this->day()['completed']), 'check', 'green');
    }

    public function myUpcoming(): array
    {
        $count = $this->appointments()->where('scheduled_at', '>', ClinicClock::now()->toDateTimeString())->count();

        return Block::kpi('my_upcoming', 'Your upcoming appointments', $count, 'calendar', 'teal', $this->link('clinic.appointments.index'));
    }

    private function mine(string $key, string $label, int $value, string $icon, string $tone): array
    {
        return Block::kpi($key, $label, $value, $icon, $tone, $this->link('clinic.consultations.index'));
    }

    private function appointments()
    {
        return Appointment::withoutGlobalScopes()->where('clinic_id', $this->clinic()->id)->where('branch_id', $this->context->requireBranch()->id)
            ->where('practitioner_id', $this->context->currentEmployee()->id)->whereIn('status', ['scheduled', 'confirmed'])
            ->whereDate('scheduled_at', '>=', $this->today()->toDateString());
    }

    /** @return array<string, mixed>|null */
    public function mySchedule(): ?array
    {
        if (! $this->may([ClinicPermission::AppointmentView], ['module' => 'appointments'])) {
            return null;
        }
        $rows = $this->appointments()->orderBy('scheduled_at')->limit(10)->get();
        $names = $this->patientNames($rows->pluck('patient_id')->all());

        return Block::list('schedule', 'My schedule', 'calendar', 'blue', $rows->map(fn (Appointment $appointment) => [
            'id' => $appointment->id,
            'primary' => $names[$appointment->patient_id] ?? $appointment->prospect_name ?? 'Patient',
            'secondary' => $appointment->scheduled_at->format('D j M'),
            'badge' => $appointment->scheduled_at->format('g:i A'),
            'tone' => 'blue',
            'href' => $this->patientLink($appointment->patient_id),
        ])->all(), 'No appointments booked with you.', $this->link('clinic.appointments.index'));
    }

    /** Time still open today, as appointments of the clinic's usual length. @return array<string, mixed>|null */
    public function freeSlots(): ?array
    {
        if (! $this->may([ClinicPermission::AppointmentView], ['module' => 'appointments'])) {
            return null;
        }
        $minutes = app(AppointmentSettingsService::class)->resolve($this->clinic())['default_duration_minutes'];
        $slots = app(AppointmentAvailabilityService::class)->freeSlots($this->clinic(), $this->context->requireBranch(), [$this->context->currentEmployee()->id], ClinicClock::today(), 1, $minutes, 200);
        $starts = collect($slots)->keyBy('start')->sortKeys();

        return Block::list('free_slots', 'Available slots today', 'clock', 'green', $starts->take(8)->map(fn (array $slot) => [
            'id' => $slot['start'],
            'primary' => date('g:i A', strtotime($slot['start'])),
            'secondary' => "{$minutes} minutes free",
        ])->values()->all(), 'No open time left today.', $this->link('clinic.appointments.index'), $starts->count());
    }

    /** @return array<string, mixed> */
    public function clinicalWork(): array
    {
        $day = $this->day();
        $doctor = $this->context->currentEmployee();
        $drafts = collect($day['in_consultation'])->concat($day['completed'])->filter(fn (array $row) => ($row['encounter']['status'] ?? null) === 'draft')->count();
        $rows = [['id' => 'today_notes', 'primary' => "Today's notes to finish", 'badge' => (string) $drafts, 'tone' => $drafts > 0 ? 'amber' : 'green', 'href' => $this->link('clinic.consultations.index')]];
        foreach (app(DoctorToday::class)->pendingWork($this->clinic(), $doctor, auth()->user()) as $item) {
            // Every line opens a page: with nothing waiting, the day's list where that work is done.
            $rows[] = ['id' => $item['key'], 'primary' => $item['label'], 'badge' => (string) $item['count'], 'tone' => $item['count'] > 0 ? 'amber' : 'green', 'href' => $item['url'] ?? $this->link('clinic.consultations.index')];
        }
        $open = DB::table('patient_treatments')->where('clinic_id', $this->clinic()->id)->where('practitioner_id', $doctor->id)->whereIn('status', PatientTreatment::OPEN)->count();
        $rows[] = ['id' => 'open_treatments', 'primary' => 'Treatments still running', 'badge' => (string) $open, 'tone' => $open > 0 ? 'blue' : 'green', 'href' => $this->link('clinic.treatment-plans.index')];

        return Block::list('clinical_work', 'Clinical work', 'clipboard', 'amber', $rows, 'Nothing is pending.');
    }

    /** @return array<string, mixed> */
    public function followUpPatients(): array
    {
        $rows = PatientFollowUp::query()->where('clinic_id', $this->clinic()->id)->where('branch_id', $this->context->requireBranch()->id)
            ->where('status', PatientFollowUp::DUE)->whereDate('due_on', '<=', $this->today()->addDays(7)->toDateString())
            ->whereIn('patient_id', DB::table('patients')->where('clinic_id', $this->clinic()->id)->where('current_practitioner_id', $this->context->currentEmployee()->id)->select('id'))
            ->orderBy('due_on')->limit(8)->get();
        $names = $this->patientNames($rows->pluck('patient_id')->all());

        return Block::list('follow_ups', 'Follow-up patients', 'phone', 'teal', $rows->map(fn (PatientFollowUp $followUp) => [
            'id' => $followUp->id,
            'primary' => $names[$followUp->patient_id] ?? 'Patient',
            'secondary' => $followUp->reason,
            'badge' => $followUp->due_on->isBefore($this->today()) ? 'Overdue' : $followUp->due_on->format('j M'),
            'tone' => $followUp->due_on->isBefore($this->today()) ? 'rose' : 'teal',
            'href' => $this->patientLink($followUp->patient_id),
        ])->all(), 'No follow-ups due this week.', $this->link('clinic.follow-ups.index'));
    }
}
