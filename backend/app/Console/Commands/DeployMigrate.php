<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Database\Migrations\Migrator;
use Throwable;

class DeployMigrate extends Command
{
    protected $signature = 'deploy:migrate
        {--path=* : Caminhos das migrations, repassados ao migrate e ao rollback}
        {--realpath : Indica que os caminhos informados são absolutos}';

    protected $description = 'Aplica as migrations pendentes no deploy e, se alguma falhar, desfaz as que esta execução aplicou';

    public function handle(Migrator $migrator): int
    {
        $repository = $migrator->getRepository();
        $lastBatchBefore = $repository->repositoryExists() ? $repository->getLastBatchNumber() : 0;

        try {
            $status = $this->call('migrate', $this->pathOptions() + ['--force' => true]);
            if ($status === self::SUCCESS) {
                return self::SUCCESS;
            }
            $error = "o migrate terminou com o código {$status}";
        } catch (Throwable $e) {
            $error = $e->getMessage();
        }

        $this->error("Falha ao aplicar as migrations: {$error}");

        // O migrate grava num único lote tudo o que aplica; um lote acima do anterior é exatamente o
        // que esta execução aplicou. Sem lote novo, um rollback desfaria o lote do deploy anterior.
        $applied = $repository->repositoryExists() && $repository->getLastBatchNumber() > $lastBatchBefore;
        if (! $applied) {
            $this->warn('Nenhuma migration chegou a ser aplicada; não há o que desfazer.');
        } elseif (! $this->rollBack()) {
            return self::FAILURE;
        }

        $this->warn(
            'O MySQL não desfaz DDL em transação: a migration que falhou pode ter deixado alterações '
            .'parciais no banco. Confira antes de tentar o deploy de novo.'
        );

        return self::FAILURE;
    }

    private function rollBack(): bool
    {
        $this->warn('Desfazendo as migrations aplicadas por esta execução...');

        try {
            $status = $this->call('migrate:rollback', $this->pathOptions() + ['--force' => true]);
        } catch (Throwable $e) {
            $this->error("O rollback falhou: {$e->getMessage()}. O banco precisa de intervenção manual.");

            return false;
        }

        if ($status !== self::SUCCESS) {
            $this->error("O rollback terminou com o código {$status}. O banco precisa de intervenção manual.");

            return false;
        }

        $this->info('Rollback concluído: as migrations aplicadas por esta execução foram desfeitas.');

        return true;
    }

    private function pathOptions(): array
    {
        return array_filter([
            '--path' => $this->option('path'),
            '--realpath' => $this->option('realpath'),
        ]);
    }
}
