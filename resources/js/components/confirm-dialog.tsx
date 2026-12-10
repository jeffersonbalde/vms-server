import VmsSeal from '@/components/vms-seal';
import { Dialog, DialogContent, DialogDescription, DialogTitle } from '@/components/ui/dialog';
import { cn } from '@/lib/utils';
import { type ReactNode } from 'react';

interface ConfirmDialogProps {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    title: string;
    description: ReactNode;
    confirmLabel: string;
    onConfirm: () => void;
    /** Shows the confirm button as busy and keeps the dialog from being dismissed. */
    processing?: boolean;
}

/** A plain yes/no question in the style of the rest of the system: seal, charcoal rule, orange action. */
export default function ConfirmDialog({ open, onOpenChange, title, description, confirmLabel, onConfirm, processing = false }: ConfirmDialogProps) {
    return (
        <Dialog open={open} onOpenChange={(next) => !processing && onOpenChange(next)}>
            <DialogContent
                overlayClassName="bg-[#1f2733]/60"
                className="text-vms-ink max-w-[400px] gap-0 overflow-hidden rounded-[4px] border-0 border-t-4 border-t-[#f26a0f] bg-white p-0 shadow-2xl sm:rounded-[4px] [&>button]:hidden"
            >
                <div className="flex items-start gap-3.5 px-6 pt-5 pb-4">
                    <VmsSeal className="size-11 shrink-0" />
                    <div className="min-w-0">
                        <DialogTitle className="text-base font-bold tracking-normal">{title}</DialogTitle>
                        <DialogDescription className="text-vms-mute mt-1.5 text-[13px] leading-relaxed">{description}</DialogDescription>
                    </div>
                </div>

                <div className="flex justify-end gap-2 border-t border-[#e3e8ef] bg-[#f6f8fa] px-6 py-3">
                    <button
                        type="button"
                        onClick={() => onOpenChange(false)}
                        disabled={processing}
                        className="border-vms-line2 hover:bg-vms-soft h-9 cursor-pointer rounded-[3px] border bg-white px-4 text-[13px] font-semibold disabled:cursor-default disabled:opacity-50"
                    >
                        Cancel
                    </button>
                    <button
                        type="button"
                        onClick={onConfirm}
                        disabled={processing}
                        className={cn(
                            'h-9 cursor-pointer rounded-[3px] bg-[#f26a0f] px-4 text-[13px] font-bold text-white hover:bg-[#d4570a] disabled:cursor-default disabled:opacity-60',
                        )}
                    >
                        {processing ? 'Please wait…' : confirmLabel}
                    </button>
                </div>
            </DialogContent>
        </Dialog>
    );
}
