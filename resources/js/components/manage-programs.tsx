import { listButtonClass } from '@/components/list-controls';
import { Dialog, DialogContent, DialogDescription, DialogTitle } from '@/components/ui/dialog';
import { cn } from '@/lib/utils';
import { router } from '@inertiajs/react';
import { Layers, Pencil, Plus, Trash2 } from 'lucide-react';
import { useState, type FormEvent } from 'react';

export interface Program {
    id: number;
    name: string;
}

interface ManageProgramsProps {
    open: boolean;
    onClose: () => void;
    programs: Program[];
    /** How many people each program has, within what is shown. */
    counts: Record<number, number>;
    nameLimit: number;
}

const solid = 'border-vms-slate bg-vms-slate hover:bg-vms-slate text-white';
const input = 'border-vms-line2 focus:border-vms-slate h-8 min-w-0 flex-1 rounded-md border bg-white px-2.5 text-[13px] outline-hidden';

const people = (total: number) => `${total.toLocaleString('en-US')} ${total === 1 ? 'person' : 'people'}`;

/** Adding, renaming and removing government programs. */
export default function ManagePrograms({ open, onClose, programs, counts, nameLimit }: ManageProgramsProps) {
    const [added, setAdded] = useState('');
    const [editing, setEditing] = useState<{ id: number; name: string } | null>(null);
    const [removing, setRemoving] = useState<number | null>(null);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');
    const [notice, setNotice] = useState('');

    const send = (method: 'post' | 'put' | 'delete', url: string, data: Record<string, string>, done: () => void) => {
        router.visit(url, {
            method,
            data,
            preserveState: true,
            preserveScroll: true,
            onStart: () => {
                setBusy(true);
                setError('');
                setNotice('');
            },
            onSuccess: done,
            onError: (errors) => setError(errors.name ?? 'That did not work. Try again.'),
            onFinish: () => setBusy(false),
        });
    };

    const add = (event: FormEvent) => {
        event.preventDefault();
        send('post', '/programs', { name: added }, () => {
            setNotice(`${added.trim()} was added.`);
            setAdded('');
        });
    };

    const rename = (event: FormEvent) => {
        event.preventDefault();

        if (editing) {
            send('put', `/programs/${editing.id}`, { name: editing.name }, () => {
                setEditing(null);
                setNotice('The new name was saved.');
            });
        }
    };

    const remove = (program: Program) =>
        send('delete', `/programs/${program.id}`, {}, () => {
            setRemoving(null);
            setNotice(`${program.name} was removed.`);
        });

    const close = () => {
        setEditing(null);
        setRemoving(null);
        setAdded('');
        setError('');
        setNotice('');
        onClose();
    };

    const edit = (program: Program) => {
        setEditing({ ...program });
        setRemoving(null);
        setError('');
        setNotice('');
    };

    const askToRemove = (program: Program) => {
        setRemoving(program.id);
        setEditing(null);
        setError('');
        setNotice('');
    };

    return (
        <Dialog open={open} onOpenChange={(next) => !next && close()}>
            <DialogContent
                overlayClassName="bg-slate-900/25"
                className="text-vms-ink border-vms-line flex max-h-[85vh] flex-col gap-0 overflow-hidden bg-white p-0 shadow-xl outline-hidden sm:max-w-md sm:rounded-xl"
            >
                <div className="border-vms-line border-b px-5 pt-4 pb-3">
                    <DialogTitle className="text-base">Manage programs</DialogTitle>
                    <DialogDescription className="text-vms-mute mt-1 text-xs">
                        The mobile app gets these names the next time it syncs.
                    </DialogDescription>
                </div>

                <ul className="min-h-0 overflow-y-auto text-[13px]">
                    {programs.length === 0 && <li className="text-vms-mute px-5 py-6 text-center">No programs yet. Add one below.</li>}
                    {programs.map((program) => (
                        <li key={program.id} className="border-vms-line flex min-h-14 items-center gap-3 border-b px-5 py-2 last:border-b-0">
                            {editing?.id === program.id ? (
                                <form onSubmit={rename} className="flex w-full gap-2">
                                    <input
                                        autoFocus
                                        value={editing.name}
                                        onChange={(event) => setEditing({ id: program.id, name: event.target.value })}
                                        maxLength={nameLimit}
                                        aria-label={`New name of ${program.name}`}
                                        className={input}
                                    />
                                    <button type="submit" disabled={busy} className={cn(listButtonClass, solid)}>
                                        Save
                                    </button>
                                    <button type="button" onClick={() => setEditing(null)} className={listButtonClass}>
                                        Cancel
                                    </button>
                                </form>
                            ) : removing === program.id ? (
                                <div className="flex w-full flex-wrap items-center gap-2">
                                    <p className="min-w-40 flex-1">
                                        <b>Remove {program.name}?</b>
                                        <span className="text-vms-mute block text-xs">Everyone in it will have no program.</span>
                                    </p>
                                    <button
                                        type="button"
                                        onClick={() => remove(program)}
                                        disabled={busy}
                                        className={cn(listButtonClass, 'border-red-700 bg-red-700 text-white hover:bg-red-800')}
                                    >
                                        Yes, remove
                                    </button>
                                    <button type="button" onClick={() => setRemoving(null)} className={listButtonClass}>
                                        Cancel
                                    </button>
                                </div>
                            ) : (
                                <>
                                    <span className="text-vms-slate flex size-8 shrink-0 items-center justify-center rounded-lg bg-[#eef2f8]">
                                        <Layers className="size-4" />
                                    </span>
                                    <span className="min-w-0 flex-1">
                                        <b className="block [overflow-wrap:anywhere]">{program.name}</b>
                                        <span className="text-vms-mute block text-xs tabular-nums">{people(counts[program.id] ?? 0)}</span>
                                    </span>
                                    <button type="button" onClick={() => edit(program)} className={cn(listButtonClass, 'px-2.5')}>
                                        <Pencil className="size-3.5" />
                                        Rename
                                    </button>
                                    <button
                                        type="button"
                                        onClick={() => askToRemove(program)}
                                        aria-label={`Remove ${program.name}`}
                                        title="Remove"
                                        className={cn(listButtonClass, 'text-vms-mute w-8 px-0 hover:bg-red-50 hover:text-red-700')}
                                    >
                                        <Trash2 className="size-3.5" />
                                    </button>
                                </>
                            )}
                        </li>
                    ))}
                </ul>

                <div className="border-vms-line bg-vms-soft border-t px-5 py-3.5">
                    <form onSubmit={add} className="flex gap-2">
                        <input
                            value={added}
                            onChange={(event) => setAdded(event.target.value)}
                            maxLength={nameLimit}
                            placeholder="New program name"
                            aria-label="New program name"
                            className={input}
                        />
                        <button type="submit" disabled={busy || added.trim() === ''} className={cn(listButtonClass, solid)}>
                            <Plus className="size-3.5" />
                            Add program
                        </button>
                    </form>

                    {error && (
                        <p role="alert" className="mt-2 text-xs font-semibold text-red-700">
                            {error}
                        </p>
                    )}
                    {notice && (
                        <p role="status" className="text-vms-ok mt-2 text-xs font-semibold">
                            ✓ {notice}
                        </p>
                    )}
                </div>
            </DialogContent>
        </Dialog>
    );
}
