<?php

namespace App\Console\Commands;

use App\Models\Publishers;
use App\Services\PublisherService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class MergePendingPublishersCommand extends Command
{
    protected $signature = 'publishers:merge-pending {--apply : Grava as mudanças; sem isso só mostra o que seria feito}';

    protected $description = 'Move as produções de conferências pendentes para a aprovada equivalente (ex.: "25th International Conference on X" → "International Conference on X")';

    public function handle(PublisherService $publisherService): int
    {
        $apply = (bool) $this->option('apply');
        $rows = [];

        Publishers::onlyPending()->onlyConferences()->chunkById(100, function ($pendings) use ($publisherService, $apply, &$rows) {
            foreach ($pendings as $pending) {
                $approved = $publisherService->findPublisherByConferenceName($pending->name, true);
                if (! $approved || $approved->id === $pending->id) {
                    continue;
                }

                $productionIds = $publisherService->movableProductionIds($pending);
                if ($productionIds === []) {
                    continue;
                }

                if ($apply) {
                    $publisherService->mergePendingInto($pending, $approved, $productionIds);
                }

                foreach ($productionIds as $productionId) {
                    $rows[] = [$productionId, $pending->id, $pending->name, $approved->id, $approved->name, $approved->stratumQualis?->code ?? '-'];
                }
            }
        });

        if ($rows === []) {
            $this->info('Nenhuma produção para mover.');

            return self::SUCCESS;
        }

        $this->table(['Produção', 'De (id)', 'De', 'Para (id)', 'Para', 'Qualis'], $rows);
        $this->info(count($rows).' produção(ões) '.($apply ? 'movida(s).' : 'seriam movidas. Rode com --apply para gravar.'));

        if ($apply) {
            $this->info('Registro para desfazer: '.$this->saveLog($rows));
        }

        return self::SUCCESS;
    }

    /** CSV com a conferência anterior de cada produção: a pendente é apagada se ficar vazia. */
    private function saveLog(array $rows): string
    {
        $path = 'publishers-merge/'.now()->format('Y-m-d_His').'.csv';
        $lines = array_map(fn (array $row) => implode(',', array_map(fn ($v) => '"'.str_replace('"', '""', (string) $v).'"', $row)), $rows);
        Storage::disk('local')->put($path, "production_id,from_publisher_id,from_name,to_publisher_id,to_name,qualis\n".implode("\n", $lines));

        return Storage::disk('local')->path($path);
    }
}
