<?php

namespace Tests\Feature;

use App\Models\{Category, Product, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\{MessageBag, ViewErrorBag};
use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

class FormUxTest extends TestCase
{
    use RefreshDatabase;

    public function test_new_product_requires_an_explicit_category_and_edit_keeps_the_saved_category(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $category = Category::factory()->create();
        $page = $this->get(route('products.create'))->assertOk()->assertSee('Válassz kategóriát…');
        $this->assertDoesNotMatchRegularExpression('/<option value="'. $category->getKey().'"\s+selected/', $page->getContent());
        $this->post(route('products.store'), ['product_name' => 'Új termék', 'sku' => 'EXPLICIT-CAT', 'price' => 10])
            ->assertSessionHasErrors('category_id');
        $this->assertDatabaseCount('products', 0);
        $product = Product::factory()->create(['category_id' => $category->getKey()]);
        $html = $this->get(route('products.edit', $product))->assertOk()->assertSee('Módosítások mentése')->getContent();
        $this->assertMatchesRegularExpression('/<option value="'.$category->getKey().'"\s+selected/', $html);
    }

    public function test_product_form_associates_all_errors_and_preserves_a_failed_draft_without_saving(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $category = Category::factory()->create();
        $this->from(route('products.create'))->post(route('products.store'), [
            'product_name' => 'Megőrzendő név', 'sku' => 'DRAFT-01', 'price' => -1,
            'category_id' => $category->getKey(), 'min_stock_override' => 0,
            'packaging' => ['name' => 'Doboz', 'pieces_per_package' => 100, 'gross_weight_kg' => '5.5'],
        ])->assertRedirect(route('products.create'))->assertSessionHasErrors('price');
        $this->get(route('products.create'))->assertOk()->assertSee('Megőrzendő név')
            ->assertSee('DRAFT-01')->assertSee('href="#product-price"', false)
            ->assertSee('id="product-price-error"', false)->assertSee('aria-describedby="product-price-error"', false)
            ->assertSee('value="5.5"', false)->assertDontSee('Termék sikeresen');
        $this->assertDatabaseCount('products', 0);
        $this->assertDatabaseCount('product_packagings', 0);
    }

    public function test_product_creation_keeps_decimal_prices_and_zero_distinct_from_an_absent_minimum(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $category = Category::factory()->create();
        foreach ([0, null] as $index => $minimum) {
            $this->post(route('products.store'), ['product_name' => 'Sikeres termék', 'sku' => 'SUCCESS-'.$index,
                'price' => '19.95', 'category_id' => $category->getKey(), 'min_stock_override' => $minimum])
                ->assertRedirect(route('products.index'))->assertSessionHasNoErrors();
            $product = Product::where('sku', 'SUCCESS-'.$index)->sole();
            $this->assertEquals('19.95', $product->price);
            $this->assertSame($minimum, $product->min_stock_override);
        }
    }

    public function test_feedback_links_errors_and_never_shows_stale_success_alongside_validation_errors(): void
    {
        session()->put('success', 'Korábbi sikerüzenet');
        $errors = (new ViewErrorBag)->put('default', new MessageBag(['name' => ['Hibás <név>']]));
        view()->share('errors', $errors);
        $html = Blade::render('<x-operation-feedback :fields="[\'name\' => \'record-name\']" />', compact('errors'));
        $this->assertStringContainsString('href="#record-name"', $html);
        $this->assertStringContainsString('Hibás &lt;név&gt;', $html);
        $this->assertStringNotContainsString('Korábbi sikerüzenet', $html);
        $html = Blade::render('<x-operation-feedback :except="[\'name\']" />', compact('errors'));
        $this->assertStringNotContainsString('Korábbi sikerüzenet', $html);
    }

    public function test_profile_uses_hungarian_labels_and_password_error_bag_without_repopulating_secrets(): void
    {
        $this->actingAs(User::factory()->create());
        $this->from(route('profile.edit'))->put(route('password.update'), [
            'current_password' => 'wrong-sensitive-value', 'password' => 'new-sensitive-value',
            'password_confirmation' => 'different-sensitive-value',
        ])->assertSessionHasErrorsIn('updatePassword', ['current_password', 'password']);
        $this->get(route('profile.password'))->assertOk()
            ->assertSee('aria-describedby="update-password-current_password-error"', false)
            ->assertSee('id="update-password-current_password-error"', false)
            ->assertDontSee('wrong-sensitive-value')->assertDontSee('new-sensitive-value')->assertDontSee('different-sensitive-value')
            ->assertDontSee('A jelszót módosítottuk.');
        $this->get(route('profile.edit'))->assertOk()->assertSee('Profiladatok')->assertSee('Profil mentése')
            ->assertDontSee('update_password_current_password');
    }
}
