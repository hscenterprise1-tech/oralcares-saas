<?php

namespace App;

/**
 * Granular clinic operational capabilities and permissions.
 *
 * Designed to be generic, specialty-agnostic, and role-configurable.
 */
enum ClinicPermission: string
{
    // Reception & Patient Capabilities
    case PatientView = 'patient.view';
    case PatientCreate = 'patient.create';
    case PatientEdit = 'patient.edit';
    case PatientSearch = 'patient.search';

    // Appointment & Queue Capabilities
    case AppointmentView = 'appointment.view';
    case AppointmentCreate = 'appointment.create';
    case AppointmentManage = 'appointment.manage';
    case QueueManage = 'queue.manage';
    // Running the front office (registration, check-in, the day's patients):
    // assignable on its own, so a doctor who also covers reception holds it
    // without becoming a different role. A practitioner's `queue.manage` (to
    // call their own next patient) is not front-office work.
    case FrontOffice = 'front_office.operate';
    case VisitView = 'visit.view';
    case VisitCreate = 'visit.create';

    // Clinical Capabilities (Generic for all specialties)
    case ClinicalView = 'clinical.view';
    case ClinicalEdit = 'clinical.edit';
    // Another branch's consultations, only while the patient attends here today; every access is audited (`CrossBranchClinicalAccess`).
    case ClinicalCrossBranch = 'clinical.cross_branch';
    case PrescriptionManage = 'prescription.manage';

    // Treatment engine
    case TreatmentStart = 'treatment.start';
    case TreatmentExecute = 'treatment.execute';
    // Confirming at the desk that a physiotherapy session took place (and which package paid for it).
    // Not clinical: no notes, no diagnosis, no sign-off, no other treatment work.
    case PhysioSessionConfirm = 'physio.session.confirm';
    // Running a dental visit at the desk for a dentist who has no login: record the findings, the work done and the next visits in that dentist's name.
    case DentalDeskRun = 'dental.desk.run';
    case CatalogManage = 'catalog.manage';
    case SpecialtyConfigure = 'specialty.configure';

    // Patient records
    case ConsentManage = 'consent.manage';
    case PatientMerge = 'patient.merge';
    case DocumentsManage = 'documents.manage';
    // The imaging queue and the images themselves, for someone who takes X-rays without reading clinical notes.
    case ImagingManage = 'imaging.manage';
    // The clinic's own diagnostic lab and dental lab work lists (`DepartmentWorkController`).
    case DiagnosticsManage = 'diagnostics.manage';
    case DentalLabManage = 'dental_lab.manage';

    // Billing & Financial POS Capabilities
    case BillingView = 'billing.view';
    // A practitioner's own fees only: the lines of bills raised for their
    // care, never the clinic's ledger, other practitioners' fees or totals.
    case BillingViewOwnFees = 'billing.view_own_fees';
    case BillingCreate = 'billing.create';
    // Selling a session package (it raises a bill too, so `billing.create` is needed as well).
    case PackageSell = 'package.sell';
    case PaymentCollect = 'payment.collect';
    case DiscountApply = 'discount.apply';
    // Billing a line at an amount other than the clinic's own (zero included). Never part of `billing.create`.
    case PriceOverride = 'price.override';
    case RefundProcess = 'refund.process';
    // Seeing money received (collections, payment methods, day closings), apart from seeing bills.
    case CollectionsView = 'collections.view';
    // Seeing what was spent, apart from recording it. `expense.manage` includes it.
    case ExpenseView = 'expense.view';
    // Seeing what is left after spending and salaries.
    case ProfitView = 'profit.view';
    // The money reports and financial summaries, on top of the data each one is made of.
    case FinancialReports = 'reports.financial';
    // Closing the day's cash: seeing it, doing it, and reviewing it (approve, correct, reopen). Never implied by taking payments.
    case DayClosingView = 'day_closing.view';
    case DayClosingPerform = 'day_closing.perform';
    case DayClosingApprove = 'day_closing.approve';

    // Staff & Administration Capabilities
    case PractitionerManage = 'practitioner.manage';
    case StaffManage = 'staff.manage';
    case RolesManage = 'roles.manage';
    case BranchManage = 'branch.manage';
    case SettingsManage = 'settings.manage';
    case ReportsView = 'reports.view';

    // Staff documents and leave. Verifying a document and deciding leave are
    // their own grants: managing staff details is not enough for either, and
    // requesting leave must not need staff management at all.
    case StaffDocumentsVerify = 'staff.documents.verify';
    case LeaveRequest = 'leave.request';
    case LeaveApprove = 'leave.approve';

    // The clinic's business: spending, and pay. Salaries are visible only to
    // `payroll.view`; running and paying payroll is `payroll.manage`.
    case ExpenseManage = 'expense.manage';
    case ExpenseApprove = 'expense.approve';
    case PayrollView = 'payroll.view';
    case PayrollManage = 'payroll.manage';

    // Stock: seeing it, recording what was used, and running it (items, receipts, corrections).
    case InventoryView = 'inventory.view';
    case InventoryUse = 'inventory.use';
    case InventoryManage = 'inventory.manage';

    /**
     * Get all permission values.
     *
     * @return array<int, string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /**
     * Everything that shows or moves the clinic's money. No clinic administrator
     * holds any of it until the owner gives it.
     *
     * @return list<string>
     */
    public static function money(): array
    {
        return array_map(fn (self $permission) => $permission->value, [
            self::BillingView, self::BillingViewOwnFees, self::BillingCreate, self::PackageSell, self::PaymentCollect, self::DiscountApply,
            self::PriceOverride, self::RefundProcess, self::CollectionsView, self::ExpenseView, self::ExpenseManage, self::ExpenseApprove,
            self::ProfitView, self::PayrollView, self::PayrollManage, self::FinancialReports, self::DayClosingView, self::DayClosingPerform, self::DayClosingApprove,
        ]);
    }

    /**
     * Permissions that carry another with them: whoever records expenses or
     * closes the day can see them, and seeing money reports is seeing reports.
     *
     * @return list<string> the permissions any one of which gives `$permission`
     */
    public static function impliedBy(string $permission): array
    {
        return array_map(fn (self $held) => $held->value, match ($permission) {
            self::ExpenseView->value => [self::ExpenseManage],
            self::ReportsView->value => [self::FinancialReports],
            self::DayClosingView->value => [self::DayClosingPerform, self::DayClosingApprove],
            default => [],
        });
    }

    /**
     * The front desk's work a one-person clinic cannot do without: finding and
     * registering patients, appointments, check-in and the queue. An owner who
     * also treats holds these in Doctor Mode (`OwnerMode`). No money, no day
     * closing and nothing of the clinic's management.
     *
     * @return list<string>
     */
    public static function desk(): array
    {
        return array_map(fn (self $permission) => $permission->value, [
            self::PatientView, self::PatientSearch, self::PatientCreate, self::PatientEdit, self::AppointmentView, self::AppointmentCreate,
            self::AppointmentManage, self::QueueManage, self::FrontOffice, self::VisitView, self::VisitCreate,
        ]);
    }

    /**
     * Standard role permission templates.
     *
     * @return array<string, array<int, string>>
     */
    public static function defaultRolePermissions(): array
    {
        return [
            'Owner' => self::values(),
            // Which specialties the clinic practises is the owner's decision alone, and so is who sees or handles money.
            'Admin' => array_values(array_diff(self::values(), [self::SpecialtyConfigure->value], self::money())),
            'Reception' => [
                self::PatientView->value,
                self::PatientSearch->value,
                self::PatientCreate->value,
                self::PatientEdit->value,
                self::AppointmentView->value,
                self::AppointmentCreate->value,
                self::AppointmentManage->value,
                self::QueueManage->value,
                self::FrontOffice->value,
                self::VisitView->value,
                self::VisitCreate->value,
                // The desk runs billing (owner's decision, 2026-11-05): the Billing work center and its ledger, bills,
                // payments and packages. Discounts, price overrides and refunds are not the desk's (2026-12-14).
                self::BillingView->value,
                self::BillingCreate->value,
                self::PaymentCollect->value,
                self::PackageSell->value,
                self::CollectionsView->value,
                // The desk counts the drawer. Its own permission, so the owner can take it away or give it to others.
                self::DayClosingView->value,
                self::DayClosingPerform->value,
                self::PhysioSessionConfirm->value,
                self::DentalDeskRun->value,
                self::DocumentsManage->value,
                self::ConsentManage->value,
                self::PatientMerge->value,
                self::LeaveRequest->value,
                self::InventoryView->value,
            ],
            'Practitioner' => [
                self::PatientView->value,
                self::PatientSearch->value,
                self::AppointmentView->value,
                self::QueueManage->value,
                self::VisitView->value,
                self::ClinicalView->value,
                self::ClinicalEdit->value,
                self::ClinicalCrossBranch->value,
                self::PrescriptionManage->value,
                self::TreatmentStart->value,
                self::TreatmentExecute->value,
                self::ConsentManage->value,
                self::DocumentsManage->value,
                self::BillingViewOwnFees->value,
                // The treating doctor bills the visit, sells a package and takes the payment (2026-11-05, owner's
                // decision), without reading the clinic's ledger (`billing.view` stays the owner's and billing's).
                self::BillingCreate->value,
                self::PaymentCollect->value,
                self::PackageSell->value,
                self::LeaveRequest->value,
                self::InventoryView->value,
                self::InventoryUse->value,
            ],
            'Billing' => [
                self::PatientView->value,
                self::PatientSearch->value,
                self::BillingView->value,
                self::BillingCreate->value,
                self::PaymentCollect->value,
                self::PackageSell->value,
                self::DiscountApply->value,
                self::PriceOverride->value,
                self::ReportsView->value,
                self::CollectionsView->value,
                self::FinancialReports->value,
                self::LeaveRequest->value,
            ],
            'Staff' => [
                self::PatientView->value,
                self::AppointmentView->value,
                self::LeaveRequest->value,
            ],
        ];
    }
}
