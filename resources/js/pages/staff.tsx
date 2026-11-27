import InputError from '@/components/input-error';
import { StatusPill, type StatusStyle } from '@/components/status-pill';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogFooter, DialogHeader, DialogTitle, DialogTrigger } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import AppLayout from '@/layouts/app-layout';
import { type SharedData } from '@/types';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { FormEventHandler, useState } from 'react';

type RoleValue = 'manager' | 'receptionist' | 'housekeeper';

interface StaffMember {
    id: number;
    name: string;
    email: string;
    role: RoleValue;
    active: boolean;
    is_self: boolean;
}

interface RoleOption {
    value: RoleValue;
    label: string;
    access: string;
}

const statusStyles: Record<'active' | 'deactivated', StatusStyle> = {
    active: { label: 'Active', className: 'bg-emerald-50 text-emerald-700' },
    deactivated: { label: 'Deactivated', className: 'bg-slate-100 text-slate-600' },
};

function AddStaffDialog({ roles }: { roles: RoleOption[] }) {
    const [open, setOpen] = useState(false);
    const { data, setData, post, errors, processing, reset, clearErrors } = useForm({ name: '', email: '', role: 'receptionist', password: '' });

    const changeOpen = (next: boolean) => {
        setOpen(next);
        if (!next) {
            reset();
            clearErrors();
        }
    };

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post(route('staff.store'), { preserveScroll: true, onSuccess: () => changeOpen(false) });
    };

    return (
        <Dialog open={open} onOpenChange={changeOpen}>
            <DialogTrigger asChild>
                <Button>+ Add staff</Button>
            </DialogTrigger>
            <DialogContent>
                <form onSubmit={submit} className="space-y-4">
                    <DialogHeader>
                        <DialogTitle>Add staff</DialogTitle>
                    </DialogHeader>
                    <div className="grid gap-2">
                        <Label htmlFor="name">Name</Label>
                        <Input id="name" value={data.name} onChange={(e) => setData('name', e.target.value)} required />
                        <InputError message={errors.name} />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="email">Email</Label>
                        <Input id="email" type="email" value={data.email} onChange={(e) => setData('email', e.target.value)} required />
                        <InputError message={errors.email} />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="role">Role</Label>
                        <Select value={data.role} onValueChange={(value) => setData('role', value)}>
                            <SelectTrigger id="role">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                {roles.map((role) => (
                                    <SelectItem key={role.value} value={role.value}>
                                        {role.label}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        <InputError message={errors.role} />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="password">Initial password</Label>
                        <Input
                            id="password"
                            type="password"
                            autoComplete="new-password"
                            value={data.password}
                            onChange={(e) => setData('password', e.target.value)}
                            required
                        />
                        <p className="text-muted-foreground text-xs">Share it with the staff member; they can change it in their settings.</p>
                        <InputError message={errors.password} />
                    </div>
                    <DialogFooter>
                        <Button disabled={processing}>Add staff</Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

export default function Staff({ staff, roles }: { staff: StaffMember[]; roles: RoleOption[] }) {
    const { property, errors } = usePage<SharedData & { errors: Record<string, string> }>().props;

    const changeRole = (member: StaffMember, role: string) => router.put(route('staff.role', member.id), { role }, { preserveScroll: true });
    const toggle = (member: StaffMember) =>
        router.post(route(member.active ? 'staff.deactivate' : 'staff.reactivate', member.id), {}, { preserveScroll: true });

    return (
        <AppLayout>
            <Head title="Staff & activity" />
            <div className="flex flex-1 flex-col gap-6 p-6">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <h1 className="text-3xl font-bold tracking-tight">Staff &amp; activity</h1>
                        <p className="text-muted-foreground mt-1 text-sm">
                            {property.name} · {property.business_date}
                        </p>
                    </div>
                    <div className="flex gap-2">
                        <Button variant="outline" asChild>
                            <Link href={route('staff.activity')}>Activity log</Link>
                        </Button>
                        <AddStaffDialog roles={roles} />
                    </div>
                </div>

                {errors.staff && <p className="rounded-md bg-rose-50 px-4 py-3 text-sm text-rose-700">{errors.staff}</p>}

                <div className="bg-card rounded-xl border">
                    <h2 className="border-b p-5 text-lg font-semibold">Staff</h2>
                    <div className="overflow-x-auto">
                        <table className="w-full text-sm">
                            <thead className="text-muted-foreground text-left">
                                <tr className="border-b">
                                    <th className="px-5 py-3 font-medium">Name</th>
                                    <th className="px-5 py-3 font-medium">Role</th>
                                    <th className="px-5 py-3 font-medium">Status</th>
                                    <th className="px-5 py-3 font-medium">
                                        <span className="sr-only">Actions</span>
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                {staff.map((member) => (
                                    <tr key={member.id} className="border-b last:border-0">
                                        <td className="px-5 py-3">
                                            <div className="font-semibold">
                                                {member.name} {member.is_self && <span className="text-muted-foreground font-normal">(you)</span>}
                                            </div>
                                            <div className="text-muted-foreground text-xs">{member.email}</div>
                                        </td>
                                        <td className="px-5 py-3">
                                            <Select value={member.role} onValueChange={(role) => changeRole(member, role)} disabled={member.is_self}>
                                                <SelectTrigger className="w-40" aria-label={`Role for ${member.name}`}>
                                                    <SelectValue />
                                                </SelectTrigger>
                                                <SelectContent>
                                                    {roles.map((role) => (
                                                        <SelectItem key={role.value} value={role.value}>
                                                            {role.label}
                                                        </SelectItem>
                                                    ))}
                                                </SelectContent>
                                            </Select>
                                        </td>
                                        <td className="px-5 py-3">
                                            <StatusPill {...statusStyles[member.active ? 'active' : 'deactivated']} />
                                        </td>
                                        <td className="px-5 py-3 text-right">
                                            {!member.is_self && (
                                                <Button variant="outline" size="sm" onClick={() => toggle(member)}>
                                                    {member.active ? 'Deactivate' : 'Reactivate'}
                                                </Button>
                                            )}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </div>

                <div className="bg-card rounded-xl border">
                    <h2 className="border-b p-5 text-lg font-semibold">Role access</h2>
                    <dl className="divide-y">
                        {roles.map((role) => (
                            <div key={role.value} className="grid gap-1 px-5 py-3 text-sm sm:grid-cols-[10rem_1fr]">
                                <dt className="font-semibold">{role.label}</dt>
                                <dd className="text-muted-foreground">{role.access}</dd>
                            </div>
                        ))}
                    </dl>
                </div>
            </div>
        </AppLayout>
    );
}
