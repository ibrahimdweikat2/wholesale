import { DatabaseBackup, Download } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { useAppDispatch } from '@/app/hooks';
import { Head } from '@/components/head';
import { AdminTitle, HowTo, TwoLines } from '@/components/lw/admin';
import { focusFirstError } from '@/components/lw/admin-forms';
import { Button, DataTable, Note, ShowPassword, TextField } from '@/components/lw/kit';
import type { NoteTone } from '@/components/lw/kit';
import { backupLink, requestBackup } from '@/features/admin/adminThunks';
import { reloadScreen } from '@/features/screens/screenThunks';
import { useThunkForm } from '@/hooks/use-thunk-form';

type Part = 'database' | 'files';
type Backup = { id: string; at: string; database: number | null; files: number | null };
type State = {
    state: 'idle' | 'waiting' | 'stuck' | 'running' | 'done' | 'failed';
    at: string | null;
    reason: string | null;
    cloud: string | null;
    /** The last backup holds the APP_KEY, locked with the backup password. */
    key: boolean;
};
type Props = {
    available: boolean;
    status: State;
    /** The day of the last full backup. */
    last: string | null;
    overdue: boolean;
    backups: Backup[];
    timezone: string;
};

const PART: Record<Part, string> = { database: 'Products, customers and orders', files: 'Photos and papers' };

function size(bytes: number): string {
    const mb = bytes / 1024 / 1024;
    if (mb >= 1024) {
        return `${(mb / 1024).toFixed(1)} GB`;
    }

    return mb >= 1 ? `${mb.toFixed(1)} MB` : `${Math.max(1, Math.round(bytes / 1024))} KB`;
}

/** What the last or current backup is doing, in words. */
function describe({ state, at, reason, cloud }: State): { tone: NoteTone; title: string; text: string } | null {
    switch (state) {
        case 'waiting':
            return { tone: 'wait', title: 'The backup starts in a few seconds', text: 'You can leave this page.' };
        case 'running':
            return {
                tone: 'info',
                title: 'We are making the backup now',
                text: 'You can leave this page. It goes on by itself.',
            };
        case 'stuck':
            return {
                tone: 'bad',
                title: 'The backup did not start',
                text: `You asked for it on ${at}. Tell your developer: run the setup on the server again (deploy/README.md).`,
            };
        case 'failed':
            return {
                tone: 'bad',
                title: 'The last backup did not work',
                text:
                    reason === 'disk'
                        ? `${at}: there is not enough free space on the server. Nothing was saved.`
                        : `${at}: it did not finish. Try again. If it fails again, tell your developer: sudo journalctl -u amana-backup -n 50`,
            };
        case 'done':
            return cloud === 'failed'
                ? {
                      tone: 'wait',
                      title: 'The backup is ready, but only on this server',
                      text: `${at}: the copy to Amazon S3 did not work. Download it and keep it safe.`,
                  }
                : null;
        default:
            return null;
    }
}

/** Super admin only: make a backup and download it. */
export default function Backups({ available, status, last, overdue, backups, timezone }: Props) {
    const dispatch = useAppDispatch();
    const [asking, setAsking] = useState(false);
    const [wanted, setWanted] = useState<{ backup: Backup; part: Part } | null>(null);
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

    return (
        <>
            <Head title="Backups" />
            <AdminTitle
                title="Backups"
                sub="A backup is a copy of your whole store: products, customers and orders. Make one before a big change."
                action={
                    <Button
                        icon={DatabaseBackup}
                        full="phone"
                        disabled={!available || busy || asking}
                        onClick={() => {
                            setAsking(true);
                            void dispatch(requestBackup()).finally(() => setAsking(false));
                        }}
                    >
                        {busy ? 'Making a backup…' : 'Make a backup now'}
                    </Button>
                }
            />

            {!available && (
                <Note>
                    <b>Backups do not work here</b>
                    <p>
                        They work on the live server only. If this is the live server, tell your developer to run{' '}
                        <code>bash deploy/here.sh setup</code> once.
                    </p>
                </Note>
            )}
            <div role="status" className="stack empty:hidden">
                {available && info && (
                    <Note tone={info.tone}>
                        <b>{info.title}</b>
                        <p>{info.text}</p>
                    </Note>
                )}
                {available && !busy && (
                    <Note tone={overdue ? 'bad' : 'ok'}>
                        <b>{last ? `Your last backup is from ${last}` : 'There is no backup yet'}</b>
                        <p>
                            {overdue
                                ? 'Make one now. If the server breaks, you lose everything after the last backup.'
                                : 'We suggest one a week. They are not made by themselves.'}
                        </p>
                    </Note>
                )}
                {available && last && !status.key && (status.state === 'done' || status.state === 'idle') && (
                    <Note tone="wait">
                        <b>Your last backup does not hold the key (APP_KEY)</b>
                        <p>
                            On a new server nobody could read the tax numbers of the stores. Run this once on the server
                            and choose a password: <code>sudo amana backup-password</code>. Then make a new backup.
                        </p>
                    </Note>
                )}
            </div>

            {wanted && (
                <AskPassword key={`${wanted.backup.id}-${wanted.part}`} {...wanted} onClose={() => setWanted(null)} />
            )}

            {backups.length > 0 && (
                <DataTable
                    caption="Backups"
                    minWidth={860}
                    columns={[
                        { label: 'Made on', width: 32 },
                        { label: 'What is in it', width: 28 },
                        { label: '', width: 40, right: true },
                    ]}
                    rows={backups.map((b) => ({
                        key: b.id,
                        cells: [
                            <TwoLines
                                key="d"
                                second={b.files === null ? 'Made before an update or a restore' : undefined}
                            >
                                {b.at}
                            </TwoLines>,
                            b.files === null ? 'Products, customers and orders' : 'Everything',
                            <span key="b" className="row justify-end gap-2">
                                {(Object.keys(PART) as Part[]).map((part) => {
                                    const bytes = b[part];

                                    return bytes === null ? null : (
                                        <Button
                                            key={part}
                                            kind="secondary"
                                            icon={Download}
                                            aria-label={`Download ${PART[part].toLowerCase()} of ${b.at}, ${size(bytes)}`}
                                            onClick={() => setWanted({ backup: b, part })}
                                        >
                                            {part === 'database' ? 'Data' : 'Photos'}, {size(bytes)}
                                        </Button>
                                    );
                                })}
                            </span>,
                        ],
                    }))}
                />
            )}

            <HowTo
                title="How do I keep a backup safe?"
                steps={[
                    <>
                        Download both files of a backup: <b>Data</b> and <b>Photos</b>.
                    </>,
                    'Keep them on a USB drive or in your own cloud folder. The copies here are lost together with the server.',
                    'Do not send them to anyone. They hold the details of your customers.',
                    <>
                        Keep the <b>backup password</b> in another place, for example in a password manager. It opens
                        the key in the backup, and without it nobody can read the tax numbers of the stores on a new
                        server.
                    </>,
                ]}
            />
            <HowTo
                title="How do I put a backup back?"
                steps={[
                    'Only do this when data is lost or damaged. Everything that happened after the backup is gone from the site, also orders.',
                    <>
                        On the server, run <code>sudo amana restore</code>. It shows the backups and asks which one you
                        want.
                    </>,
                    <>
                        Write <b>RESTORE</b> to go on. The store is closed for about a minute, and what was there is
                        backed up first, so you can go back.
                    </>,
                    <>
                        On a new server, first put both files in <code>/var/backups/amana</code>.
                    </>,
                ]}
            />
            <p className="text-sm text-mute">
                We keep the 5 newest backups you made, and the 5 newest from updates of the site. Older ones are
                deleted. Times are in the time zone of the store ({timezone}).
            </p>
        </>
    );
}

/** A backup holds the data of every customer, so the password is asked again. */
function AskPassword({ backup, part, onClose }: { backup: Backup; part: Part; onClose: () => void }) {
    const box = useRef<HTMLFormElement>(null);
    const form = useThunkForm({ password: '' });

    useEffect(() => {
        box.current?.scrollIntoView({ block: 'nearest' });
    }, []);

    return (
        <form
            ref={box}
            className="card important stack gap-4"
            noValidate
            onSubmit={(e) => {
                e.preventDefault();
                void form.submit(backupLink, {
                    transform: ({ password }) => ({ id: backup.id, part, password }),
                    onSuccess: ({ url }) => {
                        onClose();
                        // The answer is an attachment, so this page stays open.
                        window.location.assign(url);
                    },
                    onError: (error) => {
                        if (error.status === 404) {
                            form.setError('password', 'This backup is not on the server any more. Reload the page.');
                        }
                        focusFirstError(box);
                    },
                });
            }}
        >
            <div>
                <h2>Download: {PART[part].toLowerCase()}</h2>
                <p className="mt-1">
                    Backup of {backup.at}. It holds the details of your customers, so write your password first.
                </p>
            </div>
            <div className="max-w-[420px]">
                <ShowPassword>
                    {(type) => (
                        <TextField
                            label="Your password"
                            type={type}
                            autoComplete="current-password"
                            autoFocus
                            value={form.data.password}
                            error={form.errors.password}
                            onChange={(e) => form.setData('password', e.target.value)}
                        />
                    )}
                </ShowPassword>
            </div>
            <div className="row gap-3">
                <Button
                    type="submit"
                    icon={Download}
                    full="phone"
                    disabled={form.processing || form.data.password === ''}
                >
                    Download
                </Button>
                <Button kind="secondary" full="phone" onClick={onClose}>
                    Go back
                </Button>
            </div>
        </form>
    );
}
