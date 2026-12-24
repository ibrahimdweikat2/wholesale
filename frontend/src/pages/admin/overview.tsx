import { Box, CreditCard, FileText, Package, Store } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import type { ReactNode } from 'react';
import { Head } from '@/components/head';
import { AdminTitle, WithPhoto } from '@/components/lw/admin';
import { ButtonLink, Note } from '@/components/lw/kit';
import { useSession } from '@/hooks/use-session';
import { plural } from '@/lib/money';

type Change = { percent: number; against: string };
type Day = { day: string; date: string; cents: number; amount: string };
type Props = {
    today: string;
    sales: { label: string; amount: string; orders: number; change: Change }[];
    week: { amount: string; change: number; days: Day[] };
    best: { name: string; image: string | null; amount: string }[];
    stats: { ordersToday: number; orderedToday: string; waitingAmount: string; waitingCount: number };
    /** Super admin only. */
    visitors: { buyers: number; guests: number; total: number } | null;
    todo: {
        payments: number;
        sent: number;
        toPack: number;
        oldestToPack: string | null;
        stores: number;
        oldestStore: string | null;
        certificates: number;
        endedCertificates: number;
        endedStore: { id: number; display_name: string } | null;
        lowStock: number;
        lowStockNames: string[];
    };
};

/** "12% more than the week before". 0 also when there is nothing to compare with. */
function ChangeText({ percent, against }: Change) {
    const part = Math.abs(percent).toLocaleString('en-US');

    return percent ? (
        <span className="text-sm">
            <span className={percent > 0 ? 'up' : 'down'}>
                {part}% {percent > 0 ? 'more' : 'less'}
            </span>{' '}
            than {against}
        </span>
    ) : (
        <span className="text-sm text-mute">Nothing to compare with yet</span>
    );
}

function Task({
    icon: Icon,
    title,
    text,
    href,
    button,
    quiet,
}: {
    icon: LucideIcon;
    title: string;
    text: string;
    href: string;
    button: string;
    quiet?: boolean;
}) {
    return (
        <li className="task">
            <span className="task-icon">
                <Icon size={26} aria-hidden />
            </span>
            <div>
                <h3>{title}</h3>
                <p className="text-mute">{text}</p>
            </div>
            <ButtonLink href={href} kind={quiet ? 'secondary' : 'main'}>
                {button}
            </ButtonLink>
        </li>
    );
}

function Kpi({ label, value, children }: { label: string; value: string | number; children: ReactNode }) {
    return (
        <div className="kpi">
            {label}
            <b className="tabular-nums">{value}</b>
            {children}
        </div>
    );
}

/** One bar per day with its amount on top: no scale to read. */
function WeekChart({ days }: { days: Day[] }) {
    const top = Math.max(...days.map((d) => d.cents), 1);

    return (
        <div
            role="img"
            aria-label={`Sales by day. ${days.map((d) => `${d.date}: ${d.amount}`).join(', ')}.`}
            className="week-chart"
        >
            {days.map((d) => (
                <div key={d.date} title={`${d.date}: ${d.amount}`}>
                    <b>{Math.round(d.cents / 100).toLocaleString('en-US')}</b>
                    <i style={{ height: `${(Math.max(0, d.cents) / top) * 100}%` }} />
                    <span>
                        {d.day}
                        <br />
                        {d.date.split(' ')[1]}
                    </span>
                </div>
            ))}
        </div>
    );
}

export default function Today({ today, sales, week, best, stats, visitors, todo }: Props) {
    const { auth, store } = useSession();
    const hour = new Date().getHours();
    const greeting = hour < 12 ? 'Good morning' : hour < 18 ? 'Good afternoon' : 'Good evening';
    const [salesToday, ...longer] = sales;
    const nothing =
        !todo.payments &&
        !todo.toPack &&
        !todo.stores &&
        !todo.certificates &&
        !todo.endedCertificates &&
        !todo.lowStock;

    return (
        <>
            <Head title="Today" />
            <AdminTitle
                title={`${greeting}, ${auth.user?.name.split(' ')[0]}`}
                sub={`${today}.${nothing ? '' : ' Start with the list below, from top to bottom.'}`}
            />
            <div className="today-grid">
                <section className="card">
                    <h2>To do now</h2>
                    {nothing && (
                        <Note tone="ok" className="mt-4">
                            <b>Nothing is waiting for you</b>
                            <p>New orders, payments and stores show up here.</p>
                        </Note>
                    )}
                    <ul className="mt-2">
                        {todo.payments > 0 && (
                            <Task
                                icon={CreditCard}
                                title={`${plural(todo.payments, 'payment')} to check`}
                                text={
                                    'Did the money arrive? We pack these orders after you say yes.' +
                                    (todo.sent
                                        ? ` ${plural(todo.sent, 'store')} already told us the money is sent.`
                                        : '')
                                }
                                href="/admin/payments"
                                button="Check payments"
                            />
                        )}
                        {todo.toPack > 0 && (
                            <Task
                                icon={Package}
                                title={`${plural(todo.toPack, 'order')} to pack`}
                                text={`Paid and ready.${todo.oldestToPack ? ` The oldest one was paid ${todo.oldestToPack}.` : ''}`}
                                href="/admin/orders"
                                button="See orders to pack"
                            />
                        )}
                        {todo.stores > 0 && (
                            <Task
                                icon={Store}
                                title={`${plural(todo.stores, 'new store')} to approve`}
                                text={`They can’t see prices until you answer. We promise ${store.approvalSla}.${todo.oldestStore ? ` The oldest one applied ${todo.oldestStore}.` : ''}`}
                                href="/admin/applications"
                                button="Look at new stores"
                            />
                        )}
                        {todo.certificates > 0 && (
                            <Task
                                icon={FileText}
                                title={`${plural(todo.certificates, 'new certificate')} to check`}
                                text="A customer sent a new resale certificate. Until you accept it, the old one counts."
                                href="/admin/customers?status=review"
                                button="Check the certificates"
                                quiet
                            />
                        )}
                        {todo.endedCertificates > 0 && (
                            <Task
                                icon={FileText}
                                title={
                                    todo.endedCertificates === 1
                                        ? '1 certificate has ended'
                                        : `${todo.endedCertificates} certificates have ended`
                                }
                                text={
                                    todo.endedCertificates === 1 && todo.endedStore
                                        ? `${todo.endedStore.display_name} needs a new resale certificate to stay free of sales tax.`
                                        : 'These stores need a new resale certificate to stay free of sales tax.'
                                }
                                href={
                                    todo.endedCertificates === 1 && todo.endedStore
                                        ? `/admin/customers?selected=${todo.endedStore.id}`
                                        : '/admin/customers?status=expiring'
                                }
                                button={todo.endedCertificates === 1 ? 'Open the customer' : 'See the customers'}
                                quiet
                            />
                        )}
                        {todo.lowStock > 0 && (
                            <Task
                                icon={Box}
                                title={`${plural(todo.lowStock, 'product')} ${todo.lowStock === 1 ? 'is' : 'are'} almost sold out`}
                                text={
                                    todo.lowStockNames.join(', ') +
                                    (todo.lowStock > todo.lowStockNames.length
                                        ? ` and ${todo.lowStock - todo.lowStockNames.length} more.`
                                        : '.')
                                }
                                href="/admin/products?status=low"
                                button="Update the stock"
                                quiet
                            />
                        )}
                    </ul>
                </section>

                <section className="grid-4 two-on-phone" aria-label="Numbers of today">
                    <Kpi label="Sales today" value={salesToday.amount}>
                        <span className="text-sm text-mute">{plural(salesToday.orders, 'paid order')}</span>
                    </Kpi>
                    <Kpi label="Last 7 days" value={week.amount}>
                        <ChangeText percent={week.change} against="the week before" />
                    </Kpi>
                    <Kpi label="Waiting for payment" value={stats.waitingAmount}>
                        <span className="text-sm text-mute">{plural(stats.waitingCount, 'order')}</span>
                    </Kpi>
                    {visitors ? (
                        <Kpi label="People on the site today" value={visitors.total.toLocaleString('en-US')}>
                            <span className="text-sm text-mute">{visitors.buyers} signed in</span>
                        </Kpi>
                    ) : (
                        <Kpi label="New orders today" value={stats.ordersToday}>
                            <span className="text-sm text-mute">{stats.orderedToday}, paid or not</span>
                        </Kpi>
                    )}
                </section>

                <div className="master-detail">
                    <section className="card">
                        <h2>Sales in the last 7 days</h2>
                        <p className="text-mute">In dollars. {week.days[week.days.length - 1].date} is today.</p>
                        <div className="mt-4">
                            <WeekChart days={week.days} />
                        </div>
                    </section>
                    <section className="card">
                        <h2>Sold most this week</h2>
                        {best.length ? (
                            <ol className="stack mt-4 gap-3">
                                {best.map((b) => (
                                    <li key={b.name + b.amount}>
                                        <WithPhoto image={b.image} second={b.amount}>
                                            {b.name}
                                        </WithPhoto>
                                    </li>
                                ))}
                            </ol>
                        ) : (
                            <p className="mt-4 text-mute">No paid orders in the last 7 days.</p>
                        )}
                    </section>
                </div>

                <section className="card">
                    <h2>Sales by month and year</h2>
                    <p className="text-mute">
                        Only paid orders count. A Zelle payment or a check counts from the day you confirm it.
                    </p>
                    <div className="grid-3 one-on-phone mt-4">
                        {longer.map((s) => (
                            <Kpi key={s.label} label={s.label} value={s.amount}>
                                <span className="block text-sm text-mute">{plural(s.orders, 'paid order')}</span>
                                <ChangeText {...s.change} />
                            </Kpi>
                        ))}
                    </div>
                </section>
            </div>
        </>
    );
}
