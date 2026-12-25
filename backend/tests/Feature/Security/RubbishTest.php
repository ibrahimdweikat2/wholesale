<?php

namespace Tests\Feature\Security;

use App\Enums\DozenMode;
use App\Models\AccountApplication;
use App\Models\BusinessDocument;
use App\Models\Order;
use App\Models\Product;
use App\Models\TeamInvitation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Route as RouteItem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionClass;
use Tests\Concerns\SeedsDemo;
use Tests\TestCase;

/**
 * The browser checks forms for the comfort of people; only the server counts. Every address that writes gets values
 * that no form of ours sends, and must refuse them itself: no error 500, and nothing half written.
 */
class RubbishTest extends TestCase
{
    use RefreshDatabase, SeedsDemo;

    /** @return iterable<string, array{mixed}> */
    public static function rubbish(): iterable
    {
        yield 'nothing' => [null];
        yield 'a list' => [['x' => ['y' => 'z']]];
        yield 'a long text' => [str_repeat('ك', 600)];
        yield 'more than a text column can hold' => [str_repeat('ك', 33000)];
        yield 'a very big number' => [99999999999999999];
        yield 'a number below zero' => [-5];
        yield 'code' => ["'; DROP TABLE users; --<script>alert(1)</script>"];
        yield 'broken characters' => ["\0\x01"];
        yield 'true' => [true];
    }

    #[DataProvider('rubbish')]
    public function test_every_form_survives(mixed $value): void
    {
        $this->seedEverything();
        $users = User::count();
        $orders = Order::count();
        $token = TeamInvitation::issue(['email' => 'new@example.com', 'name' => 'New', 'role' => 'admin']);
        $ids = [
            '{order}' => Order::where('company_id', $this->user('buyer@lumiere.test')->company_id)->value('number'),
            '{line}' => $this->user('buyer@lumiere.test')->cart->lines()->value('id'),
            '{application}' => AccountApplication::value('id'), '{token}' => $token, '{part}' => 'database', '{backup}' => '2026-01-01-000000',
        ];
        $body = is_string($value) && strlen($value) > 60000 ? [] : $this->everyField($value);
        $tried = 0;
        $broken = [];

        foreach (Route::getRoutes()->getRoutes() as $route) {
            /** @var RouteItem $route */
            $method = $route->methods()[0];
            // Making a backup needs the programs of the server, and signing out ends the test.
            if ($method === 'GET' || ! str_starts_with($route->uri(), 'api/') || in_array($route->uri(), ['api/admin/backups', 'api/auth/logout'], true)) {
                continue;
            }
            $uri = '/'.preg_replace('/\{[^}]+\}/', '1', strtr($route->uri(), $ids));
            // Each address starts from the same data.
            DB::beginTransaction();
            app('auth')->forgetGuards();
            app()->forgetScopedInstances();
            $email = str_starts_with($route->uri(), 'api/admin') ? 'owner@lumiere.test' : (preg_match('#^api/(auth/(login|forgot|reset)|apply|invitations)#', $route->uri()) ? null : 'buyer@lumiere.test');
            if ($email) {
                $this->actingAs($this->user($email));
            }
            // The longest text goes to the fields of the page itself: 250 fields of 66 KB would take minutes.
            $own = is_string($value) && strlen($value) > 60000 ? $this->everyField($value, [(string) $route->getControllerClass()]) : $body;
            foreach ([$own, []] as $sent) {
                $answer = $this->json($method, $uri, $sent, options: JSON_UNESCAPED_UNICODE);
                if ($answer->getStatusCode() >= 500) {
                    $broken[] = $method.' '.$route->uri().': '.mb_substr((string) $answer->getContent(), 0, 250);
                }
            }
            $tried++;
            DB::rollBack();
        }

        $this->assertSame([], $broken);
        $this->assertGreaterThan(55, $tried);
        $this->assertSame([$users, $orders], [User::count(), Order::count()]);
    }

    /**
     * Every field name that our code reads, all with the same value, also inside lists.
     *
     * @param  list<string>  $classes  only the fields of these controllers; none = of all
     * @return array<string, mixed>
     */
    private function everyField(mixed $value, array $classes = []): array
    {
        $files = array_map(fn (string $class) => (string) (new ReflectionClass($class))->getFileName(), $classes);
        foreach ($classes === [] ? ['Http/Controllers', 'Actions', 'Services'] : ['Actions'] as $folder) {
            $files = [...$files, ...array_map(fn ($file) => $file->getPathname(), File::allFiles(app_path($folder)))];
        }
        $body = [];
        foreach ($files as $file) {
            preg_match_all("/'([a-z_A-Z]+(?:\.(?:\*|[a-z_A-Z]+))*)' => (?:\[|\\$)/", (string) file_get_contents($file), $found);
            foreach ($found[1] as $name) {
                data_set($body, str_replace('*', '0', $name), $value, false);
            }
        }

        return $body;
    }

    /** One field at a time is wrong and the rest is right, so the wrong one gets as far as it can. */
    public function test_a_product_with_one_wrong_field_is_refused(): void
    {
        $this->seedEverything();
        $this->actingAs($this->user('owner@lumiere.test'));
        // A product that is sold in more ways than by the dozen has all fields.
        $product = Product::whereHas('category', fn ($q) => $q->where('dozen_mode', DozenMode::Off))->whereHas('variants', fn ($q) => $q->where('name', '!=', 'Default'))->firstOrFail();
        $page = $this->getJson("/api/admin/products/{$product->id}/edit")->assertOk()->json();
        $good = [
            ...collect($page['product'])->only(['name', 'item_number', 'brand_id', 'category_id', 'description', 'base_unit', 'status', 'ground_only', 'ships_free', 'show_new', 'low_stock_threshold', 'variant_label', 'specs', 'packaging'])->all(),
            'units' => $page['units'],
            'variants' => array_map(fn (array $v) => $v + ['stock_was' => $v['stock']], $page['product']['variants']),
            'media_order' => array_column($page['product']['media'], 'id'),
        ];
        $good['units'][0]['enabled'] = true;
        $good['units'][0]['price'] = '24.50';
        $this->putJson("/api/admin/products/{$product->id}", $good)->assertSuccessful();

        foreach ([
            'name' => [null, ['x'], str_repeat('a', 5000)], 'item_number' => [['x'], str_repeat('9', 500)], 'category_id' => [999999, 'x', -1],
            'brand_id' => [999999, 'x'], 'low_stock_threshold' => [-1, 99999999999, 'x'],
            'units.0.price' => ['-5', '1e9', '99999999999', '12.345', ['x']], 'units.0.base_qty' => [0, 99999999999, 'x'],
            'units.0.order_step' => [0, 99999999999], 'units.0.min_qty' => [0, 99999999999], 'units.0.type' => ['pallet', null],
            'variants.0.stock' => [-1, 99999999999, 'x'], 'variants.0.name' => [str_repeat('a', 5000), ['x']], 'status' => ['deleted', ['x']],
        ] as $field => $values) {
            foreach ($values as $value) {
                $bad = $good;
                data_set($bad, $field, $value);
                $this->assertSame(422, $this->putJson("/api/admin/products/{$product->id}", $bad)->getStatusCode(), $field.' = '.mb_substr((string) json_encode($value), 0, 40));
            }
        }
    }

    public function test_an_offer_with_one_wrong_field_is_refused(): void
    {
        $this->seedEverything();
        $this->actingAs($this->user('owner@lumiere.test'));
        $good = [
            'name' => 'Autumn', 'badge' => null, 'type' => 'percent', 'value' => 10, 'min_qty' => null, 'target_type' => 'products', 'target_ids' => [Product::value('id')],
            'unit_scope' => 'any', 'starts_at' => now()->toDateString(), 'ends_at' => now()->addWeek()->toDateString(), 'show_on_sales' => true,
        ];
        $this->postJson('/api/admin/offers', $good)->assertSuccessful()->assertJsonMissingPath('errors');

        foreach ([
            'name' => [null, ['x'], str_repeat('a', 5000)], 'type' => ['free', null], 'value' => [-1, 101, 1e12, 'x', ['x']], 'min_qty' => [0, 99999999999, 'x'],
            'target_type' => ['users', ['x']], 'target_ids' => [[], 'x', [999999], [['x']], [Product::value('id'), 999999]], 'unit_scope' => ['x', ['x']],
            'starts_at' => [99999999999999999, ['x'], 'tomorrow', '2026-13-45'], 'ends_at' => [99999999999999999, ['x'], now()->subYear()->toDateString()],
        ] as $field => $values) {
            foreach ($values as $value) {
                $this->assertSame(422, $this->postJson('/api/admin/offers', [...$good, $field => $value])->getStatusCode(), $field.' = '.mb_substr((string) json_encode($value), 0, 40));
            }
        }
    }

    public function test_only_real_pictures_and_pdfs_are_stored(): void
    {
        $this->seedEverything();
        $this->actingAs($this->user('buyer@lumiere.test'));
        $before = BusinessDocument::count();
        $php = '<?php echo 1;';
        // Real files: the fake ones of Laravel report the type that their name promises.
        $upload = function (string $name, string $content): UploadedFile {
            $path = (string) tempnam(sys_get_temp_dir(), 'up');
            file_put_contents($path, $content);

            return new UploadedFile($path, $name, 'application/pdf', null, true);
        };
        foreach ([
            'code with the name of a pdf' => $upload('certificate.pdf', $php),
            'code with two endings' => $upload('certificate.pdf.php', $php),
            'a web page with the name of a pdf' => $upload('certificate.pdf', '<html><script>alert(1)</script></html>'),
            'a drawing with code' => $upload('certificate.png', '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"/>'),
            'a file that is too big' => UploadedFile::fake()->create('certificate.pdf', 30000, 'application/pdf'),
            'a text instead of a file' => 'certificate.pdf',
        ] as $what => $file) {
            $answer = $this->post('/api/account/documents', ['certificate' => $file, 'expires_at' => now()->addYear()->toDateString()], ['Accept' => 'application/json']);
            $this->assertSame(422, $answer->getStatusCode(), $what);
            $this->assertArrayHasKey('certificate', $answer->json('errors'), $what);
        }
        $this->assertSame($before, BusinessDocument::count());
    }
}
