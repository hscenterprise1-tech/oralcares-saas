import { useState } from "react";
import { router } from "@inertiajs/react";
import { Building2, RotateCcw, Save, Search } from "lucide-react";
import { ClinicPortalShell } from "@/clinic/shell/ClinicPortalShell";
import { Button } from "@/clinic/ui/Button";
import { PageHeader } from "@/clinic/ui/PageHeader";
import { SettingsTabs, type SettingsLinks } from "../Settings/SettingsTabs";

type Service = {
    id: number;
    code: string;
    name: string;
    category: string | null;
    clinic_price: number | null;
    branch_price: number | null;
};

type Props = {
    settings_links: SettingsLinks;
    branches: { id: number; name: string }[];
    branch: { id: number; name: string } | null;
    q: string;
    services: Service[];
    links: { self: string; set: string; clear: string };
};

const inputClass =
    "h-10 w-full rounded-xl border border-[#D8E2EC] bg-white px-3 text-[14px] text-cx-nav-ink outline-none focus:border-cx-brand focus:ring-2 focus:ring-cx-brand/20";
const money = (value: number | null) =>
    value === null ? "Not priced" : `₹${value.toLocaleString("en-IN")}`;

export default function BranchPrices(props: Props) {
    return (
        <ClinicPortalShell title="Branch prices">
            <BranchPricesPage {...props} />
        </ClinicPortalShell>
    );
}

function Row({
    service,
    branchId,
    links,
}: {
    service: Service;
    branchId: number;
    links: Props["links"];
}) {
    const [amount, setAmount] = useState(
        service.branch_price === null ? "" : String(service.branch_price),
    );
    const save = () =>
        router.put(
            links.set,
            { branch_id: branchId, procedure_id: service.id, amount },
            { preserveScroll: true },
        );
    const clear = () =>
        router.delete(links.clear, {
            data: { branch_id: branchId, procedure_id: service.id },
            preserveScroll: true,
        });
    return (
        <li className="flex flex-wrap items-center gap-3 rounded-2xl border border-[#E4ECF3] bg-white px-4 py-3">
            <div className="min-w-0 flex-1 basis-48">
                <p className="truncate text-[13.5px] font-semibold text-cx-nav-ink">
                    {service.name}
                </p>
                <p className="text-[12px] text-cx-text-2">
                    {service.code} · Clinic price {money(service.clinic_price)}
                    {service.branch_price !== null
                        ? " · this branch has its own price"
                        : " · this branch uses the clinic price"}
                </p>
            </div>
            <div className="w-32">
                <input
                    aria-label={`${service.name} price at this branch`}
                    type="number"
                    min={0}
                    className={inputClass}
                    value={amount}
                    placeholder="₹"
                    onChange={(event) => setAmount(event.target.value)}
                />
            </div>
            <Button
                size="sm"
                tone="primary"
                icon={Save}
                disabled={
                    amount === "" || Number(amount) === service.branch_price
                }
                onClick={save}
            >
                Save
            </Button>
            <Button
                size="sm"
                icon={RotateCcw}
                disabled={service.branch_price === null}
                onClick={clear}
            >
                Use clinic price
            </Button>
        </li>
    );
}

function BranchPricesPage({
    settings_links,
    branches,
    branch,
    q,
    services,
    links,
}: Props) {
    const [search, setSearch] = useState(q);
    const go = (next: { branch_id?: number; q?: string }) =>
        router.get(
            links.self,
            { branch_id: next.branch_id ?? branch?.id, q: next.q ?? search },
            { preserveState: true, preserveScroll: true },
        );
    return (
        <>
            <PageHeader
                icon={Building2}
                title="Branch prices"
                description="What a service costs at one branch when it differs from the clinic price."
            />
            <SettingsTabs active="branch-prices" links={settings_links} />
            <div className="mb-4 flex flex-wrap items-center gap-3">
                <select
                    aria-label="Branch"
                    className={`${inputClass} w-56`}
                    value={branch?.id ?? ""}
                    onChange={(event) =>
                        go({ branch_id: Number(event.target.value) })
                    }
                >
                    {branches.map((item) => (
                        <option key={item.id} value={item.id}>
                            {item.name}
                        </option>
                    ))}
                </select>
                <form
                    className="relative w-full max-w-sm"
                    onSubmit={(event) => {
                        event.preventDefault();
                        go({ q: search });
                    }}
                >
                    <Search className="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-cx-text-3" />
                    <input
                        aria-label="Search services"
                        className={`${inputClass} pl-9`}
                        placeholder="Search services"
                        value={search}
                        onChange={(event) => setSearch(event.target.value)}
                    />
                </form>
            </div>
            {branch ? (
                <ul className="space-y-2">
                    {services.map((service) => (
                        <Row
                            key={`${branch.id}-${service.id}-${service.branch_price}`}
                            service={service}
                            branchId={branch.id}
                            links={links}
                        />
                    ))}
                    {services.length === 0 ? (
                        <p className="text-[13px] text-cx-text-2">
                            No services found.
                        </p>
                    ) : null}
                </ul>
            ) : (
                <p className="text-[13px] text-cx-text-2">
                    You have no branch to price.
                </p>
            )}
        </>
    );
}
