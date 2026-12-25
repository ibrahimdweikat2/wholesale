import { Mail, Phone } from 'lucide-react';
import type { ReactNode } from 'react';
import { Head } from '@/components/head';
import { Link } from '@/components/link';
import { useContact } from '@/components/lw/contact';
import { CertificateHelp, EinHelp, MinimumHelp, useStoreFacts } from '@/components/lw/explain';
import { Crumbs, Help, HowSteps, Pack } from '@/components/lw/kit';
import { useSession } from '@/hooks/use-session';
import { plural, shortMoney } from '@/lib/money';
import { telHref } from '@/lib/store-text';

const To = ({ href, children }: { href: string; children: ReactNode }) => (
    <Link href={href} className="font-bold text-link underline">
        {children}
    </Link>
);

/** How everything works, in short steps. Only what this store offers: ways of paying that are off are not here. */
export default function HelpPage() {
    const { store } = useSession();
    const { sla } = useStoreFacts();
    const { words, phone, email } = useContact();
    const pays = (way: 'card' | 'zelle' | 'check') => store.payBy.includes(way);

    return (
        <div className="page-wrap pb-[52px]">
            <Head title="Help" />
            <Crumbs items={[{ label: 'Home', href: '/' }, { label: 'Help' }]} />
            <h1 className="mt-4">How can we help?</h1>
            <div className={words ? 'split mt-6' : 'mt-6'}>
                <div className="grid-2 one-on-phone gap-8!">
                    <Topic title="Opening an account">
                        <Help title="How do I open an account?" open white>
                            <HowSteps
                                steps={[
                                    <>
                                        Press <To href="/apply">Open an account</To> at the top of the page.
                                    </>,
                                    'Fill in your store name, EIN, address and email.',
                                    `Wait for our email. It comes within ${sla}.`,
                                    'Sign in. Now you see all the prices.',
                                ]}
                            />
                        </Help>
                        <EinHelp white />
                        <CertificateHelp white />
                    </Topic>

                    <Topic title="Ordering">
                        <Help title="How do I order?" open white>
                            <HowSteps
                                steps={[
                                    'Find a product and open it.',
                                    'Choose how many. For products with colors, set a number for each color.',
                                    <>
                                        Press <b>Add to my cart</b>.
                                    </>,
                                    <>
                                        {store.minimum > 0 &&
                                            `When your cart reaches ${shortMoney(store.minimum)}, press `}
                                        {!store.minimum && 'Open your cart and press '}
                                        <b>Go to checkout</b>.
                                    </>,
                                ]}
                            />
                        </Help>
                        <Help title="What does “dozen” or “carton” mean?" white>
                            <div className="row top gap-7">
                                <div>
                                    <Pack kind="dozen" />
                                    <p className="mt-2">
                                        <b>1 dozen</b>
                                        <br />
                                        12 pieces
                                    </p>
                                </div>
                                <div>
                                    <Pack kind="single" />
                                    <p className="mt-2">
                                        <b>1 piece</b>
                                        <br />1 bottle or kit
                                    </p>
                                </div>
                                <div>
                                    <Pack kind="carton" />
                                    <p className="mt-2">
                                        <b>1 carton</b>
                                        <br />
                                        The closed box from the factory
                                    </p>
                                </div>
                            </div>
                            <p className="mt-4">
                                Some products come in boxes of another number, for example <b>a box of 24</b>. You see
                                the number next to the price.
                            </p>
                        </Help>
                        <MinimumHelp white />
                        <Help title="How do I order the same things again?" white>
                            <p>
                                Open <To href="/account/orders">My orders</To> and press <b>Add these to my cart</b>{' '}
                                next to the old order. You get the prices of today. If a product is sold out, we tell
                                you.
                            </p>
                        </Help>
                    </Topic>

                    <Topic title="Paying">
                        {pays('zelle') && (
                            <Help title="How do I pay with Zelle?" open white>
                                <HowSteps
                                    steps={[
                                        'Place the order and choose Zelle.',
                                        'Send the money from your bank app to the address on the page.',
                                        'Write your order number in the memo.',
                                        <>
                                            Open the order and press <b>I sent the money</b>.
                                        </>,
                                    ]}
                                />
                                {store.holdDays > 0 && (
                                    <p>We hold your products for {plural(store.holdDays, 'business day')}.</p>
                                )}
                            </Help>
                        )}
                        {pays('check') && (
                            <Help title="How do I pay by check?" white open={!pays('zelle')}>
                                <HowSteps
                                    steps={[
                                        'Choose Check at checkout. The page says who to write it to.',
                                        'Take a clear photo of the front.',
                                        'Add the photo at checkout. You do not mail the check.',
                                        'We ship when the check clears, usually after 3 to 5 business days.',
                                    ]}
                                />
                            </Help>
                        )}
                        {pays('card') && (
                            <Help title="Is it safe to pay by card?" white>
                                <p>Yes. Stripe handles card payments. We never see or keep your card number.</p>
                            </Help>
                        )}
                        <Help title="Do I pay sales tax?" white>
                            <p>
                                Not with a current resale certificate on file. Without one we add the sales tax of the
                                state we ship to, and you see it before you place the order.
                            </p>
                        </Help>
                    </Topic>

                    <Topic title="Delivery">
                        <Help title="What does shipping cost?" open white>
                            <p>
                                Ground shipping is {shortMoney(store.groundCents)} and takes 3 to 5 business days.
                                Express is {shortMoney(store.expressCents)} and takes 1 to 2 business days.
                            </p>
                            {store.freeShipping > 0 && (
                                <p>Ground shipping is free on orders of {shortMoney(store.freeShipping)} or more.</p>
                            )}
                            {store.pickup && <p>You can also pick up your order at our warehouse for free.</p>}
                            <p>Perfume travels by road, so express is not available for it.</p>
                        </Help>
                        <Help title="Where is my order?" white>
                            <p>
                                Open <To href="/account/orders">My orders</To> and choose the order. When it leaves our
                                warehouse, the tracking number is there and in your email.
                            </p>
                        </Help>
                        <Help title="Something is missing or broken. What do I do?" white>
                            <p>
                                {words ? <>You can {words}. Send</> : 'Answer the email of your order with'} your order
                                number and a photo. Tell us within 14 days.
                            </p>
                        </Help>
                    </Topic>
                </div>
                {words && (
                    <aside className="card tinted stack">
                        <h2 className="text-[1.3125rem]">Talk to a person</h2>
                        {phone && (
                            <p className="row nowrap gap-2">
                                <Phone size={22} aria-hidden />
                                <a href={telHref(phone)} className="font-bold text-link underline">
                                    {phone}
                                </a>
                            </p>
                        )}
                        {email && (
                            <p className="row nowrap gap-2">
                                <Mail size={22} aria-hidden />
                                <a
                                    href={`mailto:${email}`}
                                    className="min-w-0 font-bold break-words text-link underline"
                                >
                                    {email}
                                </a>
                            </p>
                        )}
                        <p className="text-mute">Have your order number ready if you have one. It starts with AW.</p>
                    </aside>
                )}
            </div>
        </div>
    );
}

const Topic = ({ title, children }: { title: string; children: ReactNode }) => (
    <section>
        <h2>{title}</h2>
        <div className="stack mt-4 gap-3">{children}</div>
    </section>
);
