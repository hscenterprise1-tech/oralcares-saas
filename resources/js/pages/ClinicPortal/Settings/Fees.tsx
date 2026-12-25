import { useState } from "react";
import { router, useForm } from "@inertiajs/react";
import { IndianRupee, Lock, Save } from "lucide-react";
import { ClinicPortalShell } from "@/clinic/shell/ClinicPortalShell";
import { Button } from "@/clinic/ui/Button";
import { Switch } from "@/clinic/ui/controls";
import { PageHeader } from "@/clinic/ui/PageHeader";
import { SettingsTabs, type SettingsLinks } from "./SettingsTabs";

type FeeRow = {
    id: number;
    fee_key: string;
    label: string;
    branch_id: number | null;
    branch: string | null;
    doctor_id: number | null;
    doctor: string | null;
    amount: number;
    enabled: boolean;
    starts: string;
};

type Props = {
    settings_links: SettingsLinks;
    can_change: boolean;
    runs_dental: boolean;
    rules_enabled: boolean;
    follow_up_free_days: number | null;
    keys: { key: string; label: string }[];
    clinic_fees: FeeRow[];
    overrides: FeeRow[];
    branches: { id: number; name: string }[];
    doctors: { id: number; name: string }[];
    links: { store: string; rules: string };
};

const inputClass =
    "h-10 w-full rounded-xl border border-[#D8E2EC] bg-white px-3 text-[14px] text-cx-nav-ink outline-none focus:border-cx-brand focus:ring-2 focus:ring-cx-brand/20 disabled:bg-[#F3F6F9]";

export default function Fees(props: Props) {
    return (
        <ClinicPortalShell title="Fees">
            <FeesPage {...props} />
        </ClinicPortalShell>
    );
}

/** One fee at one scope: its amount, whether it is charged, and when it starts. */
function FeeEditor({
    fee,
    label,
    scope,
    branchId,
    doctorId,
    canChange,
    storeUrl,
}: {
    fee: FeeRow | undefined;
    label: string;
    scope?: string;
    branchId?: number | null;
    doctorId?: number | null;
    canChange: boolean;
    storeUrl: string;
}) {
    const form = useForm({
        fee_key: fee?.fee_key ?? "",
        branch_id: branchId ?? fee?.branch_id ?? null,
        doctor_id: doctorId ?? fee?.doctor_id ?? null,
        amount: fee ? String(fee.amount) : "",
        enabled: fee?.enabled ?? true,
        starts_on: "",
    });
    return (
        <div className="rounded-2xl border border-[#E4ECF3] bg-white p-4">
            <div className="flex items-center justify-between gap-2">
                <p className="text-[13.5px] font-semibold text-cx-nav-ink">
                    {label}
                </p>
                {scope ? (
                    <span className="rounded-full bg-[#EEF4FF] px-2 py-0.5 text-[11.5px] text-cx-text-2">
                        {scope}
                    </span>
                ) : null}
            </div>
            <p className="mt-0.5 text-[12px] text-cx-text-2">
                {fee
                    ? fee.amount === 0
                        ? "Free (₹0)"
                        : `₹${fee.amount.toLocaleString("en-IN")}`
                    : "Not set"}
                {fee && !fee.enabled ? " · switched off, not charged" : ""}
                {fee ? ` · since ${fee.starts}` : ""}
            </p>
            <div className="mt-3 flex flex-wrap items-center gap-2">
                <div className="w-32">
                    <input
                        aria-label={`${label} amount`}
                        type="number"
                        min={0}
                        step="1"
                        inputMode="decimal"
                        className={inputClass}
                        value={form.data.amount}
                        disabled={!canChange}
                        onChange={(event) =>
                            form.setData("amount", event.target.value)
                        }
                        placeholder="₹"
                    />
                </div>
                <div className="w-40">
                    <input
                        aria-label={`${label} start date`}
                        type="date"
                        className={inputClass}
                        value={form.data.starts_on}
                        disabled={!canChange}
                        onChange={(event) =>
                            form.setData("starts_on", event.target.value)
                        }
                    />
                </div>
                <Switch
                    aria-label={`${label} charged`}
                    checked={form.data.enabled}
                    disabled={!canChange}
                    onCheckedChange={(on) => form.setData("enabled", on)}
                />
                {canChange ? (
                    <Button
                        tone="primary"
                        size="sm"
                        icon={Save}
                        loading={form.processing}
                        disabled={form.data.amount === ""}
                        onClick={() => {
                            form.transform((data) => ({
                                ...data,
                                fee_key: fee?.fee_key ?? data.fee_key,
                            }));
                            form.post(storeUrl, { preserveScroll: true });
                        }}
                    >
                        Save
                    </Button>
                ) : null}
            </div>
            {form.errors.amount ? (
                <p className="mt-2 text-[12px] text-red-700">
                    {form.errors.amount}
                </p>
            ) : null}
        </div>
    );
}

function FeesPage({
    settings_links,
    can_change,
    runs_dental,
    rules_enabled,
    follow_up_free_days,
    keys,
    clinic_fees,
    overrides,
    branches,
    doctors,
    links,
}: Props) {
    const [days, setDays] = useState(
        follow_up_free_days ? String(follow_up_free_days) : "",
    );
    const saveRules = (enabled: boolean) =>
        router.put(
            links.rules,
            {
                rules_enabled: enabled,
                follow_up_free_days: days === "" ? null : Number(days),
            },
            { preserveScroll: true },
        );
    const add = useForm({
        fee_key: keys[1]?.key ?? "",
        branch_id: "" as string,
        doctor_id: "" as string,
        amount: "",
        enabled: true,
        starts_on: "",
    });

    return (
        <>
            <PageHeader
                icon={IndianRupee}
                title="Fees"
                description="What a visit costs: registration and the consultation fee for each kind of visit."
            />
            <SettingsTabs active="fees" links={settings_links} />

            {!can_change ? (
                <p className="mb-4 flex items-center gap-2 rounded-2xl bg-[#FFF7E6] px-4 py-3 text-[13px] text-[#8A5A00]">
                    <Lock className="size-4" /> Only the owner or an all-branch
                    administrator can change fees. You can see them here.
                </p>
            ) : null}

            <section className="mb-5 rounded-[24px] border border-white bg-white p-5 shadow-[0_1px_2px_rgba(16,24,40,0.05)]">
                <Switch
                    aria-label="Use the visit fee rules"
                    checked={rules_enabled}
                    disabled={!can_change || !runs_dental}
                    onCheckedChange={saveRules}
                    label="Use these fees at the desk and at checkout"
                    description={
                        runs_dental
                            ? "Off: every visit is charged the doctor’s own fee, as before. On: the fee depends on whether the visit is new, repeat, follow-up or emergency."
                            : "Available to clinics that run Dental."
                    }
                />
                <div className="mt-4 flex flex-wrap items-end gap-3">
                    <label className="text-[12.5px] text-cx-text-2">
                        Free follow-up days (empty: no free window)
                        <input
                            aria-label="Free follow-up days"
                            type="number"
                            min={1}
                            max={365}
                            className={`${inputClass} mt-1 w-40`}
                            value={days}
                            disabled={!can_change}
                            onChange={(event) => setDays(event.target.value)}
                        />
                    </label>
                    {can_change ? (
                        <Button
                            size="sm"
                            onClick={() => saveRules(rules_enabled)}
                        >
                            Save days
                        </Button>
                    ) : null}
                </div>
            </section>

            <h2 className="mb-2 text-[14px] font-semibold text-cx-nav-ink">
                Clinic fees
            </h2>
            <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                {keys.map(({ key, label }) => {
                    const fee = clinic_fees.find((row) => row.fee_key === key);
                    return (
                        <FeeEditor
                            key={`${key}-${fee?.id ?? "new"}`}
                            fee={fee ?? undefined}
                            label={label}
                            scope={
                                key === "registration" && fee && !fee.enabled
                                    ? "Waiting for your confirmation"
                                    : undefined
                            }
                            canChange={can_change}
                            storeUrl={links.store}
                            branchId={null}
                            doctorId={null}
                        />
                    );
                })}
            </div>

            <h2 className="mb-2 mt-6 text-[14px] font-semibold text-cx-nav-ink">
                Branch and doctor fees
            </h2>
            <p className="mb-3 text-[12.5px] text-cx-text-2">
                A doctor at a branch wins over the doctor, then the branch, then
                the clinic. A fee of ₹0 means free and is never replaced by a
                wider fee.
            </p>
            <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                {overrides.map((fee) => (
                    <FeeEditor
                        key={`${fee.id}`}
                        fee={fee}
                        label={fee.label}
                        scope={[fee.doctor, fee.branch]
                            .filter(Boolean)
                            .join(" at ")}
                        canChange={can_change}
                        storeUrl={links.store}
                    />
                ))}
                {overrides.length === 0 ? (
                    <p className="text-[13px] text-cx-text-2">None yet.</p>
                ) : null}
            </div>

            {can_change ? (
                <div className="mt-4 rounded-2xl border border-dashed border-[#C9D6E2] bg-white p-4">
                    <p className="text-[13.5px] font-semibold text-cx-nav-ink">
                        Add a branch or doctor fee
                    </p>
                    <div className="mt-3 grid gap-2 sm:grid-cols-2 lg:grid-cols-5">
                        <select
                            aria-label="Fee"
                            className={inputClass}
                            value={add.data.fee_key}
                            onChange={(event) =>
                                add.setData("fee_key", event.target.value)
                            }
                        >
                            {keys.map((key) => (
                                <option key={key.key} value={key.key}>
                                    {key.label}
                                </option>
                            ))}
                        </select>
                        <select
                            aria-label="Branch"
                            className={inputClass}
                            value={add.data.branch_id}
                            onChange={(event) =>
                                add.setData("branch_id", event.target.value)
                            }
                        >
                            <option value="">Any branch</option>
                            {branches.map((branch) => (
                                <option key={branch.id} value={branch.id}>
                                    {branch.name}
                                </option>
                            ))}
                        </select>
                        <select
                            aria-label="Doctor"
                            className={inputClass}
                            value={add.data.doctor_id}
                            onChange={(event) =>
                                add.setData("doctor_id", event.target.value)
                            }
                        >
                            <option value="">Any doctor</option>
                            {doctors.map((doctor) => (
                                <option key={doctor.id} value={doctor.id}>
                                    {doctor.name}
                                </option>
                            ))}
                        </select>
                        <input
                            aria-label="New fee amount"
                            type="number"
                            min={0}
                            className={inputClass}
                            placeholder="₹"
                            value={add.data.amount}
                            onChange={(event) =>
                                add.setData("amount", event.target.value)
                            }
                        />
                        <Button
                            tone="primary"
                            icon={Save}
                            loading={add.processing}
                            disabled={
                                add.data.amount === "" ||
                                (add.data.branch_id === "" &&
                                    add.data.doctor_id === "")
                            }
                            onClick={() => {
                                add.transform((data) => ({
                                    ...data,
                                    branch_id: data.branch_id || null,
                                    doctor_id: data.doctor_id || null,
                                }));
                                add.post(links.store, {
                                    preserveScroll: true,
                                    onSuccess: () => add.reset("amount"),
                                });
                            }}
                        >
                            Add
                        </Button>
                    </div>
                    {add.errors.amount ? (
                        <p className="mt-2 text-[12px] text-red-700">
                            {add.errors.amount}
                        </p>
                    ) : null}
                </div>
            ) : null}
        </>
    );
}
