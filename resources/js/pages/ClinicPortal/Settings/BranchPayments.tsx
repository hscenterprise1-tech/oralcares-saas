import { useState } from "react";
import { Lock, QrCode, Save } from "lucide-react";
import { useOwnerModeStepUp } from "@/clinic/ownerModeStepUp";
import { ClinicPortalShell } from "@/clinic/shell/ClinicPortalShell";
import { Button } from "@/clinic/ui/Button";
import { PageHeader } from "@/clinic/ui/PageHeader";
import { SettingsTabs, type SettingsLinks } from "./SettingsTabs";

type Impact = { bills: number; amount: number | null; current: string | null };
type BranchRow = {
    id: number;
    name: string;
    upi_id: string | null;
    methods: string[];
    impact: Impact;
};

type Props = {
    settings_links: SettingsLinks;
    can_change: boolean;
    clinic_scope: { upi_id: string | null; impact: Impact; methods: string[] };
    branches: BranchRow[];
    method_options: { value: string; label: string }[];
    links: { update: string };
};

const inputClass =
    "h-10 w-full rounded-xl border border-[#D8E2EC] bg-white px-3 text-[14px] text-cx-nav-ink outline-none focus:border-cx-brand focus:ring-2 focus:ring-cx-brand/20 disabled:bg-[#F3F6F9]";

export default function BranchPayments(props: Props) {
    return (
        <ClinicPortalShell title="Where patients pay">
            <BranchPaymentsPage {...props} />
        </ClinicPortalShell>
    );
}

function BranchCard({
    branch,
    clinicUpi,
    canChange,
    methodOptions,
    url,
}: {
    branch: BranchRow;
    clinicUpi: string | null;
    canChange: boolean;
    methodOptions: Props["method_options"];
    url: string;
}) {
    const { submit, dialog } = useOwnerModeStepUp();
    const [upi, setUpi] = useState(branch.upi_id ?? "");
    const [migrate, setMigrate] = useState(false);
    const [methods, setMethods] = useState<string[]>(branch.methods);
    const changed = (upi || null) !== (branch.upi_id || null);
    const toggle = (value: string) =>
        setMethods((current) =>
            current.includes(value)
                ? current.filter((item) => item !== value)
                : [...current, value],
        );

    return (
        <section className="rounded-2xl border border-[#E4ECF3] bg-white p-4">
            <h3 className="text-[14px] font-semibold text-cx-nav-ink">
                {branch.name}
            </h3>
            <p className="mt-0.5 text-[12px] text-cx-text-2">
                {branch.upi_id
                    ? "Has its own UPI ID."
                    : `Uses the clinic's UPI ID${clinicUpi ? "" : " (none set)"}.`}
            </p>
            <label className="mt-3 block text-[12px] font-semibold text-cx-text-2">
                UPI ID for this branch (empty: use the clinic's)
                <input
                    aria-label={`${branch.name} UPI ID`}
                    className={`${inputClass} mt-1`}
                    value={upi}
                    disabled={!canChange}
                    onChange={(event) => setUpi(event.target.value)}
                    placeholder="clinicname@bank"
                />
            </label>
            {changed ? (
                <div className="mt-3 rounded-xl bg-[#FFF7E6] p-3 text-[12.5px] text-[#8A5A00]">
                    <p>
                        {branch.impact.bills} unpaid bill
                        {branch.impact.bills === 1 ? "" : "s"}
                        {branch.impact.amount !== null ? ` (₹${branch.impact.amount.toLocaleString("en-IN")})` : ""} already
                        pay into {branch.impact.current ?? "no UPI ID"}. They
                        keep it unless you move them.
                    </p>
                    <label className="mt-2 flex items-center gap-2">
                        <input
                            type="checkbox"
                            checked={migrate}
                            onChange={(event) =>
                                setMigrate(event.target.checked)
                            }
                        />
                        Move those unpaid bills to the new UPI ID
                    </label>
                </div>
            ) : null}
            <p className="mt-3 text-[12px] font-semibold text-cx-text-2">
                Payment methods accepted here (none ticked: the clinic's list)
            </p>
            <div className="mt-1 flex flex-wrap gap-2">
                {methodOptions.map((option) => (
                    <label
                        key={option.value}
                        className="flex items-center gap-1.5 rounded-full border border-[#D8E2EC] px-3 py-1 text-[12.5px]"
                    >
                        <input
                            type="checkbox"
                            disabled={!canChange}
                            checked={methods.includes(option.value)}
                            onChange={() => toggle(option.value)}
                        />
                        {option.label}
                    </label>
                ))}
            </div>
            {canChange ? (
                <div className="mt-3">
                    <Button
                        tone="primary"
                        size="sm"
                        icon={Save}
                        onClick={() =>
                            submit({
                                method: "put",
                                url,
                                data: {
                                    branch_id: branch.id,
                                    upi_id: upi || null,
                                    migrate_open_links: migrate,
                                    methods,
                                },
                            })
                        }
                    >
                        Save
                    </Button>
                </div>
            ) : null}
            {dialog}
        </section>
    );
}

function BranchPaymentsPage({
    settings_links,
    can_change,
    clinic_scope: clinic,
    branches,
    method_options,
    links,
}: Props) {
    return (
        <>
            <PageHeader
                icon={QrCode}
                title="Where patients pay"
                description="The UPI ID and payment methods for the clinic and for each branch."
            />
            <SettingsTabs active="branch-payments" links={settings_links} />
            {!can_change ? (
                <p className="mb-4 flex items-center gap-2 rounded-2xl bg-[#FFF7E6] px-4 py-3 text-[13px] text-[#8A5A00]">
                    <Lock className="size-4" /> Only the owner or an all-branch
                    administrator can change where patients pay, after
                    confirming their password.
                </p>
            ) : null}
            <p className="mb-4 text-[13px] text-cx-text-2">
                The clinic's UPI ID:{" "}
                <strong>{clinic.upi_id ?? "not set"}</strong>. It is changed in
                General settings. A bill keeps the UPI ID it was made with, so
                changing an ID never redirects a bill that is already sent.
            </p>
            <div className="grid gap-3 lg:grid-cols-2">
                {branches.map((branch) => (
                    <BranchCard
                        key={`${branch.id}-${branch.upi_id}`}
                        branch={branch}
                        clinicUpi={clinic.upi_id}
                        canChange={can_change}
                        methodOptions={method_options}
                        url={links.update}
                    />
                ))}
            </div>
        </>
    );
}
