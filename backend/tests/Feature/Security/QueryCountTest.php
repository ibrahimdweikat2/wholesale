<?php

namespace Tests\Feature\Security;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Company;
use App\Models\Offer;
use App\Models\Order;
use App\Models\Product;
use App\Services\HomeContent;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Concerns\SeedsDemo;
use Tests\TestCase;

/** No N+1: a screen asks the database the same number of questions for 10 rows as for 40. */
class QueryCountTest extends TestCase
{
    use RefreshDatabase, SeedsDemo;

    private const SCREENS = [
        'buyer@lumiere.test' => [
            '/api/session', '/api/home', '/api/catalog', '/api/catalog?show=200', '/api/sales', '/api/brands', '/api/cart', '/api/checkout',
            '/api/products/{product}', '/api/account/orders', '/api/account/addresses', '/api/account/documents', '/api/account/team',
        ],
        'owner@lumiere.test' => [
            '/api/admin/overview', '/api/admin/counts', '/api/admin/orders?status=all', '/api/admin/orders?selected=LW-10482',
            '/api/admin/applications', '/api/admin/applications?tab=approved', '/api/admin/payments', '/api/admin/customers', '/api/admin/customers?selected={company}',
            '/api/admin/settings', '/api/admin/products', '/api/admin/products/{id}/edit', '/api/admin/categories', '/api/admin/brands',
            '/api/admin/offers', '/api/admin/top-bar', '/api/admin/home-page', '/api/admin/home-page/poster', '/api/admin/visitors',
        ],
    ];

    /** Some questions are only asked when there is something of a kind, for example a first cover. */
    private const SPARE = 2;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedEverything();
        app(HomeContent::class)->start(); // else the first look at Admin → Home page changes what the home page reads
        app()->forgetScopedInstances();
    }

    public function test_more_rows_do_not_mean_more_queries(): void
    {
        $few = $this->queries();
        $this->grow(3);
        $many = $this->queries();

        $worse = [];
        foreach ($few as $url => $queries) {
            if ($many[$url] > $queries + self::SPARE) {
                $worse[$url] = $queries.' became '.$many[$url];
            }
        }
        $this->assertSame([], $worse);
    }

    /** @return array<string, int> */
    private function queries(): array
    {
        $values = ['{product}' => Product::where('item_number', '321')->value('slug'), '{id}' => Product::value('id'), '{company}' => $this->user('buyer@lumiere.test')->company_id];
        $counts = [];
        foreach (self::SCREENS as $email => $urls) {
            $this->actingAs($this->user($email));
            foreach ($urls as $url) {
                $path = strtr($url, $values);
                $this->getJson($path)->assertOk(); // fills the caches
                app()->forgetScopedInstances();
                DB::flushQueryLog();
                DB::enableQueryLog();
                $this->getJson($path)->assertOk();
                $counts[$url] = count(DB::getQueryLog());
                DB::disableQueryLog();
                app()->forgetScopedInstances();
            }
        }

        return $counts;
    }

    private function grow(int $times): void
    {
        $companies = Company::with(['addresses', 'documents', 'applications', 'orders.lines.items', 'orders.payments'])->get();
        $products = Product::with(['variants', 'sellingUnits', 'media'])->get();
        $offers = Offer::with('targets')->get();
        $buyer = $this->user('buyer@lumiere.test');

        for ($n = 1; $n <= $times; $n++) {
            foreach ($companies as $company) {
                $copy = $this->copy($company, ['display_name' => $company->display_name.' '.$n]);
                foreach ([...$company->addresses, ...$company->documents, ...$company->applications] as $row) {
                    $this->copy($row, ['company_id' => $copy->id]);
                }
                $copy->users()->create(['name' => 'Copy', 'email' => Str::random(12).'@example.com', 'password' => 'x', 'role' => 'buyer', 'company_role' => 'owner']);
                foreach ($company->orders as $order) {
                    // Half of them for the buyer who looks at the screens.
                    $this->copyOrder($order, $copy->id);
                    $this->copyOrder($order, $buyer->company_id);
                }
            }
            foreach ($products as $product) {
                $brand = $this->copy(Brand::findOrFail($product->brand_id), ['slug' => Str::random(12), 'name' => 'Brand '.Str::random(5)]);
                $category = $this->copy(Category::findOrFail($product->category_id), ['slug' => Str::random(12), 'name' => 'Category '.Str::random(5)]);
                $copy = $this->copy($product, ['slug' => Str::random(12), 'item_number' => Str::random(12), 'brand_id' => $brand->id, 'category_id' => $category->id]);
                foreach ([...$product->variants, ...$product->sellingUnits, ...$product->media] as $row) {
                    $this->copy($row, ['product_id' => $copy->id]);
                }
            }
            foreach ($offers as $offer) {
                $copy = $this->copy($offer, ['name' => $offer->name.' '.$n]);
                foreach ($offer->targets as $target) {
                    $copy->targets()->create(['target_id' => $target->target_id]);
                }
            }
            foreach ($buyer->company->addresses()->take(1)->get() as $row) {
                $this->copy($row);
            }
            foreach ($buyer->company->documents()->take(1)->get() as $row) {
                $this->copy($row);
            }
            $buyer->company->users()->create(['name' => 'Colleague', 'email' => Str::random(12).'@example.com', 'password' => 'x', 'role' => 'buyer', 'company_role' => 'member']);
        }
    }

    private function copyOrder(Order $order, int $company): void
    {
        $copy = $this->copy($order, ['number' => 'XX-'.random_int(100000, 99999999), 'company_id' => $company]);
        foreach ($order->payments as $payment) {
            $this->copy($payment, ['order_id' => $copy->id]);
        }
        foreach ($order->lines as $line) {
            $newLine = $this->copy($line, ['order_id' => $copy->id]);
            foreach ($line->items as $item) {
                $this->copy($item, ['order_line_id' => $newLine->id]);
            }
        }
    }

    /**
     * @template T of Model
     *
     * @param  T  $row
     * @param  array<string, mixed>  $changes
     * @return T
     */
    private function copy(Model $row, array $changes = []): Model
    {
        $copy = $row->replicate();
        $copy->forceFill($changes)->save();

        return $copy;
    }
}
