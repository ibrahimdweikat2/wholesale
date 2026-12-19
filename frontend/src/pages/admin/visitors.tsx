import { Head } from '@/components/head';
import { StatCard } from '@/components/lw/ui';
import { AdminTitle, Card } from '@/layouts/admin-layout';

type Counts = { buyers: number; guests: number; total: number };
type Month = Counts & { month: string; label: string };
type Props = { today: Counts; months: Month[]; since: string | null; timezone: string };

const number = (n: number) => n.toLocaleString('en-US');
const split = (c: Counts) => `${number(c.buyers)} signed in · ${number(c.guests)} ${c.guests === 1 ? 'guest' : 'guests'}`;

/** Added screen (docs/02 §4), super admin only: how many people visit the site each month. */
export default function Visitors({ today, months, since, timezone }: Props) {
    const [current, previous] = months;
    const most = Math.max(...months.map((m) => m.total), 1);

    return (
        <>
            <Head title="Visitors" />
            <AdminTitle title="Visitors" sub="How many people visit the store each month. Everybody counts once a day, however often they come back." />

            <div className="mt-[22px] grid grid-cols-1 gap-3.5 sm:grid-cols-3">
                <StatCard label={`This month · ${current.label}`} value={number(current.total)} sub={split(current)} tint="#D3E6F7" />
                <StatCard label="Today" value={number(today.total)} sub={split(today)} />
                <StatCard
                    label={previous ? `Last month · ${previous.label}` : 'Last month'}
                    value={previous ? number(previous.total) : '–'}
                    sub={previous ? split(previous) : since ? `Counting started on ${since}` : 'Nobody was counted yet'}
                    muted
                />
            </div>

            <Card className="mt-[18px]">
                <h2 className="text-lg font-semibold">Visitors per month</h2>
                <table className="mt-2.5 w-full table-fixed text-sm">
                    <thead>
                        <tr className="border-b border-line text-left text-[11px] text-mute sm:text-xs sm:tracking-[1px]">
                            <th scope="col" className="py-2.5 font-semibold sm:w-[150px]">MONTH</th>
                            {/* The bars compare the months; the numbers say it all on a phone. */}
                            <th scope="col" aria-hidden className="hidden sm:table-cell" />
                            <th scope="col" className="w-[66px] text-right font-semibold sm:w-[90px]">VISITORS</th>
                            <th scope="col" className="w-[72px] text-right font-semibold sm:w-[90px]">SIGNED IN</th>
                            <th scope="col" className="w-[60px] text-right font-semibold sm:w-[80px]">GUESTS</th>
                        </tr>
                    </thead>
                    <tbody>
                        {months.map((m) => (
                            <tr key={m.month} className="border-b border-line last:border-0 hover:bg-[#FAF9F6]">
                                <th scope="row" className="py-3.5 text-left font-semibold">{m.label}</th>
                                <td aria-hidden className="hidden pr-2 sm:table-cell">
                                    {previous && m.total > 0 && <div className="h-3 min-w-[3px] rounded-r-[4px] bg-[#111]" style={{ width: `${(m.total / most) * 100}%` }} />}
                                </td>
                                <td className="text-right font-semibold tabular-nums">{number(m.total)}</td>
                                <td className="text-right tabular-nums">{number(m.buyers)}</td>
                                <td className="text-right tabular-nums">{number(m.guests)}</td>
                            </tr>
                        ))}
                    </tbody>
                </table>
                <ul className="mt-4 flex list-disc flex-col gap-1 border-t border-line pt-4 pl-4 text-[13px] text-mute">
                    <li>People with an account count once a day by their account, on all their devices together.</li>
                    <li>Guests count once a day by their IP address, so people who share one internet connection are one guest.</li>
                    <li>Your own team and search engine robots are not counted.</li>
                    <li>
                        Days follow the time zone of the store ({timezone}).{since && ` Counting started on ${since}.`}
                    </li>
                </ul>
            </Card>
        </>
    );
}
