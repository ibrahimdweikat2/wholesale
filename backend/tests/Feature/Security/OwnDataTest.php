<?php

namespace Tests\Feature\Security;

use App\Models\Address;
use App\Models\BusinessDocument;
use App\Models\Cart;
use App\Models\CartLine;
use App\Models\Company;
use App\Models\Order;
use App\Models\OrderEvent;
use App\Models\Payment;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\SeedsDemo;
use Tests\TestCase;

/** The lock below the pages: a query that forgets to ask whose row it is still finds only the rows of the own store. */
class OwnDataTest extends TestCase
{
    use RefreshDatabase, SeedsDemo;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedEverything();
        $source = CartLine::firstOrFail();
        $this->user('glow@lumiere.test')->cart()->firstOrCreate([], ['company_id' => $this->user('glow@lumiere.test')->company_id])
            ->lines()->create(['product_id' => $source->product_id, 'selling_unit_id' => $source->selling_unit_id, 'quantity' => 12]);
    }

    public function test_a_buyer_finds_only_rows_of_their_own_store(): void
    {
        $buyer = $this->user('buyer@lumiere.test');
        $own = $buyer->company_id;
        $orders = Order::where('company_id', $own)->pluck('id');
        $expected = [
            Order::class => $orders->count(),
            Address::class => Address::where('company_id', $own)->count(),
            BusinessDocument::class => BusinessDocument::where('company_id', $own)->count(),
            Company::class => 1,
            Payment::class => Payment::whereIn('order_id', $orders)->count(),
            OrderEvent::class => OrderEvent::whereIn('order_id', $orders)->count(),
            Cart::class => Cart::where('company_id', $own)->count(),
            CartLine::class => CartLine::whereIn('cart_id', Cart::where('company_id', $own)->pluck('id'))->count(),
        ];
        $all = collect($expected)->map(fn ($n, string $model) => $model::count());

        $this->actingAs($buyer);
        foreach ($expected as $model => $count) {
            $this->assertGreaterThan($count, $all[$model], "$model: the trial data has rows of other stores");
            $this->assertSame($count, $model::count(), $model);
        }

        $this->actingAs($this->user('admin@lumiere.test'));
        $this->assertSame($all->all(), collect($expected)->map(fn ($n, string $model) => $model::count())->all(), 'our own team sees everything');
    }

    public function test_a_buyer_cannot_change_or_add_a_row_of_another_store(): void
    {
        $other = $this->user('glow@lumiere.test');
        $address = $other->company->addresses()->firstOrFail();
        $line = $address->line1;
        $this->actingAs($this->user('buyer@lumiere.test'));

        $this->assertSame(0, Address::whereKey($address->id)->update(['line1' => 'Mine now']));
        $this->assertSame(0, Address::whereKey($address->id)->delete());
        foreach ([fn () => $address->update(['line1' => 'Mine now']), fn () => $address->replicate()->save()] as $try) {
            try {
                $try();
                $this->fail('saved');
            } catch (AuthorizationException) {
                $this->assertSame($line, Address::withoutGlobalScopes()->find($address->id)->line1);
            }
        }
    }
}
