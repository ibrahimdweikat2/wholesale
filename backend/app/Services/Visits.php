<?php

namespace App\Services;

use App\Enums\VisitorKind;
use App\Models\SiteVisit;
use App\Models\User;
use App\Support\BusinessCalendar;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\IpUtils;

/**
 * Counts the visitors of the site (docs/05 §9). Each one counts once a day: people with an account by their
 * account, whatever device they use, and guests by their IP address.
 */
final class Visits
{
    /** Search engines and monitors that run the app like a browser. "Cubot" is a phone. */
    private const ROBOTS = '/(?<!cu)bot|crawl|spider|slurp|headless/i';

    /** Called each time the React app loads the session: when the site is opened, and when somebody comes back to its tab. */
    public function record(Request $request): void
    {
        // Only the React app has a session here; scripts that call the API directly do not.
        if (! $request->hasSession() || preg_match(self::ROBOTS, (string) $request->userAgent()) === 1) {
            return;
        }

        /** @var User|null $user */
        $user = $request->user();
        $day = $this->day();
        $address = $this->address($request);

        // An address where somebody signed in today is not a new guest after they sign out.
        $seen = $user ? ['visitor' => 'user:'.$user->id] : ['ip_hash' => $address];
        if (SiteVisit::query()->where('visited_on', $day)->where($seen)->exists()) {
            return;
        }

        // Two requests at the same moment: the unique index keeps the first one.
        SiteVisit::query()->insertOrIgnore([
            'visited_on' => $day,
            'visitor' => $user ? 'user:'.$user->id : 'ip:'.$address,
            'ip_hash' => $address,
            'kind' => match (true) {
                $user === null => VisitorKind::Guest->value,
                $user->isStaff() => VisitorKind::Staff->value,
                default => VisitorKind::Buyer->value,
            },
        ]);
    }

    /** Whoever signs in was a guest at this address a moment ago: from now on only their account counts. */
    public function signedIn(Request $request): void
    {
        SiteVisit::query()->where('visited_on', $this->day())
            ->where('visitor', 'ip:'.$this->address($request))
            ->update(['kind' => VisitorKind::SignedIn]);
    }

    /** @return array{buyers: int, guests: int, total: int} */
    public function today(): array
    {
        $kinds = SiteVisit::query()->where('visited_on', $this->day())->toBase()->pluck('kind')->countBy();

        return $this->counts($kinds->get(VisitorKind::Buyer->value, 0), $kinds->get(VisitorKind::Guest->value, 0));
    }

    /** The first day with a visitor, or null before anybody came. */
    public function since(): ?string
    {
        return SiteVisit::query()->whereIn('kind', VisitorKind::counted())->toBase()->min('visited_on');
    }

    /**
     * The daily visitors added up per month, newest first: the current month and the ones before it, as far back as
     * there are visits.
     *
     * @return list<array{month: string, buyers: int, guests: int, total: int}>
     */
    public function months(int $limit = 12): array
    {
        $month = BusinessCalendar::local(now())->startOfMonth();
        $first = max($month->subMonths($limit - 1)->format('Y-m'), substr($this->since() ?? $month->toDateString(), 0, 7));

        $visits = [];
        $rows = SiteVisit::query()->whereIn('kind', VisitorKind::counted())->where('visited_on', '>=', $first.'-01')
            ->toBase()->selectRaw('substr(visited_on, 1, 7) as visit_month, kind, count(*) as visits')
            ->groupBy('visit_month', 'kind')->get();
        foreach ($rows as $row) {
            $visits[$row->visit_month][$row->kind] = (int) $row->visits;
        }

        $months = [];
        do {
            $key = $month->format('Y-m');
            $months[] = ['month' => $key, ...$this->counts($visits[$key][VisitorKind::Buyer->value] ?? 0, $visits[$key][VisitorKind::Guest->value] ?? 0)];
            $month = $month->subMonth();
        } while ($month->format('Y-m') >= $first);

        return $months;
    }

    /**
     * The daily visitors of some days in the time zone of the store, both days included.
     *
     * @return array{buyers: int, guests: int, total: int}
     */
    public function between(string $from, string $to): array
    {
        $kinds = SiteVisit::query()->whereBetween('visited_on', [$from, $to])->toBase()
            ->selectRaw('kind, count(*) as visits')->groupBy('kind')->pluck('visits', 'kind');

        return $this->counts((int) ($kinds[VisitorKind::Buyer->value] ?? 0), (int) ($kinds[VisitorKind::Guest->value] ?? 0));
    }

    /** @return array{buyers: int, guests: int, total: int} */
    private function counts(int $buyers, int $guests): array
    {
        return ['buyers' => $buyers, 'guests' => $guests, 'total' => $buyers + $guests];
    }

    private function day(): string
    {
        return BusinessCalendar::local(now())->toDateString();
    }

    /**
     * The address itself is never stored. With IPv6 a device changes the second half of its address
     * by itself, so only the first half (the connection) counts.
     */
    private function address(Request $request): string
    {
        return hash_hmac('sha256', IpUtils::anonymize((string) $request->ip(), 0, 8), (string) config('app.key'));
    }
}
