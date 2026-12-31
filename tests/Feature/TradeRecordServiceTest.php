<?php

namespace Tests\Feature;

use App\Enums\SubmissionResult;
use App\Enums\TradeFlow;
use App\Enums\UserRole;
use App\Exceptions\TradeRuleException;
use App\Models\ActivityLog;
use App\Models\Country;
use App\Models\Product;
use App\Models\Source;
use App\Models\TradeRecord;
use App\Models\User;
use App\Services\TradeKey;
use App\Services\TradeRecordService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TradeRecordServiceTest extends TestCase
{
    use RefreshDatabase;

    protected bool $dropViews = true;

    private TradeRecordService $service;

    private User $operator;

    private User $otherOperator;

    private User $verifikator;

    private TradeKey $key;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = app(TradeRecordService::class);
        $this->operator = User::factory()->role(UserRole::Operator)->create();
        $this->otherOperator = User::factory()->role(UserRole::Operator)->create();
        $this->verifikator = User::factory()->role(UserRole::Verifikator)->create();
        $this->key = $this->makeKey('TM');
    }

    private function makeKey(string $source): TradeKey
    {
        return new TradeKey(
            Country::firstOrCreate(['name' => 'Indonesia'], ['iso3' => 'IDN'])->id,
            Country::firstOrCreate(['name' => 'China'], ['iso3' => 'CHN'])->id,
            Product::firstOrCreate(['hs_code' => '1511'], ['name' => 'Palm oil'])->id,
            2024,
            TradeFlow::Export,
            Source::firstOrCreate(['code' => $source], ['name' => $source, 'data_group' => 'test'])->id,
        );
    }

    private function publish(string $value = '850000')
    {
        return $this->service->approve($this->service->submit($this->key, $value, $this->operator)->version, $this->verifikator);
    }

    private function publishedTotal(): string
    {
        return (string) DB::table('published_trades')->sum('value_usd');
    }

    public function test_new_data_is_hidden_until_approved(): void
    {
        $submission = $this->service->submit($this->key, '850000', $this->operator);

        $this->assertSame(SubmissionResult::New, $submission->result);
        $this->assertSame(0, DB::table('published_trades')->count());

        $this->service->approve($submission->version, $this->verifikator);

        $this->assertSame('850000.00', $this->publishedTotal());
    }

    public function test_resending_the_same_data_does_not_change_the_total(): void
    {
        $this->publish();

        $this->assertSame(SubmissionResult::Duplicate, $this->service->submit($this->key, '850000.00', $this->otherOperator)->result);
        $this->assertSame('850000.00', $this->publishedTotal());
        $this->assertDatabaseCount('trade_record_versions', 1);
    }

    public function test_other_source_is_not_a_duplicate(): void
    {
        $this->publish();

        $this->assertSame(SubmissionResult::New, $this->service->submit($this->makeKey('UN'), '850000', $this->operator)->result);
        $this->assertDatabaseCount('trade_records', 2);
    }

    public function test_revision_replaces_published_value_only_after_approval(): void
    {
        $first = $this->publish();
        $revision = $this->service->submit($this->key, '880000', $this->operator);

        $this->assertSame(SubmissionResult::Revision, $revision->result);
        $this->assertSame($first->id, $revision->version->base_version_id);
        $this->assertSame('850000.00', $this->publishedTotal());

        $this->service->approve($revision->version, $this->verifikator);

        $this->assertSame('880000.00', $this->publishedTotal());
        $this->assertSame(['850000.00', '880000.00'], TradeRecord::sole()->versions->pluck('value_usd')->all());
    }

    public function test_resending_the_published_value_while_a_revision_is_pending_is_a_duplicate(): void
    {
        $this->publish();
        $this->service->submit($this->key, '880000', $this->operator);

        $this->assertSame(SubmissionResult::Duplicate, $this->service->submit($this->key, '850000', $this->operator)->result);
        $this->assertSame(SubmissionResult::Duplicate, $this->service->submit($this->key, '880000', $this->otherOperator)->result);
    }

    public function test_second_operator_cannot_overwrite_a_pending_revision(): void
    {
        $this->publish();
        $this->service->submit($this->key, '880000', $this->operator);

        $this->assertSame(SubmissionResult::Conflict, $this->service->submit($this->key, '900000', $this->otherOperator)->result);
    }

    public function test_edit_based_on_an_outdated_version_is_a_conflict(): void
    {
        $seenByBoth = $this->publish();
        $this->service->approve(
            $this->service->submit($this->key, '880000', $this->operator, baseVersionId: $seenByBoth->id, checkBase: true)->version, $this->verifikator
        );

        $late = $this->service->submit($this->key, '900000', $this->otherOperator, baseVersionId: $seenByBoth->id, checkBase: true);

        $this->assertSame(SubmissionResult::Conflict, $late->result);
        $this->assertSame('880000.00', $this->publishedTotal());
    }

    public function test_rejected_data_can_be_corrected_and_resubmitted(): void
    {
        $bad = $this->service->submit($this->key, '85', $this->operator)->version;
        $this->service->reject($bad, $this->verifikator, 'Satuan salah');

        $fixed = $this->service->submit($this->key, '850000', $this->operator);
        $this->service->approve($fixed->version, $this->verifikator);

        $this->assertSame(2, $fixed->version->version_no);
        $this->assertSame('850000.00', $this->publishedTotal());
        $this->assertSame('Satuan salah', $bad->fresh()->rejection_reason);
    }

    public function test_rejection_needs_a_reason(): void
    {
        $version = $this->service->submit($this->key, '850000', $this->operator)->version;

        $this->expectExceptionMessage('Alasan penolakan wajib diisi.');
        $this->service->reject($version, $this->verifikator, '  ');
    }

    public function test_only_verifikator_can_approve_and_only_operator_can_submit(): void
    {
        $version = $this->service->submit($this->key, '850000', $this->operator)->version;
        $viewer = User::factory()->create();

        foreach ([$this->operator, $this->otherOperator, $viewer] as $user) {
            $this->assertThrows(fn () => $this->service->approve($version, $user), TradeRuleException::class);
        }
        foreach ([$this->verifikator, $viewer] as $user) {
            $this->assertThrows(fn () => $this->service->submit($this->key, '1', $user), TradeRuleException::class);
        }
    }

    public function test_user_whose_role_changed_cannot_approve_their_own_submission(): void
    {
        $version = $this->service->submit($this->key, '850000', $this->operator)->version;
        $this->operator->forceFill(['role' => UserRole::Verifikator])->save();

        $this->expectExceptionMessage('yang Anda ajukan sendiri');
        $this->service->approve($version, $this->operator);
    }

    public function test_a_version_can_only_be_reviewed_once(): void
    {
        $version = $this->publish();

        $this->expectExceptionMessage('sudah diperiksa');
        $this->service->reject($version, $this->verifikator, 'berubah pikiran');
    }

    public function test_invalid_values_are_refused(): void
    {
        foreach (['', '-1', '850.000,00', 'abc', '1.234'] as $value) {
            $this->assertSame(SubmissionResult::Invalid, $this->service->submit($this->key, $value, $this->operator)->result, $value);
        }
        $this->assertDatabaseCount('trade_records', 0);
    }

    public function test_history_cannot_be_edited_or_deleted(): void
    {
        $version = $this->publish();

        $this->assertThrows(fn () => $version->update(['value_usd' => '1']), TradeRuleException::class);
        $this->assertThrows(fn () => $version->fresh()->delete(), TradeRuleException::class);
    }

    public function test_every_step_is_logged_with_its_user(): void
    {
        $this->publish();

        $this->assertSame(
            [['version.submitted', $this->operator->id], ['version.approved', $this->verifikator->id]],
            ActivityLog::orderBy('id')->get()->map(fn ($log) => [$log->action, $log->user_id])->all()
        );
    }

    /** Aturan tetap berlaku walau ada kode lain yang menulis langsung ke tabel. */
    public function test_database_itself_enforces_the_rules(): void
    {
        $published = $this->publish();
        $pending = $this->service->submit($this->key, '880000', $this->operator)->version;
        $row = fn (array $override) => [...[
            'trade_record_id' => $published->trade_record_id, 'version_no' => 99, 'value_usd' => 1, 'status' => 'approved',
            'submitted_by' => $this->operator->id, 'submitted_at' => now(), 'reviewed_by' => $this->verifikator->id, 'reviewed_at' => now(),
        ], ...$override];
        $otherRecord = $this->service->submit($this->makeKey('UN'), '1', $this->operator)->version;

        $violations = [
            'uq_trade_business_key' => fn () => DB::table('trade_records')->insert($this->key->toArray()),
            'pending_record_id_unique' => fn () => DB::table('trade_record_versions')->insert($row(['status' => 'pending', 'reviewed_by' => null])),
            'ck_version_value' => fn () => DB::table('trade_record_versions')->insert($row(['value_usd' => -1])),
            'ck_version_reject_reason' => fn () => DB::table('trade_record_versions')->insert($row(['status' => 'rejected'])),
            'ck_version_not_self_reviewed' => fn () => DB::table('trade_record_versions')->insert($row(['reviewed_by' => $this->operator->id])),
            'ck_version_reviewed' => fn () => DB::table('trade_record_versions')->insert($row(['reviewed_by' => null])),
            'version_no_unique' => fn () => DB::table('trade_record_versions')->insert($row(['version_no' => $pending->version_no])),
            'fk_trade_published_version' => fn () => DB::table('trade_records')->where('id', $published->trade_record_id)
                ->update(['published_version_id' => $otherRecord->id]),
        ];

        foreach ($violations as $constraint => $write) {
            $this->assertThrows(fn () => DB::transaction($write), QueryException::class, $constraint);
        }

        // Pembanding: baris yang sama tanpa pelanggaran memang bisa masuk.
        $this->assertTrue(DB::table('trade_record_versions')->insert($row([])));
    }
}
