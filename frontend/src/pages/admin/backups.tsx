import { Download, TriangleAlert } from 'lucide-react';
import { useEffect, useState } from 'react';
import type { FormEvent } from 'react';
import { useAppDispatch } from '@/app/hooks';
import { Head } from '@/components/head';
import { Btn, Empty, ErrorText, Pill } from '@/components/lw/ui';
import { Dialog, DialogContent, DialogDescription, DialogTitle } from '@/components/ui/dialog';
import { backupLink, requestBackup } from '@/features/admin/adminThunks';
import { reloadScreen } from '@/features/screens/screenThunks';
import { useThunkForm } from '@/hooks/use-thunk-form';
import { AdminTitle, Card } from '@/layouts/admin-layout';

type Part = 'database' | 'files';
type Backup = { id: string; at: string; database: number | null; files: number | null };
type Status = {
    state: 'idle' | 'waiting' | 'stuck' | 'running' | 'done' | 'failed';
    at: string | null;
    reason: string | null;
    cloud: string | null;
};
type Props = {
    available: boolean;
    status: Status;
    last: string | null;
    overdue: boolean;
    backups: Backup[];
    timezone: string;
};

const PARTS: { id: Part; label: string }[] = [
    { id: 'database', label: 'Database' },
    { id: 'files', label: 'Photos and documents' },
];

function size(bytes: number): string {
    const mb = bytes / 1024 / 1024;
    if (mb >= 1024) {
        return `${(mb / 1024).toFixed(1)} GB`;
    }

    return mb >= 1 ? `${mb.toFixed(1)} MB` : `${Math.max(1, Math.round(bytes / 1024))} KB`;
}

/** What the last or current backup is doing, in words. */
function describe({ state, at, reason, cloud }: Status): { color: string; label: string; text: string } | null {
    switch (state) {
        case 'waiting':
            return { color: '#F6EBB5', label: 'Starting', text: 'The server starts the backup in a few seconds.' };
        case 'running':
            return { color: '#D3E6F7', label: 'In progress', text: 'You can leave this page. The backup goes on.' };
        case 'stuck':
            return {
                color: '#F9D3DF',
                label: 'Not started',
                text: `Asked for on ${at}, but the server did not start it. Run the setup on the server again (deploy/README.md).`,
            };
        case 'failed':
            return {
                color: '#F9D3DF',
                label: 'Failed',
                text:
                    reason === 'disk'
                        ? `${at}: there is not enough free space on the server. Nothing was backed up.`
                        : `${at}: the backup did not finish. Try again. If it fails again, look on the server with: sudo journalctl -u amana-backup -n 50`,
            };
        case 'done':
            if (cloud === 'failed') {
                return {
                    color: '#FCDCC5',
                    label: 'Done, not copied',
                    text: `${at}: the backup is on the server, but the copy to Amazon S3 failed.`,
                };
            }

            return {
                color: '#CDEFE3',
                label: 'Done',
                text: cloud === 'copied' ? `${at}. Also copied to Amazon S3.` : (at ?? ''),
            };
        default:
            return null;
    }
}

/** Added screen (docs/02 §4), super admin only: make a backup and download it. */
export default function Backups({ available, status, last, overdue, backups, timezone }: Props) {
    const dispatch = useAppDispatch();
    const [asking, setAsking] = useState(false);
    const [wanted, setWanted] = useState<{ backup: Backup; part: Part } | null>(null);
    const form = useThunkForm({ password: '' });
    const busy = status.state === 'waiting' || status.state === 'running';
    const info = describe(status);

    // Follow a backup until it ends.
    useEffect(() => {
        if (!busy) {
            return;
        }
        const timer = window.setInterval(() => void dispatch(reloadScreen()), 3000);

        return () => window.clearInterval(timer);
    }, [busy, dispatch]);

    const start = () => {
        setAsking(true);
        void dispatch(requestBackup()).finally(() => setAsking(false));
    };

    const close = () => {
        setWanted(null);
        form.reset();
        form.clearErrors();
    };

    const download = (e: FormEvent) => {
        e.preventDefault();
        if (!wanted) {
            return;
        }
        void form.submit(backupLink, {
            transform: ({ password }) => ({ id: wanted.backup.id, part: wanted.part, password }),
            onSuccess: ({ url }) => {
                close();
                // The answer is an attachment, so this page stays open.
                window.location.assign(url);
            },
            onError: (error) => {
                if (error.status === 404) {
                    form.setError('password', 'This backup is not on the server any more. Reload the page.');
                }
            },
        });
    };

    return (
        <>
            <Head title="Backups" />
            <AdminTitle
                title="Backups"
                sub="A copy of the database and of all uploaded photos and documents."
                action={
                    <Btn size="lg" onClick={start} disabled={!available || busy || asking}>
                        {busy ? 'Making a backup…' : 'Back up now'}
                    </Btn>
                }
            />

            {!available && (
                <Card className="mt-[22px]">
                    <h2 className="text-lg font-semibold">Backups are not set up here</h2>
                    <p className="mt-1.5 text-sm text-mute">
                        They only work on the live server. If this is the live server, run{' '}
                        <code>bash deploy/here.sh setup</code> on it once.
                    </p>
                </Card>
            )}

            {available && overdue && !busy && (
                <div
                    role="alert"
                    className="mt-[22px] flex items-start gap-3 rounded-[20px] bg-[#FCDCC5] px-5 py-4 text-sm text-[#111]"
                >
                    <TriangleAlert className="mt-0.5 size-[18px] shrink-0" aria-hidden />
                    <span>
                        <b className="font-semibold">
                            {last ? `The last full backup is from ${last}.` : 'There is no full backup yet.'}
                        </b>{' '}
                        Backups are not made by themselves. If the server is lost, everything after the last backup is
                        lost too.
                    </span>
                </div>
            )}

            {available && (
                <Card className="mt-[18px]">
                    <div aria-live="polite">
                        {info && (
                            <div className="mb-4 flex flex-wrap items-center gap-x-3 gap-y-1.5 border-b border-line pb-4 text-sm">
                                <Pill color={info.color}>{info.label}</Pill>
                                <span className="min-w-0 flex-[1_1_220px]">{info.text}</span>
                            </div>
                        )}
                    </div>
                    <h2 className="text-lg font-semibold">On the server</h2>
                    {backups.length === 0 ? (
                        <Empty>No backups yet.</Empty>
                    ) : (
                        <ul className="mt-2.5">
                            {backups.map((b) => (
                                <li
                                    key={b.id}
                                    className="flex flex-wrap items-center justify-between gap-3 border-t border-line py-3.5"
                                >
                                    <div>
                                        <div className="text-[15px] font-semibold">{b.at}</div>
                                        <div className="text-[13px] text-mute">
                                            {b.files === null
                                                ? 'Before an update of the site · database only'
                                                : 'Full backup'}
                                        </div>
                                    </div>
                                    <div className="flex flex-wrap gap-2">
                                        {PARTS.map(({ id, label }) => {
                                            const bytes = b[id];

                                            return bytes === null ? null : (
                                                <Btn
                                                    key={id}
                                                    size="sm"
                                                    variant="outline"
                                                    onClick={() => setWanted({ backup: b, part: id })}
                                                    aria-label={`Download ${label.toLowerCase()} of ${b.at}`}
                                                >
                                                    <Download className="size-[15px]" aria-hidden />
                                                    {label} · {size(bytes)}
                                                </Btn>
                                            );
                                        })}
                                    </div>
                                </li>
                            ))}
                        </ul>
                    )}
                    <ul className="mt-4 flex list-disc flex-col gap-1 border-t border-line pt-4 pl-4 text-[13px] text-mute">
                        <li>
                            The server keeps the 5 newest full backups, and the 5 newest that updates of the site made.
                            Older ones are deleted.
                        </li>
                        <li>
                            Download both files of a backup and keep them somewhere else: these copies are lost together
                            with the server.
                        </li>
                        <li>The files hold the data of your customers. Do not share them.</li>
                        <li>
                            The APP_KEY of the server is not in the backup. Without it the EINs of the stores cannot be
                            read, so keep a copy of it too.
                        </li>
                        <li>Times are in the time zone of the store ({timezone}).</li>
                    </ul>
                </Card>
            )}

            <Dialog open={wanted !== null} onOpenChange={(open) => !open && close()}>
                <DialogContent className="rounded-[22px] bg-white text-[#111]">
                    <DialogTitle>
                        Download {wanted?.part === 'files' ? 'photos and documents' : 'the database'}
                    </DialogTitle>
                    <DialogDescription className="text-[#5E5E5A]">
                        Backup of {wanted?.backup.at}. It holds the data of your customers, so enter your password
                        first.
                    </DialogDescription>
                    <form onSubmit={download} className="flex flex-col gap-4">
                        <label className="label">
                            Your password
                            <input
                                type="password"
                                className="field"
                                autoComplete="current-password"
                                autoFocus
                                required
                                value={form.data.password}
                                onChange={(e) => form.setData('password', e.target.value)}
                            />
                            <ErrorText message={form.errors.password} />
                        </label>
                        <div className="flex flex-wrap gap-2">
                            <Btn
                                type="submit"
                                disabled={form.processing || form.data.password === ''}
                                className="bg-[#111] text-white"
                            >
                                Download
                            </Btn>
                            <Btn variant="outline" onClick={close} className="border-[#111] text-[#111]">
                                Cancel
                            </Btn>
                        </div>
                    </form>
                </DialogContent>
            </Dialog>
        </>
    );
}
