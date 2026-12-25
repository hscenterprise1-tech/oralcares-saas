<?php

namespace App\Support\Dashboards;

/** One thing the dashboard can show, and what a member must be allowed to do to see it. */
final class Widget
{
    /**
     * @param  string  $type  action, kpi, stats, list, table, bars, chart, month_money, numbers, callbacks, dental or setup
     * @param  array<string, mixed>  $requires  a `ClinicAccess::allows()` requirement
     * @param  array{0: class-string, 1: string}  $source  the data, read only after `$requires` passes
     * @param  bool  $clinicWide  about the whole clinic: left out for someone whose only job is their own patients
     * @param  bool  $supportOnly  for a member with no workspace of their own (support staff)
     * @param  bool  $ranged  reads the dates chosen for its section
     * @param  bool  $money  shows the clinic's money: kept from someone who runs the clinic without owning it
     * @param  string|null  $replacedBy  a fuller widget: a member who has it is not given this one as well
     */
    public function __construct(
        public readonly string $id,
        public readonly string $name,
        public readonly string $section,
        public readonly string $type,
        public readonly array $requires,
        public readonly array $source,
        public readonly bool $clinicWide = false,
        public readonly bool $supportOnly = false,
        public readonly bool $full = false,
        public readonly ?string $replacedBy = null,
        public readonly bool $money = false,
        public readonly bool $ranged = false,
    ) {}

    /**
     * What the page needs to lay the widget out before its data arrives.
     *
     * @return array{id: string, name: string, section: string, type: string, full: bool}
     */
    public function toArray(): array
    {
        return ['id' => $this->id, 'name' => $this->name, 'section' => $this->section, 'type' => $this->type, 'full' => $this->full];
    }
}
