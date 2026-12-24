import { Head } from '@/components/head';
import { AdminTitle, Tabs } from '@/components/lw/admin';
import { DataTable, Help } from '@/components/lw/kit';

type Counts = { buyers: number; guests: number; total: number };
type Month = Counts & { month: string; label: string };
type Props = {
    period: '7' | '30' | 'year';
    people: Counts;
    /** The same number of days before. Null: people were not counted on all of them. */
    before: number | null;
    applications: number;
    orders: number;
    today: Counts;
    /** Newest first. */
    months: Month[];
    since: string | null;
    timezone: string;
};

const number = (n: number) => n.toLocaleString('en-US');
const PERIODS = [
    { id: '7', name: 'Last 7 days' },
    { id: '30', name: 'Last 30 days' },
    { id: 'year', name: 'This year' },
];

/** "18% more than the 7 days before". */
function Change({ now, before, period }: { now: number; before: number | null; period: Props['period'] }) {
    if (!before || period === 'year') {
        return null;
    }
    const change = Math.round(((now - before) / before) * 100);

    return (
        <>
            {change === 0 ? (
                'The same as'
            ) : (
                <span className={change > 0 ? 'up' : 'down'}>
                    {Math.abs(change)}% {change > 0 ? 'more' : 'fewer'}
                </span>
            )}{' '}
            {change === 0 ? '' : 'than '}the {period} days before
        </>
    );
}

/** Super admin only: how many people open the store (docs/05 §9). */
export default function Visitors({
    period,
    people,
    before,
    applications,
    orders,
    today,
    months,
    since,
    timezone,
}: Props) {
    const most = Math.max(...months.map((m) => m.total), 1);

    return (
        <>
            <Head title="Visitors" />
            <AdminTitle title="Visitors" sub="How many people open the store." />
            <Tabs
                label="Which days"
                tabs={PERIODS}
                value={period}
                href={(id) => (id === '7' ? '/admin/visitors' : `/admin/visitors?period=${id}`)}
            />
            <section className="grid-4 two-on-phone" aria-label={PERIODS.find((p) => p.id === period)?.name}>
                <div className="kpi">
                    People
                    <b className="tabular-nums">{number(people.total)}</b>
                    <span className="text-sm">
                        <Change now={people.total} before={before} period={period} />
                    </span>
                </div>
                <div className="kpi">
                    Signed in
                    <b className="tabular-nums">{number(people.buyers)}</b>
                    <span className="text-sm text-mute">{number(people.guests)} were not signed in</span>
                </div>
                <div className="kpi">
                    Asked for an account
                    <b className="tabular-nums">{number(applications)}</b>
                    <span className="text-sm text-mute">New stores</span>
                </div>
                <div className="kpi">
                    Orders placed
                    <b className="tabular-nums">{number(orders)}</b>
                    <span className="text-sm text-mute">
                        {number(today.total)} {today.total === 1 ? 'person' : 'people'} on the site today
                    </span>
                </div>
            </section>
            <section className="card">
                <h2>Month by month</h2>
                {since ? (
                    <>
                        <p className="text-mute">We count people since {since}.</p>
                        <div className="mt-4">
                            <DataTable
                                caption="Visitors of each month"
                                minWidth={680}
                                columns={[
                                    { label: 'Month', width: 22 },
                                    { label: 'People', width: 42 },
                                    { label: 'Signed in', width: 18, right: true },
                                    { label: 'Not signed in', width: 18, right: true },
                                ]}
                                rows={months.map((m) => ({
                                    key: m.month,
                                    cells: [
                                        m.label,
                                        <span key="p" className="flex items-center gap-3">
                                            <b className="w-14 shrink-0 tabular-nums">{number(m.total)}</b>
                                            <span className="hidden flex-1 desk:block" aria-hidden>
                                                <i
                                                    className="block h-2.5 rounded-r bg-acc"
                                                    style={{ width: `${Math.max((m.total / most) * 100, 0.5)}%` }}
                                                />
                                            </span>
                                        </span>,
                                        <span key="b" className="tabular-nums">
                                            {number(m.buyers)}
                                        </span>,
                                        <span key="g" className="tabular-nums">
                                            {number(m.guests)}
                                        </span>,
                                    ],
                                }))}
                            />
                        </div>
                    </>
                ) : (
                    <p className="mt-2">Nobody was counted yet. The numbers start with the next visitor.</p>
                )}
            </section>
            <Help title="How do you count people?" white>
                <ul className="list-disc pl-5">
                    <li>A signed-in store counts once a day, on all its phones and computers together.</li>
                    <li>
                        Everybody else counts once a day by their internet connection, so people who share one
                        connection are one person.
                    </li>
                    <li>Your own team and search engines do not count.</li>
                    <li>We do not keep names or addresses of people who are not signed in.</li>
                    <li>A day starts at midnight in the time zone of the store ({timezone}).</li>
                </ul>
            </Help>
        </>
    );
}
