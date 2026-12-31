<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class DatabasePageTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_view_data_from_any_application_table(): void
    {
        Schema::create('inventory_records', function (Blueprint $table) {
            $table->id();
            $table->string('item_name');
            $table->string('api_token')->nullable();
            $table->string('accessKey')->nullable();
        });

        DB::table('inventory_records')->insert([
            'item_name' => 'Fresh stock',
            'api_token' => 'do-not-display-this-token',
            'accessKey' => 'do-not-display-this-key',
        ]);

        $admin = User::factory()->create();
        $admin->role = 'admin';
        $admin->save();

        $this->actingAs($admin)
            ->get('/admin/database?table=inventory_records')
            ->assertOk()
            ->assertSee('Data Database')
            ->assertSee('inventory_records')
            ->assertSee('Fresh stock')
            ->assertDontSee('api_token')
            ->assertDontSee('do-not-display-this-token')
            ->assertDontSee('accessKey')
            ->assertDontSee('do-not-display-this-key');
    }

    public function test_database_page_requires_login(): void
    {
        $this->get('/admin/database')->assertRedirect('/login');
    }

    public function test_dashboard_shows_a_link_to_the_database_api(): void
    {
        $user = User::factory()->create(['role' => 'admin']);

        $this->actingAs($user)
            ->get('/dashboard')
            ->assertOk()
            ->assertSee('Data Database')
            ->assertSee('database-table')
            ->assertSee('id="database-api-link"', false)
            ->assertSee('Mengambil data dari database...')
            ->assertSee('/admin/database/data?table=users');
    }

    public function test_non_admin_cannot_view_database_page(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get('/admin/database')
            ->assertForbidden();
    }

    public function test_admin_can_fetch_database_table_data_as_json(): void
    {
        config(['app.env' => 'local']);
        $user = User::factory()->create(['name' => 'Database User', 'role' => 'admin']);

        $this->actingAs($user, 'sanctum')
            ->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->getJson('/api/admin/database?table=users')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.table', 'users')
            ->assertJsonFragment(['name' => 'Database User'])
            ->assertJsonMissingPath('data.rows.0.password')
            ->assertJsonMissingPath('data.rows.0.remember_token');
    }

    public function test_admin_can_fetch_database_data_using_the_web_session_from_the_dashboard(): void
    {
        config(['app.env' => 'local']);
        $user = User::factory()->create(['name' => 'Database User', 'role' => 'admin']);

        $this->actingAs($user, 'web')
            ->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->getJson('/admin/database/data?table=users')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.table', 'users')
            ->assertJsonFragment(['name' => 'Database User']);
    }

    public function test_non_admin_cannot_fetch_database_data_using_the_web_session(): void
    {
        config(['app.env' => 'local']);
        $user = User::factory()->create(['role' => 'wali']);

        $this->actingAs($user, 'web')
            ->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->getJson('/admin/database/data?table=users')
            ->assertForbidden();
    }

    public function test_database_api_requires_admin_authentication(): void
    {
        config(['app.env' => 'local']);

        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->getJson('/api/admin/database?table=users')
            ->assertUnauthorized();
    }

    public function test_database_api_rejects_requests_from_outside_localhost(): void
    {
        config(['app.env' => 'local']);
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin, 'sanctum')
            ->withServerVariables(['REMOTE_ADDR' => '192.0.2.10'])
            ->getJson('/api/admin/database?table=users')
            ->assertForbidden();
    }

    public function test_database_api_rejects_an_unknown_table(): void
    {
        config(['app.env' => 'local']);
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin, 'sanctum')
            ->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->getJson('/api/admin/database?table=nonexistent_table')
            ->assertNotFound()
            ->assertJsonPath('success', false);
    }

    public function test_non_admin_cannot_fetch_database_table_data(): void
    {
        config(['app.env' => 'local']);
        $wali = User::factory()->create(['role' => 'wali']);

        $this->actingAs($wali, 'sanctum')
            ->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->getJson('/api/admin/database?table=users')
            ->assertForbidden();
    }
}
