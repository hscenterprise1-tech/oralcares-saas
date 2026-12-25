<?php

namespace App\Support\Dashboards\Sources;

use App\Models\ClinicalOrderItem;
use App\Models\LabOrder;
use App\Services\Clinical\DepartmentQueues;
use App\Services\Clinical\Departments;
use App\Support\ClinicClock;
use App\Support\Dashboards\Block;

/**
 * The work of the clinic's own diagnostic lab and dental lab, for the member who does it: what is waiting, what is under way,
 * what went back today, what is urgent. Patient name and the order only; no record, history or money. Nothing is drawn for a
 * clinic that does this work another way (the doctor, an outside provider) or for a member who does not do it.
 */
class DepartmentSources extends Source
{
    /** The lab departments this member works that the clinic runs itself; X-ray has its own widgets. @return list<string> */
    private function mine(): array
    {
        return array_values(array_filter(app(DepartmentQueues::class)->internal(auth()->user()), fn (string $key) => $key !== Departments::IMAGING));
    }

    private function queues(): DepartmentQueues
    {
        return app(DepartmentQueues::class);
    }

    /** @return array{waiting: int, started: int, sent: int, urgent: int}|null */
    private function counts(): ?array
    {
        $mine = $this->mine();
        if ($mine === []) {
            return null;
        }
        $day = $this->dayStart($this->today());
        $today = ClinicClock::now()->toDateString();
        $queues = $this->queues();
        $counts = ['waiting' => 0, 'started' => 0, 'sent' => 0, 'urgent' => 0];

        if (in_array(Departments::LAB, $mine, true)) {
            $lines = fn () => $queues->orderLines()->where('category', 'lab');
            $counts['waiting'] += $lines()->where('status', ClinicalOrderItem::ORDERED)->count();
            $counts['started'] += $lines()->where('status', ClinicalOrderItem::COLLECTED)->count();
            $counts['sent'] += $lines()->where('status', ClinicalOrderItem::RESULTED)->where('resulted_at', '>=', $day)->count();
            $counts['urgent'] += $lines()->whereIn('status', [ClinicalOrderItem::ORDERED, ClinicalOrderItem::COLLECTED])
                ->whereIn('clinical_order_id', fn ($query) => $query->select('id')->from('clinical_orders')->whereIn('priority', ['urgent', 'stat']))->count();
        }
        if (in_array(Departments::DENTAL_LAB, $mine, true)) {
            $cases = fn () => $queues->dentalCases();
            $counts['waiting'] += $cases()->whereIn('status', ['requested', 'accepted'])->count();
            $counts['started'] += $cases()->whereIn('status', ['design', 'in_production', 'quality_check', 'ready_for_delivery'])->count();
            $counts['sent'] += LabOrder::query()->withoutGlobalScopes()->where('clinic_id', $this->clinic()->id)->where('status', 'dispatched')->where('updated_at', '>=', $day)->count();
            $counts['urgent'] += $cases()->whereNotNull('delivery_due_date')->whereDate('delivery_due_date', '<=', $today)->count();
        }

        return $counts;
    }

    public function deptWaiting(): ?array
    {
        $counts = $this->counts();

        return $counts === null ? null : Block::kpi('dept_waiting', 'Waiting for you', $counts['waiting'], 'clock', 'amber', $this->link('clinic.department-work.index'), 'New orders not started');
    }

    public function deptStarted(): ?array
    {
        $counts = $this->counts();

        return $counts === null ? null : Block::kpi('dept_started', 'In progress', $counts['started'], 'activity', 'blue', $this->link('clinic.department-work.index'), 'Started, not yet sent');
    }

    public function deptSent(): ?array
    {
        $counts = $this->counts();

        return $counts === null ? null : Block::kpi('dept_sent', 'Sent today', $counts['sent'], 'check', 'green', null, 'Results and dispatched cases');
    }

    public function deptUrgent(): ?array
    {
        $counts = $this->counts();

        return $counts === null ? null : Block::kpi('dept_urgent', 'Urgent or due', $counts['urgent'], 'alert', 'rose', $this->link('clinic.department-work.index'), 'Marked urgent, or past their date');
    }

    /** The oldest work first, urgent ahead of it: each row opens the work list. */
    public function deptWork(): ?array
    {
        $mine = $this->mine();
        if ($mine === []) {
            return null;
        }
        $queues = $this->queues();
        $rows = collect();
        if (in_array(Departments::LAB, $mine, true)) {
            $rows = $rows->merge($queues->orderLines()->where('category', 'lab')->whereIn('status', [ClinicalOrderItem::ORDERED, ClinicalOrderItem::COLLECTED])
                ->with(['order' => fn ($order) => $order->withoutGlobalScopes()->with(['patient' => fn ($patient) => $patient->withoutGlobalScopes()])])->orderBy('created_at')->limit(8)->get()
                ->map(fn (ClinicalOrderItem $item) => [
                    'id' => 'o'.$item->id,
                    'primary' => $item->order?->patient?->full_name ?? 'Patient',
                    'secondary' => $item->item_name,
                    'badge' => in_array($item->order?->priority, ['urgent', 'stat'], true) ? 'Urgent' : ($item->status === ClinicalOrderItem::ORDERED ? 'Waiting' : 'Started'),
                    'tone' => in_array($item->order?->priority, ['urgent', 'stat'], true) ? 'rose' : ($item->status === ClinicalOrderItem::ORDERED ? 'amber' : 'blue'),
                    'href' => $this->link('clinic.department-work.index', ['tab' => Departments::LAB]),
                ]));
        }
        if (in_array(Departments::DENTAL_LAB, $mine, true)) {
            $rows = $rows->merge($queues->dentalCases()->with(['patient' => fn ($patient) => $patient->withoutGlobalScopes()])->orderByRaw('case when delivery_due_date is null then 1 else 0 end')->orderBy('delivery_due_date')->limit(8)->get()
                ->map(fn (LabOrder $case) => [
                    'id' => 'd'.$case->id,
                    'primary' => $case->patient?->full_name ?? 'Patient',
                    'secondary' => trim(($case->restoration ?: 'Lab work').($case->delivery_due_date ? ' · due '.$case->delivery_due_date->format('d M') : '')),
                    'badge' => ['requested' => 'New', 'accepted' => 'Received', 'design' => 'Design', 'in_production' => 'In progress', 'quality_check' => 'Checking', 'ready_for_delivery' => 'Ready'][$case->status->value] ?? $case->status->value,
                    'tone' => $case->delivery_due_date !== null && $case->delivery_due_date->toDateString() <= ClinicClock::now()->toDateString() ? 'rose' : 'blue',
                    'href' => $this->link('clinic.department-work.index', ['tab' => Departments::DENTAL_LAB]),
                ]));
        }

        return Block::list('dept_work', 'Your work list', 'clipboard', 'teal', $rows->take(8)->values()->all(), 'Nothing is waiting for your department.', $this->link('clinic.department-work.index'));
    }
}
