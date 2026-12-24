import type { StoreInfo } from '@/types';

const PAY = { card: 'card', zelle: 'Zelle', check: 'check' } as const;

/** ["a", "b", "c"] → "a, b or c" */
export function anyOf(words: string[]): string {
    return words.length < 2 ? (words[0] ?? '') : `${words.slice(0, -1).join(', ')} or ${words[words.length - 1]}`;
}

/** "card, Zelle or check": the ways of paying that are switched on. */
export const payWords = (store: StoreInfo): string => anyOf(store.payBy.map((way) => PAY[way]));

export const upper = (text: string): string => text.charAt(0).toUpperCase() + text.slice(1);

export const telHref = (phone: string): string => `tel:${phone.replace(/[^\d+]/g, '')}`;
