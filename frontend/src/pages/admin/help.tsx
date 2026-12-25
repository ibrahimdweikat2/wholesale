import type { ReactNode } from 'react';
import { Head } from '@/components/head';
import { AdminTitle, HowTo } from '@/components/lw/admin';
import { Link } from '@/components/link';

const go = (href: string, name: string) => (
    <Link href={href} className="font-bold text-link underline">
        {name}
    </Link>
);

const STEPS: [string, ReactNode[]][] = [
    [
        'Confirm a Zelle payment',
        [
            <>Open {go('/admin/payments', 'Payments')}.</>,
            'Look in the bank for the same amount and the order number in the memo.',
            <>
                Press <b>The money arrived</b>.
            </>,
        ],
    ],
    [
        'Send an order',
        [
            <>
                Open {go('/admin/orders', 'Orders')} and press <b>Start packing</b>.
            </>,
            'Tick each product while you put it in the box.',
            <>
                Type the tracking number and press <b>Mark as sent and email the store</b>.
            </>,
        ],
    ],
    [
        'Approve a new store',
        [
            <>
                Open {go('/admin/applications', 'New stores')} and press <b>Check</b>.
            </>,
            'Make sure the store is real.',
            <>
                Press <b>Approve this store</b>.
            </>,
        ],
    ],
    [
        'Add a product',
        [
            <>
                Open {go('/admin/products', 'Products')} and press <b>Add a product</b>.
            </>,
            'Fill in the name, photos, price and how many you have.',
            <>
                Press <b>Put it in the store</b>.
            </>,
        ],
    ],
    [
        'Change a price',
        [
            <>Open {go('/admin/products', 'Products')} and find the product.</>,
            <>
                Press <b>Change</b> and type the new price in part 3.
            </>,
            <>
                Press <b>Save</b>. Orders already placed keep the old price.
            </>,
        ],
    ],
    [
        'Start a sale',
        [
            <>
                Open {go('/admin/offers', 'Offers')} and press <b>Make an offer</b>.
            </>,
            'Choose the products, the discount and the dates.',
            <>
                Press <b>Start this offer</b>.
            </>,
        ],
    ],
    [
        'Change the big pictures of the home page',
        [
            <>Open {go('/admin/home-page', 'Home page')}.</>,
            'Move the posters and pictures with the arrows, switch one off, or add one. The picture of all products is under them.',
            <>
                Press <b>Save and show in the store</b>.
            </>,
        ],
    ],
    [
        'Stop a store from ordering',
        [
            <>Open {go('/admin/customers', 'Customers')} and choose the store.</>,
            <>
                Press <b>Stop orders</b>. It still sees its old orders.
            </>,
        ],
    ],
    [
        'Give money back',
        [
            'Card: open the payment in Stripe and refund it there. The store gets it in 5 to 10 days.',
            'If you give back all of it before the boxes left, the order cancels itself. We email the store, and you can sell the products again.',
            'Zelle or check: send the money yourself from your bank. Then open the order and cancel it, and write to the store that the money is coming.',
        ],
    ],
];

/** Short steps for every job in the back office. Super admin only. */
export default function AdminHelp() {
    return (
        <>
            <Head title="How do I…?" />
            <AdminTitle title="How do I…?" sub="Short steps for the things you do most." />
            <div className="flow-2 align-top">
                {STEPS.map(([title, steps], i) => (
                    <HowTo key={title} title={title} steps={steps} open={i < 2} />
                ))}
            </div>
        </>
    );
}
