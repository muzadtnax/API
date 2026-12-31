<?php

namespace Tests\Feature\Api;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class DomainDataApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.env' => 'local']);
        $this->createDomainTables();
    }

    public function test_wali_can_read_their_data_with_an_authenticated_session(): void
    {
        [$user, $guardianId, $studentId, $balanceId] = $this->createDomainRecords();

        $this->actingAs($user, 'sanctum')
            ->getJson('/api/wali-santri')
            ->assertOk()
            ->assertJsonPath('data.0.nama_wali', 'Guardian Name')
            ->assertJsonPath('data.0.email', $user->email);

        $this->actingAs($user, 'sanctum')
            ->getJson("/api/wali-santri/{$guardianId}")
            ->assertOk()
            ->assertJsonPath('data.id', $guardianId)
            ->assertJsonPath('data.nama_pengguna', $user->name);

        $this->actingAs($user, 'sanctum')
            ->getJson('/api/saldo')
            ->assertOk()
            ->assertJsonPath('data.0.saldo_aktif', 125000)
            ->assertJsonPath('data.0.nama_santri', 'Student Name');

        $this->actingAs($user, 'sanctum')
            ->getJson("/api/saldo/{$balanceId}/details")
            ->assertOk()
            ->assertJsonPath('data.0.keterangan', 'Initial deposit');

        $this->actingAs($user, 'sanctum')
            ->getJson('/api/transaksi')
            ->assertOk()
            ->assertJsonPath('data.0.kode_transaksi', 'TRX-001')
            ->assertJsonPath('data.0.nama_santri', 'Student Name');

        $this->actingAs($user, 'sanctum')
            ->getJson('/api/request-penarikan')
            ->assertOk()
            ->assertJsonPath('data.0.nama_jenis', 'School expenses')
            ->assertJsonPath('data.0.nama_wali', 'Guardian Name');
    }

    public function test_domain_endpoints_support_pagination_and_validate_parameters(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        User::factory()->count(3)->create();

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/auth/users?per_page=2&page=2')
            ->assertOk()
            ->assertJsonPath('pagination.current_page', 2)
            ->assertJsonPath('pagination.per_page', 2)
            ->assertJsonPath('pagination.total', 4)
            ->assertJsonCount(2, 'data')
            ->assertJsonMissingPath('data.0.password');

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/transaksi?per_page=101')
            ->assertUnprocessable();
    }

    public function test_domain_endpoints_require_login_and_role(): void
    {
        $this->getJson('/api/wali-santri')->assertUnauthorized();

        $user = User::factory()->create(['role' => 'user']);

        $this->actingAs($user, 'sanctum')
            ->getJson('/api/wali-santri')
            ->assertForbidden();
    }

    public function test_admin_can_create_and_deactivate_santri_with_a_zero_balance(): void
    {
        [, $guardianId] = $this->createDomainRecords();
        $admin = User::factory()->create(['role' => 'admin']);

        $santriList = $this->actingAs($admin, 'sanctum')
            ->getJson('/api/santri')
            ->assertOk();
        $this->assertEquals(0, (float) $santriList->json('data.0.limit_jajan'));

        $created = $this->actingAs($admin, 'sanctum')
            ->postJson('/api/santri', [
                'wali_santri_id' => $guardianId,
                'nis' => 'NIS-002',
                'nama_santri' => 'New Student',
                'kelas' => '8A',
                'kamar' => 'B-02',
                'limit_jajan' => '35000.50',
            ])
            ->assertCreated()
            ->assertJsonPath('data.nama_santri', 'New Student');

        $santriId = $created->json('data.id');
        $this->assertEquals(35000.50, (float) $created->json('data.limit_jajan'));
        $this->assertEquals(
            0,
            (float) DB::table('saldo')->where('santri_id', $santriId)->value('saldo_aktif')
        );

        $this->actingAs($admin, 'sanctum')
            ->deleteJson("/api/santri/{$santriId}")
            ->assertOk()
            ->assertJsonPath('data.status', 'nonaktif');

        $this->assertDatabaseHas('santri', ['id' => $santriId, 'status' => 'nonaktif']);
        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/santri')
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }

    public function test_admin_can_edit_and_reactivate_santri(): void
    {
        [, $guardianId, $studentId] = $this->createDomainRecords();
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin, 'sanctum')
            ->putJson("/api/santri/{$studentId}", [
                'wali_santri_id' => $guardianId,
                'nis' => 'NIS-001',
                'nama_santri' => 'Updated Student',
                'kelas' => '8B',
                'kamar' => 'C-03',
                'limit_jajan' => '45000.50',
            ])
            ->assertOk()
            ->assertJsonPath('data.nama_santri', 'Updated Student')
            ->assertJsonPath('data.limit_jajan', 45000.5);

        $this->actingAs($admin, 'sanctum')
            ->patchJson("/api/santri/{$studentId}/status", ['status' => 'nonaktif'])
            ->assertOk()
            ->assertJsonPath('data.status', 'nonaktif');

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/santri?status=semua')
            ->assertOk()
            ->assertJsonPath('data.0.status', 'nonaktif');

        $this->actingAs($admin, 'sanctum')
            ->patchJson("/api/santri/{$studentId}/status", ['status' => 'aktif'])
            ->assertOk()
            ->assertJsonPath('data.status', 'aktif');
    }

    public function test_admin_manual_deposit_and_withdrawal_update_balance_and_ledger(): void
    {
        [, , $studentId, $balanceId] = $this->createDomainRecords();
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/transaksi/manual', [
                'santri_id' => $studentId,
                'arah' => 'masuk',
                'nominal' => '10000.25',
                'metode' => 'tunai',
                'tanggal' => '2026-12-30',
            ])
            ->assertCreated()
            ->assertJsonPath('data.jenis', 'top_up')
            ->assertJsonPath('data.status', 'berhasil');

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/transaksi/manual', [
                'santri_id' => $studentId,
                'arah' => 'keluar',
                'nominal' => '25000.10',
                'metode' => 'transfer',
                'tanggal' => '2026-12-30',
            ])
            ->assertCreated()
            ->assertJsonPath('data.jenis', 'penarikan');

        $this->assertEquals(
            110000.15,
            (float) DB::table('saldo')->where('id', $balanceId)->value('saldo_aktif')
        );
        $this->assertDatabaseHas('detail_saldo', [
            'saldo_id' => $balanceId,
            'jenis' => 'masuk',
            'nominal' => '10000.25',
            'saldo_sebelum' => '125000.00',
            'saldo_sesudah' => '135000.25',
        ]);
        $this->assertDatabaseHas('detail_saldo', [
            'saldo_id' => $balanceId,
            'jenis' => 'keluar',
            'nominal' => '25000.10',
            'saldo_sebelum' => '135000.25',
            'saldo_sesudah' => '110000.15',
        ]);
        $this->assertDatabaseHas('transaksi', [
            'santri_id' => $studentId,
            'sumber' => 'admin',
            'metode' => 'transfer',
            'jenis' => 'penarikan',
            'status' => 'berhasil',
        ]);
    }

    public function test_manual_withdrawal_rejects_insufficient_balance_without_writing_records(): void
    {
        [, , $studentId, $balanceId] = $this->createDomainRecords();
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/transaksi/manual', [
                'santri_id' => $studentId,
                'arah' => 'keluar',
                'nominal' => '125000.01',
                'metode' => 'tunai',
                'tanggal' => '2026-12-30',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('nominal');

        $this->assertEquals(
            125000,
            (float) DB::table('saldo')->where('id', $balanceId)->value('saldo_aktif')
        );
        $this->assertDatabaseCount('transaksi', 1);
        $this->assertDatabaseCount('detail_saldo', 1);
    }

    public function test_admin_can_edit_and_cancel_manual_transaction_without_erasing_ledger(): void
    {
        [, , $studentId, $balanceId] = $this->createDomainRecords();
        $admin = User::factory()->create(['role' => 'admin']);
        $created = $this->actingAs($admin, 'sanctum')
            ->postJson('/api/transaksi/manual', [
                'santri_id' => $studentId,
                'arah' => 'masuk',
                'nominal' => '10000.00',
                'metode' => 'tunai',
                'tanggal' => '2026-12-30',
            ])
            ->assertCreated();
        $transactionId = $created->json('data.id');

        $this->actingAs($admin, 'sanctum')
            ->putJson("/api/transaksi/manual/{$transactionId}", [
                'arah' => 'masuk',
                'nominal' => '20000.50',
                'metode' => 'transfer',
                'tanggal' => '2026-12-31',
            ])
            ->assertOk()
            ->assertJsonPath('data.nominal', '20000.50')
            ->assertJsonPath('data.metode', 'transfer');

        $this->assertEquals(
            145000.50,
            (float) DB::table('saldo')->where('id', $balanceId)->value('saldo_aktif')
        );
        $this->assertDatabaseCount('detail_saldo', 4);

        $this->actingAs($admin, 'sanctum')
            ->deleteJson("/api/transaksi/manual/{$transactionId}")
            ->assertOk()
            ->assertJsonPath('data.status', 'dibatalkan');

        $this->assertEquals(
            125000,
            (float) DB::table('saldo')->where('id', $balanceId)->value('saldo_aktif')
        );
        $this->assertDatabaseHas('transaksi', [
            'id' => $transactionId,
            'status' => 'dibatalkan',
            'nominal' => '20000.50',
        ]);
        $this->assertDatabaseCount('detail_saldo', 5);

        $this->actingAs($admin, 'sanctum')
            ->deleteJson("/api/transaksi/manual/{$transactionId}")
            ->assertUnprocessable();

        $this->actingAs($admin, 'sanctum')
            ->deleteJson('/api/transaksi/manual/1')
            ->assertNotFound();
    }

    public function test_manual_transaction_cancellation_preserves_balance_when_funds_were_spent(): void
    {
        [, , $studentId, $balanceId] = $this->createDomainRecords();
        $admin = User::factory()->create(['role' => 'admin']);

        $deposit = $this->actingAs($admin, 'sanctum')
            ->postJson('/api/transaksi/manual', [
                'santri_id' => $studentId,
                'arah' => 'masuk',
                'nominal' => '10000',
                'metode' => 'tunai',
                'tanggal' => '2026-12-30',
            ])
            ->assertCreated();
        $depositId = $deposit->json('data.id');

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/transaksi/manual', [
                'santri_id' => $studentId,
                'arah' => 'keluar',
                'nominal' => '130000',
                'metode' => 'tunai',
                'tanggal' => '2026-12-30',
            ])
            ->assertCreated();

        $this->actingAs($admin, 'sanctum')
            ->deleteJson("/api/transaksi/manual/{$depositId}")
            ->assertUnprocessable()
            ->assertJsonValidationErrors('nominal');

        $this->assertEquals(
            5000,
            (float) DB::table('saldo')->where('id', $balanceId)->value('saldo_aktif')
        );
        $this->assertDatabaseHas('transaksi', [
            'id' => $depositId,
            'status' => 'berhasil',
        ]);
        $this->assertDatabaseCount('detail_saldo', 3);
    }

    public function test_admin_can_rename_withdrawal_type_without_changing_its_status(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $typeId = DB::table('jenis_penarikan')->insertGetId([
            'nama_jenis' => 'School expenses',
            'status' => 'aktif',
        ]);

        $this->actingAs($admin, 'sanctum')
            ->putJson("/api/jenis-penarikan/{$typeId}", [
                'nama_jenis' => 'Education expenses',
                'deskripsi' => 'Updated description',
            ])
            ->assertOk()
            ->assertJsonPath('data.nama_jenis', 'Education expenses')
            ->assertJsonPath('data.status', 'aktif');

        $this->assertDatabaseHas('jenis_penarikan', [
            'id' => $typeId,
            'nama_jenis' => 'Education expenses',
            'deskripsi' => 'Updated description',
        ]);
    }

    public function test_admin_can_decide_withdrawal_request_atomically(): void
    {
        [, , $studentId, $balanceId] = $this->createDomainRecords();
        $requestId = DB::table('request_penarikan')->value('id');
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/request-penarikan/{$requestId}/decision", [
                'decision' => 'approve',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'berhasil');

        $this->assertEquals(
            100000,
            (float) DB::table('saldo')->where('id', $balanceId)->value('saldo_aktif')
        );
        $this->assertDatabaseHas('request_penarikan', [
            'id' => $requestId,
            'status' => 'berhasil',
        ]);
        $this->assertDatabaseHas('transaksi', [
            'santri_id' => $studentId,
            'jenis' => 'penarikan',
            'sumber' => 'admin',
            'nominal' => '25000.00',
            'status' => 'berhasil',
        ]);
    }

    public function test_admin_can_create_and_toggle_withdrawal_types(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $created = $this->actingAs($admin, 'sanctum')
            ->postJson('/api/jenis-penarikan', ['nama_jenis' => 'Medical'])
            ->assertCreated()
            ->assertJsonPath('data.status', 'aktif');

        $typeId = $created->json('data.id');

        $this->actingAs($admin, 'sanctum')
            ->patchJson("/api/jenis-penarikan/{$typeId}/status", ['status' => 'nonaktif'])
            ->assertOk()
            ->assertJsonPath('data.status', 'nonaktif');

        $this->actingAs($admin, 'sanctum')
            ->patchJson("/api/jenis-penarikan/{$typeId}/status", ['status' => 'aktif'])
            ->assertOk()
            ->assertJsonPath('data.status', 'aktif');
    }

    public function test_wali_cannot_read_another_guardians_records(): void
    {
        [$owner, $guardianId, , $balanceId] = $this->createDomainRecords();
        $otherUser = User::factory()->create(['role' => 'wali']);
        $otherGuardianId = DB::table('wali_santri')->insertGetId([
            'user_id' => $otherUser->id,
            'nama_wali' => 'Other Guardian',
            'no_hp' => '08111111111',
            'status' => 'aktif',
        ]);
        $otherStudentId = DB::table('santri')->insertGetId([
            'wali_santri_id' => $otherGuardianId,
            'nis' => 'NIS-OTHER',
            'nama_santri' => 'Other Student',
            'status' => 'aktif',
        ]);
        $otherBalanceId = DB::table('saldo')->insertGetId([
            'santri_id' => $otherStudentId,
            'saldo_aktif' => 999,
        ]);
        DB::table('detail_saldo')->insert([
            'saldo_id' => $otherBalanceId,
            'jenis' => 'masuk',
            'nominal' => 999,
            'saldo_sebelum' => 0,
            'saldo_sesudah' => 999,
            'keterangan' => 'Other guardian balance',
        ]);
        DB::table('transaksi')->insert([
            'santri_id' => $otherStudentId,
            'user_id' => $otherUser->id,
            'kode_transaksi' => 'TRX-OTHER',
            'jenis' => 'top_up',
            'sumber' => 'wali',
            'nominal' => 999,
            'status' => 'berhasil',
        ]);
        $withdrawalTypeId = DB::table('jenis_penarikan')->value('id');
        DB::table('request_penarikan')->insert([
            'santri_id' => $otherStudentId,
            'wali_santri_id' => $otherGuardianId,
            'jenis_penarikan_id' => $withdrawalTypeId,
            'nominal' => 100,
            'status' => 'pending',
        ]);

        $this->actingAs($owner, 'sanctum')
            ->getJson('/api/wali-santri')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonMissing(['nama_wali' => 'Other Guardian']);

        $this->actingAs($otherUser, 'sanctum')
            ->getJson("/api/wali-santri/{$guardianId}")
            ->assertNotFound();

        $this->actingAs($owner, 'sanctum')
            ->getJson('/api/saldo')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonMissing(['nama_santri' => 'Other Student']);

        $this->actingAs($owner, 'sanctum')
            ->getJson("/api/saldo/{$otherBalanceId}/details")
            ->assertNotFound();

        $this->actingAs($owner, 'sanctum')
            ->getJson('/api/transaksi')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonMissing(['kode_transaksi' => 'TRX-OTHER']);

        $this->actingAs($owner, 'sanctum')
            ->getJson('/api/request-penarikan')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonMissing(['nama_wali' => 'Other Guardian']);

        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/saldo')
            ->assertOk()
            ->assertJsonCount(2, 'data');

        $this->assertDatabaseHas('detail_saldo', ['saldo_id' => $balanceId]);
        $this->assertNotSame($guardianId, $otherGuardianId);
    }

    public function test_api_login_issues_and_revokes_a_bearer_token(): void
    {
        $user = User::factory()->create([
            'email' => 'wali@example.test',
            'password' => 'safe-password',
            'role' => 'wali',
        ]);

        $login = $this->postJson('/api/auth/login', [
            'email' => $user->email,
            'password' => 'safe-password',
        ]);

        $login
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.user.role', 'wali')
            ->assertJsonPath('data.token_type', 'Bearer')
            ->assertJsonMissingPath('data.user.password');

        $token = $login->json('data.token');

        $this->withToken($token)
            ->getJson('/api/auth/me')
            ->assertOk()
            ->assertJsonPath('data.email', $user->email);

        $this->withToken($token)
            ->postJson('/api/auth/logout')
            ->assertOk();

        $this->assertDatabaseCount('personal_access_tokens', 0);
        $this->app['auth']->forgetGuards();

        $this->withToken($token)
            ->getJson('/api/auth/me')
            ->assertUnauthorized();
    }

    public function test_api_login_rejects_bad_credentials(): void
    {
        $user = User::factory()->create(['role' => 'wali']);

        $this->postJson('/api/auth/login', [
            'email' => $user->email,
            'password' => 'incorrect',
        ])->assertUnprocessable();
    }

    public function test_api_login_limits_repeated_attempts(): void
    {
        $user = User::factory()->create(['role' => 'wali']);

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson('/api/auth/login', [
                'email' => $user->email,
                'password' => 'incorrect',
            ])->assertUnprocessable();
        }

        $this->postJson('/api/auth/login', [
            'email' => $user->email,
            'password' => 'incorrect',
        ])->assertTooManyRequests();
    }

    public function test_api_allows_configured_frontend_origins(): void
    {
        $this->withHeaders([
            'Origin' => 'http://localhost:5173',
            'Access-Control-Request-Method' => 'POST',
            'Access-Control-Request-Headers' => 'content-type,authorization',
        ])->options('/api/auth/login')
            ->assertNoContent()
            ->assertHeader('Access-Control-Allow-Origin', 'http://localhost:5173');
    }

    private function createDomainRecords(): array
    {
        $user = User::factory()->create(['name' => 'Guardian User', 'role' => 'wali']);

        $guardianId = DB::table('wali_santri')->insertGetId([
            'user_id' => $user->id,
            'nama_wali' => 'Guardian Name',
            'no_hp' => '08123456789',
            'alamat' => 'Guardian address',
            'nama_bank' => 'Example Bank',
            'no_rekening' => '1234567890',
            'atas_nama_rekening' => 'Guardian Name',
            'status' => 'aktif',
        ]);

        $studentId = DB::table('santri')->insertGetId([
            'wali_santri_id' => $guardianId,
            'nis' => 'NIS-001',
            'nama_santri' => 'Student Name',
            'kelas' => '7A',
            'kamar' => 'A-01',
            'limit_jajan' => 0,
            'status' => 'aktif',
        ]);

        $balanceId = DB::table('saldo')->insertGetId([
            'santri_id' => $studentId,
            'saldo_aktif' => 125000,
        ]);

        DB::table('detail_saldo')->insert([
            'saldo_id' => $balanceId,
            'jenis' => 'masuk',
            'nominal' => 125000,
            'saldo_sebelum' => 0,
            'saldo_sesudah' => 125000,
            'keterangan' => 'Initial deposit',
        ]);

        $withdrawalTypeId = DB::table('jenis_penarikan')->insertGetId([
            'nama_jenis' => 'School expenses',
            'status' => 'aktif',
        ]);

        DB::table('transaksi')->insert([
            'santri_id' => $studentId,
            'user_id' => $user->id,
            'kode_transaksi' => 'TRX-001',
            'jenis' => 'top_up',
            'sumber' => 'wali',
            'nominal' => 125000,
            'metode' => 'qris',
            'status' => 'berhasil',
        ]);

        DB::table('request_penarikan')->insert([
            'santri_id' => $studentId,
            'wali_santri_id' => $guardianId,
            'jenis_penarikan_id' => $withdrawalTypeId,
            'nominal' => 25000,
            'deskripsi' => 'School supplies',
            'status' => 'pending',
        ]);

        return [$user, $guardianId, $studentId, $balanceId];
    }

    private function createDomainTables(): void
    {
        Schema::create('wali_santri', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('nama_wali');
            $table->string('no_hp');
            $table->text('alamat')->nullable();
            $table->string('nama_bank')->nullable();
            $table->string('no_rekening')->nullable();
            $table->string('atas_nama_rekening')->nullable();
            $table->string('status');
            $table->timestamps();
        });

        Schema::create('santri', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('wali_santri_id');
            $table->string('nis');
            $table->string('nama_santri');
            $table->string('kelas')->nullable();
            $table->string('kamar')->nullable();
            $table->decimal('limit_jajan', 15, 2)->default(0);
            $table->string('status');
            $table->timestamps();
            $table->unique('nis');
        });

        Schema::create('saldo', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('santri_id');
            $table->decimal('saldo_aktif', 15, 2);
            $table->timestamp('terakhir_update')->nullable();
            $table->timestamps();
        });

        Schema::create('detail_saldo', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('saldo_id');
            $table->string('jenis');
            $table->decimal('nominal', 15, 2);
            $table->decimal('saldo_sebelum', 15, 2);
            $table->decimal('saldo_sesudah', 15, 2);
            $table->string('keterangan')->nullable();
            $table->timestamps();
        });

        Schema::create('jenis_penarikan', function (Blueprint $table) {
            $table->id();
            $table->string('nama_jenis');
            $table->text('deskripsi')->nullable();
            $table->string('status');
            $table->timestamps();
        });

        Schema::create('payment_gateway', function (Blueprint $table) {
            $table->id();
            $table->string('nama_gateway');
            $table->string('reference_id');
            $table->string('payment_method')->nullable();
            $table->decimal('nominal', 15, 2);
            $table->string('status');
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
        });

        Schema::create('transaksi', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('santri_id');
            $table->unsignedBigInteger('user_id')->nullable();
            $table->unsignedBigInteger('payment_gateway_id')->nullable();
            $table->string('kode_transaksi');
            $table->string('jenis');
            $table->string('sumber');
            $table->decimal('nominal', 15, 2);
            $table->string('metode', 100)->nullable();
            $table->string('status');
            $table->string('keterangan')->nullable();
            $table->string('bukti_transfer')->nullable();
            $table->timestamps();
        });

        Schema::create('request_penarikan', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('santri_id');
            $table->unsignedBigInteger('wali_santri_id');
            $table->unsignedBigInteger('jenis_penarikan_id');
            $table->decimal('nominal', 15, 2);
            $table->text('deskripsi')->nullable();
            $table->string('status');
            $table->text('catatan_admin')->nullable();
            $table->timestamp('diproses_at')->nullable();
            $table->timestamps();
        });
    }
}
