<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\ImportBatch;
use App\Models\TradeRecord;
use App\Models\TradeRecordVersion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AccessTest extends TestCase
{
    use RefreshDatabase;

    protected bool $dropViews = true;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed();
    }

    private function user(string $role): User
    {
        return User::where('role', $role)->orderBy('id')->firstOrFail();
    }

    /** Alamat dipanggil langsung, tanpa lewat menu: inilah pembatasan di sisi backend. */
    #[DataProvider('routes')]
    public function test_each_role_can_only_reach_its_own_pages(string $method, string $uri, array $allowed): void
    {
        $uri = strtr($uri, ['{record}' => TradeRecord::min('id'), '{version}' => TradeRecordVersion::query()->pending()->value('id')]);

        $this->call($method, $uri)->assertRedirect(route('login'));

        foreach (UserRole::cases() as $role) {
            $status = $this->actingAs($this->user($role->value))->call($method, $uri)->status();

            in_array($role->value, $allowed, true)
                ? $this->assertNotSame(403, $status, "{$role->value} seharusnya boleh {$method} {$uri}")
                : $this->assertSame(403, $status, "{$role->value} seharusnya ditolak {$method} {$uri}");
        }
    }

    public static function routes(): array
    {
        return [
            ['GET', '/data', ['operator', 'verifikator', 'viewer']],
            ['GET', '/data/{record}', ['operator', 'verifikator']],
            ['GET', '/data/tambah', ['operator']],
            ['POST', '/data', ['operator']],
            ['GET', '/data/{record}/revisi', ['operator']],
            ['POST', '/data/{record}/revisi', ['operator']],
            ['GET', '/upload', ['operator']],
            ['POST', '/upload', ['operator']],
            ['GET', '/verifikasi', ['verifikator']],
            ['GET', '/verifikasi/{version}', ['verifikator']],
            ['POST', '/verifikasi/setujui', ['verifikator']],
            ['POST', '/verifikasi/tolak', ['verifikator']],
        ];
    }

    public function test_menu_only_shows_what_the_role_may_do(): void
    {
        $this->actingAs($this->user('operator'))->get('/data')->assertSee('Tambah data')->assertSee('Riwayat');
        $this->actingAs($this->user('verifikator'))->get('/data')->assertDontSee('Tambah data')->assertDontSee('Upload')->assertSee('Riwayat');
        $this->actingAs($this->user('viewer'))->get('/data')->assertDontSee('Tambah data')->assertDontSee('Upload')->assertDontSee('Riwayat');
    }

    public function test_viewer_never_sees_unpublished_values(): void
    {
        // 880.000 adalah revisi yang masih pending (ID 8 di soal).
        $this->actingAs($this->user('operator'))->get('/data')->assertSee('US$880.000');

        $viewer = $this->actingAs($this->user('viewer'));
        $viewer->get('/data')->assertSee('US$850.000')->assertDontSee('880.000')->assertDontSee('menunggu');
        $viewer->get('/data?status=pending')->assertDontSee('880.000');

        TradeRecord::query()->update(['published_version_id' => null]);
        $viewer->get('/data')->assertSee('Tidak ada data yang cocok')->assertDontSee('Tiongkok');
    }

    public function test_error_pages_are_in_indonesian(): void
    {
        $this->actingAs($this->user('viewer'));
        $this->get('/upload')->assertForbidden()->assertSee('Anda tidak punya akses');
        $this->get('/tidak-ada')->assertNotFound()->assertSee('Halaman tidak ditemukan');
    }

    public function test_login_and_logout(): void
    {
        $user = User::factory()->create(['password' => 'rahasia-uji']);

        $this->post('/login', ['email' => $user->email, 'password' => 'salah'])->assertSessionHasErrors(['email' => 'Email atau password salah.']);
        $this->assertGuest();

        $this->post('/login', ['email' => $user->email, 'password' => 'rahasia-uji'])->assertRedirect('/');
        $this->get('/')->assertOk()->assertSee('Dashboard');
        $this->assertAuthenticatedAs($user);

        $this->post('/logout')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_demo_login_works_only_when_enabled(): void
    {
        $this->get('/login')->assertDontSee('akun demo');
        $this->post('/login/demo', ['role' => 'verifikator'])->assertNotFound();
        $this->assertGuest();

        config(['trade.demo_login' => true]);
        $this->get('/login')->assertSee('akun demo');
        $this->post('/login/demo', ['role' => 'admin'])->assertSessionHasErrors('role');
        $this->assertGuest();
        foreach (UserRole::cases() as $role) {
            $this->post('/login/demo', ['role' => $role->value])->assertRedirect('/');
            $this->assertSame($role, auth()->user()->role);
            $this->post('/logout');
        }
    }

    public function test_demo_login_never_opens_a_real_account(): void
    {
        config(['trade.demo_login' => true]);
        User::query()->update(['is_active' => false]);
        User::factory()->role(UserRole::Verifikator)->create(['email' => 'pegawai@instansi.go.id']);

        $this->get('/login')->assertDontSee('akun demo');
        $this->post('/login/demo', ['role' => 'verifikator'])->assertNotFound();
        $this->post('/login/demo', ['role' => 'viewer'])->assertNotFound();
        $this->assertGuest();
    }

    public function test_repeated_failed_logins_are_throttled(): void
    {
        $user = User::factory()->create(['password' => 'rahasia-uji']);
        foreach (range(1, 5) as $_) {
            $this->post('/login', ['email' => $user->email, 'password' => 'salah']);
        }

        $this->post('/login', ['email' => $user->email, 'password' => 'rahasia-uji'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_deactivated_account_cannot_log_in_and_is_logged_out(): void
    {
        $user = User::factory()->create(['password' => 'rahasia-uji']);
        $this->actingAs($user)->get('/data')->assertOk();

        $user->forceFill(['is_active' => false])->save();
        $this->get('/data')->assertRedirect('/login');
        $this->assertGuest();
        $this->post('/login', ['email' => $user->email, 'password' => 'rahasia-uji'])->assertSessionHasErrors('email');
    }

    public function test_operator_cannot_open_another_operators_upload(): void
    {
        [$owner, $other] = User::where('role', 'operator')->orderBy('id')->get();
        $batch = ImportBatch::create(['user_id' => $owner->id, 'filename' => 'x.csv', 'file_hash' => str_repeat('a', 64)]);

        $this->actingAs($other);
        $this->get("/upload/{$batch->id}")->assertNotFound();
        $this->post("/upload/{$batch->id}/kirim")->assertNotFound();
        $this->delete("/upload/{$batch->id}")->assertNotFound();
        $this->actingAs($owner)->get("/upload/{$batch->id}")->assertOk();
    }
}
