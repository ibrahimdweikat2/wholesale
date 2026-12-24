import { CircleHelp, Copy, RotateCcw } from 'lucide-react';
import { useEffect, useState } from 'react';
import { toast } from 'sonner';
import { useAppDispatch } from '@/app/hooks';
import { Head } from '@/components/head';
import { AdminTitle, HowTo } from '@/components/lw/admin';
import { Button, DataTable, Help, Note, Status } from '@/components/lw/kit';
import type { Tone } from '@/components/lw/kit';
import { reloadScreen } from '@/features/screens/screenThunks';

type Row = { label: string; value: string };
type Disk = {
    mount: string;
    device: string | null;
    type: string | null;
    total: number;
    used: number;
    free: number;
    site: boolean;
    backups: boolean;
};
type Props = {
    linux: boolean;
    cpu: { percent: number | null; cores: number | null; model: string | null; load: number[] | null };
    memory: { total: number; used: number; available: number; swap_total: number; swap_used: number } | null;
    disks: Disk[];
    programs: { name: string; processes: number; memory: number }[];
    services: { label: string; running: boolean | null }[];
    system: Row[];
    software: Row[];
    site: { label: string; bytes: number }[];
    measured: string;
    timezone: string;
};

/** How often the numbers are read again while the page is open and in view. */
const EVERY_SECONDS = 5;

function size(bytes: number): string {
    const gb = bytes / 1024 ** 3;
    if (gb >= 100) {
        return `${Math.round(gb)} GB`;
    }
    if (gb >= 1) {
        return `${gb.toFixed(1)} GB`;
    }
    const mb = bytes / 1024 ** 2;

    return mb >= 1 ? `${Math.round(mb)} MB` : `${Math.max(1, Math.round(bytes / 1024))} KB`;
}

const share = (part: number, whole: number) => (whole > 0 ? (part / whole) * 100 : 0);
const percent = (p: number) => (p > 0 && p < 1 ? 'less than 1%' : `${Math.round(p)}%`);

type Check = { name: string; text: string; tone: Tone; word: string; used?: number };

/** From 75% on it is worth a look, from 90% on it is a problem. */
function full(name: string, text: string, used: number, words: [string, string, string]): Check {
    const step = used >= 90 ? 2 : used >= 75 ? 1 : 0;

    return { name, text, used, tone: (['ok', 'wait', 'bad'] as const)[step], word: words[step] };
}

/** What each program does for the store, in place of its name. */
function service({ label, running }: Props['services'][number]): Check {
    const [name, text] = label.startsWith('Emails')
        ? ['Emails are going out', 'The program that sends the emails']
        : label.startsWith('Database')
          ? ['Products and orders are saved', 'The database']
          : label.startsWith('PHP')
            ? ['The store answers', 'PHP, the program behind every page']
            : ['The store is open', 'The web server'];

    return {
        name,
        text,
        ...(running === null
            ? { tone: 'off', word: 'Not known' }
            : running
              ? { tone: 'ok', word: 'Works' }
              : { tone: 'bad', word: 'Stopped' }),
    };
}

/** Super admin only: is the computer behind the store fine? The numbers for a developer are folded away. */
export default function Server(props: Props) {
    const { linux, cpu, memory, disks, programs, services, system, software, site, measured, timezone } = props;
    const dispatch = useAppDispatch();
    const [checking, setChecking] = useState(false);

    // Live numbers, but no requests from a tab nobody looks at.
    useEffect(() => {
        const timer = window.setInterval(() => {
            if (document.visibilityState === 'visible') {
                void dispatch(reloadScreen());
            }
        }, EVERY_SECONDS * 1000);

        return () => window.clearInterval(timer);
    }, [dispatch]);

    const disk = disks.find((d) => d.site) ?? disks[0];
    const checks: Check[] = [
        ...services.map(service),
        ...(disk
            ? [
                  full(
                      'Space for files',
                      `${size(disk.used)} used of ${size(disk.total)}`,
                      share(disk.used, disk.total),
                      ['Enough', 'Getting full', 'Almost full'],
                  ),
              ]
            : []),
        ...(memory
            ? [
                  full(
                      'Memory',
                      `${size(memory.used)} used of ${size(memory.total)}`,
                      share(memory.used, memory.total),
                      ['Enough', 'Getting full', 'Almost full'],
                  ),
              ]
            : []),
        ...(cpu.percent !== null
            ? [
                  full('Speed', `The processor works at ${percent(cpu.percent)}`, cpu.percent, [
                      'Fine',
                      'Busy',
                      'Very busy',
                  ]),
              ]
            : []),
    ];
    const worst: Tone = checks.some((c) => c.tone === 'bad')
        ? 'bad'
        : checks.some((c) => c.tone === 'wait')
          ? 'wait'
          : 'ok';

    const details = () =>
        [
            `Server of the store, ${measured} (${timezone})`,
            ...checks.map((c) => `${c.name}: ${c.word}. ${c.text}`),
            '',
            ...[...system, ...software].map((r) => `${r.label}: ${r.value}`),
            ...(cpu.load ? [`Load: ${cpu.load.map((l) => l.toFixed(2)).join(' / ')}`] : []),
            ...(memory && memory.swap_total > 0
                ? [`Swap: ${size(memory.swap_used)} of ${size(memory.swap_total)}`]
                : []),
            ...disks.map((d) => `Disk ${d.mount}: ${size(d.used)} of ${size(d.total)}, ${size(d.free)} free`),
            ...site.map((s) => `${s.label}: ${size(s.bytes)}`),
            ...programs.map((p) => `${p.name} x${p.processes}: ${size(p.memory)}`),
        ].join('\n');

    return (
        <>
            <Head title="Server" />
            <AdminTitle
                title="Server"
                sub="The computer that runs your store. If everything is green, you have nothing to do."
            />
            {!linux ? (
                <Note icon={CircleHelp}>
                    <b>This is not the live server</b>
                    <p>Here we can only read the space for files. On the live server you see all the checks.</p>
                </Note>
            ) : worst === 'ok' ? (
                <Note tone="ok">
                    <b>Everything works</b>
                    <p>
                        Last check: {measured}. It checks again by itself every {EVERY_SECONDS} seconds.
                    </p>
                </Note>
            ) : (
                <Note tone={worst}>
                    <b>{worst === 'bad' ? 'Something needs help' : 'Keep an eye on it'}</b>
                    <p>
                        {checks
                            .filter((c) => c.tone === worst)
                            .map((c) => `${c.name}: ${c.word.toLowerCase()}`)
                            .join('. ')}
                        . Last check: {measured}.
                    </p>
                </Note>
            )}
            <section className="card">
                <h2>Checks</h2>
                <ul className="checks-2 mt-2">
                    {checks.map((c) => (
                        <li key={c.name} className="row spread border-t border-line py-3.5">
                            <div className="min-w-0 flex-[1_1_220px]">
                                <h3>{c.name}</h3>
                                <p className="text-mute">{c.text}</p>
                                {c.used !== undefined && <Meter name={c.name} used={c.used} tone={c.tone} />}
                            </div>
                            <Status tone={c.tone}>{c.word}</Status>
                        </li>
                    ))}
                </ul>
            </section>
            <HowTo
                title="What do I do when something is red?"
                steps={[
                    <>
                        Wait 5 minutes and press <b>Check again</b>.
                    </>,
                    <>
                        Still red? Press <b>Copy the details for my developer</b>.
                    </>,
                    'Send them to the person who looks after your website.',
                ]}
            />
            <div className="row gap-3">
                <Button
                    icon={RotateCcw}
                    full="phone"
                    disabled={checking}
                    onClick={() => {
                        setChecking(true);
                        void dispatch(reloadScreen()).finally(() => setChecking(false));
                    }}
                >
                    {checking ? 'Checking…' : 'Check again'}
                </Button>
                <Button
                    kind="secondary"
                    icon={Copy}
                    full="phone"
                    onClick={() =>
                        void navigator.clipboard.writeText(details()).then(
                            () => toast.success('Copied. Paste it in an email or a message.'),
                            () => toast.error('We could not copy it. Open the details below and take a picture.'),
                        )
                    }
                >
                    Copy the details for my developer
                </Button>
            </div>
            <Help title="Details for your developer" white>
                <div className="stack gap-6">
                    <DataTable
                        caption="Disks"
                        minWidth={620}
                        columns={[
                            { label: 'Disk', width: 34 },
                            { label: 'Used', width: 22, right: true },
                            { label: 'Free', width: 22, right: true },
                            { label: 'Size', width: 22, right: true },
                        ]}
                        rows={disks.map((d) => ({
                            key: d.mount,
                            cells: [
                                <span key="m" className="break-all">
                                    {d.mount}
                                    <span className="block text-sm font-normal text-mute">
                                        {[d.device, d.type, d.site && 'the site', d.backups && 'backups']
                                            .filter(Boolean)
                                            .join(' · ')}
                                    </span>
                                </span>,
                                `${size(d.used)} (${percent(share(d.used, d.total))})`,
                                size(d.free),
                                size(d.total),
                            ],
                        }))}
                    />
                    <div className="flow-2 align-top">
                        <Facts
                            title="What the site keeps"
                            note="Counted again every 10 minutes"
                            rows={site.map((s) => ({ label: s.label, value: size(s.bytes) }))}
                        />
                        {programs.length > 0 && (
                            <Facts
                                title="What uses the memory"
                                note="×3 means 3 processes together. Shared memory counts in each of them."
                                rows={programs.map((p) => ({
                                    label: p.processes > 1 ? `${p.name} ×${p.processes}` : p.name,
                                    value: size(p.memory),
                                }))}
                            />
                        )}
                        <Facts
                            title="The server"
                            rows={[
                                ...system,
                                ...(cpu.load
                                    ? [
                                          {
                                              label: 'Load, 1, 5 and 15 minutes',
                                              value: cpu.load.map((l) => l.toFixed(2)).join(' · '),
                                          },
                                      ]
                                    : []),
                                ...(memory && memory.swap_total > 0
                                    ? [
                                          {
                                              label: 'Swap',
                                              value: `${size(memory.swap_used)} of ${size(memory.swap_total)}`,
                                          },
                                      ]
                                    : []),
                            ]}
                        />
                        <Facts title="Software" rows={software} />
                    </div>
                    {services.some((s) => s.running === false) && (
                        <p>
                            A program that stopped starts again within seconds. If it does not, look on the server with{' '}
                            <code className="break-words">sudo systemctl status nginx php-fpm mariadb amana-queue</code>
                        </p>
                    )}
                    <p className="text-sm text-mute">Times are in the time zone of the store ({timezone}).</p>
                </div>
            </Help>
        </>
    );
}

function Meter({ name, used, tone }: { name: string; used: number; tone: Tone }) {
    return (
        <div
            role="meter"
            aria-label={`${name} in use`}
            aria-valuemin={0}
            aria-valuemax={100}
            aria-valuenow={Math.round(used)}
            aria-valuetext={percent(used)}
            className="mt-2 h-2.5 max-w-[320px] overflow-hidden rounded-full bg-[var(--lw-track)]"
        >
            <div
                className="h-full rounded-r"
                style={{
                    width: `${Math.min(100, Math.max(used, 1))}%`,
                    background:
                        tone === 'bad' ? 'var(--lw-bad)' : tone === 'wait' ? 'var(--lw-wait)' : 'var(--lw-accent)',
                }}
            />
        </div>
    );
}

function Facts({ title, note, rows }: { title: string; note?: string; rows: Row[] }) {
    return (
        <section>
            <h3>{title}</h3>
            <dl className="facts-list mt-2">
                {rows.map((r) => (
                    <FactRow key={r.label} {...r} />
                ))}
            </dl>
            {note && <p className="mt-2 text-sm text-mute">{note}</p>}
        </section>
    );
}

const FactRow = ({ label, value }: Row) => (
    <>
        <dt>{label}</dt>
        <dd className="break-words">{value}</dd>
    </>
);
