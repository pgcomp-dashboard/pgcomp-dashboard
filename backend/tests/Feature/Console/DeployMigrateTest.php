<?php

namespace Tests\Feature\Console;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** Migrations do deploy (predeploy do Dokku): o que esta execução aplicou é desfeito se uma falhar. */
class DeployMigrateTest extends TestCase
{
    // DDL no MySQL faz commit implícito; a transação do teste não isolaria nada.
    protected $connectionsToTransact = [];

    private string $path;

    protected function setUp(): void
    {
        parent::setUp();
        $this->path = sys_get_temp_dir().'/deploy-migrate-'.uniqid();
        File::makeDirectory($this->path);
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('deploy_probe_first');
        Schema::dropIfExists('deploy_probe_second');
        DB::table('migrations')->where('migration', 'like', '2999_%_deploy_probe_%')->delete();
        File::deleteDirectory($this->path);

        parent::tearDown();
    }

    public function test_applies_every_pending_migration(): void
    {
        $this->creatingTable('2999_01_01_000001_deploy_probe_first', 'deploy_probe_first');
        $this->creatingTable('2999_01_01_000002_deploy_probe_second', 'deploy_probe_second');

        $this->deployMigrate()->assertSuccessful();

        $this->assertTrue(Schema::hasTable('deploy_probe_first'));
        $this->assertTrue(Schema::hasTable('deploy_probe_second'));
    }

    public function test_failure_rolls_back_the_migrations_this_run_applied(): void
    {
        $ranBefore = DB::table('migrations')->count();
        $this->creatingTable('2999_01_01_000001_deploy_probe_first', 'deploy_probe_first');
        $this->failing('2999_01_01_000002_deploy_probe_broken');

        $this->deployMigrate()
            ->expectsOutputToContain('Rollback concluído')
            ->assertFailed();

        $this->assertFalse(Schema::hasTable('deploy_probe_first'));
        $this->assertSame($ranBefore, DB::table('migrations')->count());
    }

    public function test_failure_on_the_first_migration_keeps_the_previous_deploy_batch(): void
    {
        $this->creatingTable('2999_01_01_000001_deploy_probe_first', 'deploy_probe_first');
        $this->deployMigrate()->assertSuccessful();
        $lastBatch = DB::table('migrations')->max('batch');

        $this->failing('2999_01_01_000002_deploy_probe_broken');

        $this->deployMigrate()
            ->expectsOutputToContain('não há o que desfazer')
            ->assertFailed();

        $this->assertTrue(Schema::hasTable('deploy_probe_first'));
        $this->assertSame($lastBatch, DB::table('migrations')->max('batch'));
    }

    private function deployMigrate()
    {
        return $this->artisan('deploy:migrate', ['--path' => [$this->path], '--realpath' => true]);
    }

    private function creatingTable(string $name, string $table): void
    {
        File::put("{$this->path}/{$name}.php", <<<PHP
            <?php

            use Illuminate\Database\Migrations\Migration;
            use Illuminate\Database\Schema\Blueprint;
            use Illuminate\Support\Facades\Schema;

            return new class extends Migration {
                public function up(): void
                {
                    Schema::create('{$table}', fn (Blueprint \$table) => \$table->id());
                }

                public function down(): void
                {
                    Schema::dropIfExists('{$table}');
                }
            };
            PHP);
    }

    private function failing(string $name): void
    {
        File::put("{$this->path}/{$name}.php", <<<'PHP'
            <?php

            use Illuminate\Database\Migrations\Migration;

            return new class extends Migration {
                public function up(): void
                {
                    throw new RuntimeException('migration quebrada de propósito');
                }

                public function down(): void
                {
                }
            };
            PHP);
    }
}
