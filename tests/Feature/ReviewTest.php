<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\ActivityLog;
use App\Models\ImportBatch;
use App\Models\TradeRecordVersion;
use App\Models\User;
use App\Support\Usd;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ReviewTest extends TestCase
{
    use RefreshDatabase;

    protected bool $dropViews = true;

    private User $verifikator;

    /** Revisi ID 8 di soal: ekspor 1511 ke China 2024, 850.000 menjadi 880.000. */
    private TradeRecordVersion $revision;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed();
        $this->verifikator = User::where('role', 'verifikator')->first();
        $this->revision = TradeRecordVersion::query()->pending()->sole();
        $this->actingAs($this->verifikator);
    }

    /** @return list<int> Tiga data baru yang menunggu, dikirim operator lewat upload. */
    private function uploadThree(): array
    {
        $this->actingAs(User::where('role', 'operator')->first());
        $csv = "Reporter,Partner,HS Code,Tahun,Jenis,Nilai (USD),Sumber\n";
        foreach ([2021, 2022, 2023] as $year) {
            $csv .= "Indonesia,Japan,1511,{$year},Export,1000,Trade Map\n";
        }
        $this->post('/upload', ['file' => UploadedFile::fake()->createWithContent('tiga.csv', $csv)]);
        $batch = ImportBatch::latest('id')->first();
        $this->post("/upload/{$batch->id}/kirim");
        $this->actingAs($this->verifikator);

        return TradeRecordVersion::where('import_batch_id', $batch->id)->pluck('id')->all();
    }

    private function published(): int
    {
        return DB::table('published_trades')->count();
    }

    public function test_verifikator_reaches_the_queue_from_the_dashboard(): void
    {
        $this->post('/logout');
        $this->get('/')->assertRedirect('/login');
        $user = User::factory()->role(UserRole::Verifikator)->create(['password' => 'rahasia-uji']);

        $this->post('/login', ['email' => $user->email, 'password' => 'rahasia-uji'])->assertRedirect('/');
        $this->get('/')->assertOk()->assertSee('Periksa 1 usulan');
        $this->get('/verifikasi')->assertSee('1<span class="sr-only"> menunggu</span>', false)->assertSee('US$850.000')->assertSee('US$880.000')->assertSee('+3,5%');
    }

    public function test_detail_shows_old_value_and_comparisons(): void
    {
        $this->get("/verifikasi/{$this->revision->id}")
            ->assertSee('Periksa revisi')->assertSee('US$850.000')->assertSee('US$880.000')
            ->assertSee('US$870.000')->assertSee('UN Comtrade')   // sumber lain, tahun sama
            ->assertSee('US$650.000');                           // sumber sama, tahun sebelumnya
    }

    public function test_approval_publishes_immediately(): void
    {
        $this->post('/verifikasi/setujui', ['ids' => [$this->revision->id]])
            ->assertRedirect('/verifikasi')->assertSessionHas('success', '1 data disetujui dan langsung terbit.');

        $this->assertSame('880000.00', $this->revision->record->fresh()->publishedVersion->value_usd);
        $this->assertDatabaseHas('activity_logs', ['action' => 'version.approved', 'user_id' => $this->verifikator->id, 'subject_id' => $this->revision->id]);
        $this->actingAs(User::where('role', 'viewer')->first())->get('/data')->assertSee('US$880.000')->assertDontSee('US$850.000');
    }

    public function test_rejection_needs_a_reason_and_reaches_the_operator(): void
    {
        foreach ([[], ['reason' => '   ']] as $input) {
            $this->post('/verifikasi/tolak', ['ids' => [$this->revision->id], ...$input])
                ->assertSessionHasErrors(['reason' => 'Alasan penolakan wajib diisi.']);
        }
        $this->assertSame('pending', $this->revision->fresh()->status->value);

        $this->post('/verifikasi/tolak', ['ids' => [$this->revision->id], 'reason' => 'Tidak sesuai sumber'])->assertSessionHas('success', '1 data ditolak.');
        $this->assertSame('850000.00', $this->revision->record->fresh()->publishedVersion->value_usd);

        // Operator melihat alasannya, memperbaiki, lalu verifikator melihat riwayat penolakannya.
        $record = $this->revision->record->fresh();
        $this->actingAs(User::where('role', 'operator')->first());
        $this->get("/data/{$record->id}")->assertSee('Tidak sesuai sumber');
        $this->post("/data/{$record->id}/revisi", ['value' => '860000', 'note' => 'Diperbaiki', 'base_version_id' => $record->published_version_id])->assertSessionHas('success');
        $this->actingAs($this->verifikator)->get('/verifikasi/'.TradeRecordVersion::query()->pending()->value('id'))
            ->assertSee('Diperbaiki')->assertSee('Pernah ditolak')->assertSee('Tidak sesuai sumber');
    }

    public function test_many_can_be_decided_at_once(): void
    {
        $ids = $this->uploadThree();
        $before = $this->published();

        $this->post('/verifikasi/setujui', ['ids' => array_slice($ids, 0, 2)])->assertSessionHas('success', '2 data disetujui dan langsung terbit.');
        $this->post('/verifikasi/tolak', ['ids' => [$ids[2]], 'reason' => 'Salah tahun']);

        $this->assertSame($before + 2, $this->published());
        $this->assertSame(2, ActivityLog::where('action', 'version.approved')->whereIn('subject_id', $ids)->count());
    }

    public function test_already_reviewed_data_is_skipped_without_blocking_the_rest(): void
    {
        $ids = $this->uploadThree();
        $this->post('/verifikasi/tolak', ['ids' => [$ids[0]], 'reason' => 'Salah']);

        // Verifikator lain masih melihat halaman lama dan menyetujui ketiganya.
        $this->actingAs(User::factory()->role(UserRole::Verifikator)->create());
        $this->post('/verifikasi/setujui', ['ids' => $ids])
            ->assertSessionHas('success', '2 data disetujui dan langsung terbit.')
            ->assertSessionHas('warning', '1 data dilewati. Data ini sudah diperiksa.');

        $this->assertSame('rejected', TradeRecordVersion::find($ids[0])->status->value);
        $this->get("/verifikasi/{$ids[0]}")->assertRedirect()->assertSessionHas('warning', "Usulan ini sudah diperiksa oleh {$this->verifikator->name}.");
    }

    public function test_reviewer_cannot_decide_their_own_submission(): void
    {
        // Operator yang kemudian dipindah menjadi verifikator.
        $owner = $this->revision->submitter;
        $owner->forceFill(['role' => 'verifikator'])->save();

        $this->actingAs($owner)->post('/verifikasi/setujui', ['ids' => [$this->revision->id]])
            ->assertSessionMissing('success')
            ->assertSessionHas('warning', '1 data dilewati. Anda tidak dapat memeriksa data yang Anda ajukan sendiri.');
        $this->assertSame('pending', $this->revision->fresh()->status->value);
    }

    public function test_selection_is_validated(): void
    {
        $this->post('/verifikasi/setujui')->assertSessionHasErrors(['ids' => 'Pilih minimal satu data.']);
        $this->post('/verifikasi/setujui', ['ids' => 'semua'])->assertSessionHasErrors('ids');
        $this->post('/verifikasi/setujui', ['ids' => [999999]])->assertSessionHasErrors('ids.0');
        $this->post('/verifikasi/setujui', ['ids' => range(1, 101)])->assertSessionHasErrors('ids');
        $this->assertSame('pending', $this->revision->fresh()->status->value);
    }

    public function test_queue_filters_survive_a_decision(): void
    {
        $ids = $this->uploadThree();
        $batch = ImportBatch::max('id');
        $total = fn (string $query) => $this->get("/verifikasi?{$query}")->assertOk()->viewData('versions')->total();

        $this->assertSame([4, 3, 1, 3, 4], [$total(''), $total('usulan=baru'), $total('usulan=revisi'), $total("file={$batch}"), $total('usulan=x&file[]=1')]);
        $this->post("/verifikasi/setujui?file={$batch}", ['ids' => [$ids[0]]])->assertRedirect("/verifikasi?file={$batch}");
    }

    public function test_percent_change(): void
    {
        $this->assertSame(['+3,5%', '-50,0%', '+99.900,0%', null, null], [
            Usd::percentChange('850000.00', '880000.00'), Usd::percentChange('2', '1'), Usd::percentChange('1', '1000'),
            Usd::percentChange(null, '1'), Usd::percentChange('0.00', '1'),
        ]);
    }
}
