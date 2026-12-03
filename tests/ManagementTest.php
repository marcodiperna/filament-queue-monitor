<?php

declare(strict_types=1);

namespace MarcoDiPerna\FilamentQueueMonitor\Tests;

use Filament\Actions\Testing\TestAction;
use Filament\Schemas\Schema;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;
use MarcoDiPerna\FilamentQueueMonitor\Models\FailedJob;
use MarcoDiPerna\FilamentQueueMonitor\Models\JobBatch;
use MarcoDiPerna\FilamentQueueMonitor\Models\JobRun;
use MarcoDiPerna\FilamentQueueMonitor\Models\QueuedJob;
use MarcoDiPerna\FilamentQueueMonitor\QueueMonitorPlugin;
use MarcoDiPerna\FilamentQueueMonitor\Resources\FailedJobs\FailedJobResource;
use MarcoDiPerna\FilamentQueueMonitor\Resources\FailedJobs\Pages\ListFailedJobs;
use MarcoDiPerna\FilamentQueueMonitor\Resources\JobBatches\JobBatchResource;
use MarcoDiPerna\FilamentQueueMonitor\Resources\JobBatches\Pages\ListJobBatches;
use MarcoDiPerna\FilamentQueueMonitor\Resources\JobRuns\Pages\ListJobRuns;
use MarcoDiPerna\FilamentQueueMonitor\Resources\QueuedJobs\Pages\ListQueuedJobs;
use MarcoDiPerna\FilamentQueueMonitor\Resources\QueuedJobs\QueuedJobResource;
use MarcoDiPerna\FilamentQueueMonitor\Tests\Fixtures\Jobs\SucceedingJob;
use PHPUnit\Framework\Attributes\Test;

/**
 * Finding, sorting and cleaning up: search, filters, bulk deletes and the
 * pruning of batches.
 */
class ManagementTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('queue-monitor.history.enabled', true);
        $app['config']->set('queue-monitor.operator.track', true);
    }

    protected function defineDatabaseMigrations(): void
    {
        parent::defineDatabaseMigrations();

        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
    }

    private function queued(string $class, int $minutesAgo = 0): QueuedJob
    {
        DB::table('jobs')->insert([
            'queue' => 'default',
            'payload' => json_encode(['displayName' => $class, 'data' => []]),
            'attempts' => 0,
            'available_at' => now()->timestamp,
            'created_at' => now()->subMinutes($minutesAgo)->timestamp,
        ]);

        return QueuedJob::query()->latest('id')->first();
    }

    private function failed(string $class, string $error): FailedJob
    {
        DB::table('failed_jobs')->insert([
            'uuid' => (string) Str::uuid(),
            'connection' => 'database',
            'queue' => 'default',
            'payload' => json_encode(['displayName' => $class, 'data' => ['command' => 'x']]),
            'exception' => $error."\n#0 stack",
            'failed_at' => now(),
        ]);

        return FailedJob::query()->latest('id')->first();
    }

    private function batch(string $name, array $attributes = []): string
    {
        $id = (string) Str::uuid();

        DB::table('job_batches')->insert([
            'id' => $id,
            'name' => $name,
            'total_jobs' => 1,
            'pending_jobs' => 0,
            'failed_jobs' => 0,
            'failed_job_ids' => '[]',
            'created_at' => now()->timestamp,
            'finished_at' => now()->timestamp,
            ...$attributes,
        ]);

        return $id;
    }

    #[Test]
    public function the_queue_is_searched_by_job_and_deleted_in_bulk(): void
    {
        $this->actingAs($this->admin());
        $backup = $this->queued('App\\Jobs\\ProcessDatabaseBackup', minutesAgo: 5);
        $digest = $this->queued('App\\Jobs\\SendDigest');

        Livewire::test(ListQueuedJobs::class)
            ->searchTable('Backup')
            ->assertCanSeeTableRecords([$backup])
            ->assertCanNotSeeTableRecords([$digest])
            ->searchTable('')
            ->sortTable('queued_at', 'desc')
            ->assertCanSeeTableRecords([$digest, $backup], inOrder: true)
            ->selectTableRecords([$backup->getKey(), $digest->getKey()])
            ->callAction(TestAction::make('delete')->table()->bulk());

        $this->assertSame(0, QueuedJob::query()->count());
    }

    #[Test]
    public function the_menu_items_are_short_names_under_the_app_group(): void
    {
        $this->assertSame('Coda', QueuedJobResource::getNavigationLabel());
    }

    #[Test]
    public function failed_jobs_are_searched_by_error_and_titled_by_name(): void
    {
        $this->actingAs($this->admin());
        $smtp = $this->failed('App\\Jobs\\SendDigest', 'TransportException: Connessione SMTP rifiutata');
        $disk = $this->failed('App\\Jobs\\ProcessDatabaseBackup', 'RuntimeException: Disco pieno');

        Livewire::test(ListFailedJobs::class)
            ->searchTable('Disco pieno')
            ->assertCanSeeTableRecords([$disk])
            ->assertCanNotSeeTableRecords([$smtp]);

        $this->assertSame('SendDigest', FailedJobResource::getRecordTitle($smtp));
    }

    #[Test]
    public function a_failed_job_shows_connection_and_payload(): void
    {
        $this->actingAs($this->admin());
        $job = $this->failed('App\\Jobs\\SendDigest', 'TransportException: Connessione SMTP rifiutata');

        Livewire::test(ListFailedJobs::class)
            ->mountAction(TestAction::make('view')->table($job))
            ->assertHasNoActionErrors();

        $entries = collect(FailedJobResource::infolist(Schema::make())->getComponents())
            ->map(fn ($component): string => $component->getName())
            ->all();

        $this->assertContains('connection', $entries);
        $this->assertContains('payload', $entries);
        $this->assertStringContainsString(
            "\n    \"displayName\": \"App\\\\Jobs\\\\SendDigest\"",
            FailedJobResource::prettyPayload($job->payload),
        );
    }

    #[Test]
    public function batches_are_searched_and_counted_while_running(): void
    {
        $this->actingAs($this->admin());
        $this->batch('Etichette');
        $this->batch('Importazione soci', ['pending_jobs' => 1, 'finished_at' => null]);

        Livewire::test(ListJobBatches::class)
            ->searchTable('Import')
            ->assertSee('Importazione soci')
            ->assertDontSee('Etichette');

        $this->assertSame('1', JobBatchResource::getNavigationBadge());
    }

    #[Test]
    public function a_batch_the_history_no_longer_knows_has_no_operator_rather_than_the_system(): void
    {
        $this->actingAs($this->admin());
        $this->batch('Dimenticato dallo storico');

        $batch = JobBatch::query()->first();
        $this->assertFalse($batch->has_history);
        $this->assertNull($batch->operator_id);

        Livewire::test(ListJobBatches::class)
            ->assertSee('Dimenticato dallo storico')
            ->assertDontSee('Sistema');
    }

    #[Test]
    public function a_batch_started_without_a_user_reads_system(): void
    {
        Bus::batch([new SucceedingJob])->name('Notturno')->dispatch();
        Artisan::call('queue:work', ['connection' => 'database', '--once' => true, '--stop-when-empty' => true]);

        $this->actingAs($this->admin());
        $this->assertTrue(JobBatch::query()->first()->has_history);

        Livewire::test(ListJobBatches::class)->assertSee('Sistema');
    }

    #[Test]
    public function finished_batches_are_pruned_with_the_history(): void
    {
        $prune = collect(app(Schedule::class)->events())
            ->first(fn (Event $event): bool => str_contains((string) $event->command, 'queue:prune-batches'));

        $hours = JobRun::keepDays() * 24;

        $this->assertNotNull($prune);
        $this->assertStringContainsString("--hours={$hours}", $prune->command);
        $this->assertStringContainsString("--cancelled={$hours}", $prune->command);
    }

    #[Test]
    public function the_history_is_filtered_by_operator_and_deleted_in_bulk(): void
    {
        $admin = $this->admin();
        $operator = $this->operator();

        $mine = JobRun::query()->create(['name' => 'App\\Jobs\\A', 'status' => JobRun::STATUS_SUCCEEDED, 'started_at' => now(), 'operator_id' => $admin->getKey()]);
        $theirs = JobRun::query()->create(['name' => 'App\\Jobs\\B', 'status' => JobRun::STATUS_SUCCEEDED, 'started_at' => now(), 'operator_id' => $operator->getKey()]);

        $this->actingAs($admin);

        Livewire::test(ListJobRuns::class)
            ->filterTable('operator_id', $operator->getKey())
            ->assertCanSeeTableRecords([$theirs])
            ->assertCanNotSeeTableRecords([$mine])
            ->resetTableFilters()
            ->searchTable('Jobs\\A')
            ->assertCanSeeTableRecords([$mine])
            ->assertCanNotSeeTableRecords([$theirs])
            ->searchTable('')
            ->selectTableRecords([$mine->getKey(), $theirs->getKey()])
            ->callAction(TestAction::make('delete')->table()->bulk());

        $this->assertSame(0, JobRun::query()->count());
    }

    #[Test]
    public function bulk_actions_can_be_turned_off(): void
    {
        QueueMonitorPlugin::get()->bulkActions(false);
        $this->actingAs($this->admin());
        $this->failed('App\\Jobs\\SendDigest', 'TransportException: Connessione SMTP rifiutata');

        foreach ([ListFailedJobs::class, ListQueuedJobs::class, ListJobRuns::class] as $page) {
            $table = Livewire::test($page)->instance()->getTable();

            $this->assertSame([], $table->getFlatBulkActions(), $page);
            $this->assertFalse($table->isSelectionEnabled(), $page);
        }
    }
}
