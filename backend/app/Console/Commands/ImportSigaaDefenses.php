<?php

namespace App\Console\Commands;

use App\Models\Course;
use App\Models\Defense;
use App\Models\User;
use App\Services\SigaaDefenseImporter;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Importa as defesas de um JSON gerado pela raspagem do SIGAA (storage/app/defenses-<programa>.json),
 * para o ambiente que não alcança o SIGAA. O curso vem pelo nome: os ids variam entre bancos.
 */
class ImportSigaaDefenses extends Command
{
    protected $signature = 'defenses:import-sigaa
        {file=- : Caminho do JSON, ou - para ler da entrada padrão}
        {--base64= : O JSON compactado com gzip e em base64, no lugar do arquivo (o dokku run não repassa a entrada padrão)}
        {--dry-run : Mostra o resultado e desfaz tudo}';

    protected $description = 'Importa defesas do SIGAA a partir do JSON gerado pela raspagem';

    public function handle(SigaaDefenseImporter $importer): int
    {
        $defenses = $this->readDefenses($this->readJson());
        if ($defenses === null) {
            return self::FAILURE;
        }

        $dryRun = (bool) $this->option('dry-run');

        DB::beginTransaction();
        try {
            $result = $importer->import($defenses);
            $this->printSummary($result);
            $dryRun ? DB::rollBack() : DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            throw $e;
        }

        Log::info('defenses:import-sigaa concluído', ['dry_run' => $dryRun, 'recorded' => $result['recorded']]);
        $this->info($dryRun ? '[DRY-RUN] Nada foi gravado.' : 'Importação gravada.');

        return self::SUCCESS;
    }

    private function readJson(): string
    {
        $payload = $this->option('base64');
        if ($payload !== null) {
            return (string) @gzdecode((string) base64_decode($payload, true));
        }

        $file = $this->argument('file');

        return (string) ($file === '-' ? stream_get_contents(STDIN) : @file_get_contents($file));
    }

    private function readDefenses(string $json): ?array
    {
        $items = json_decode($json, true);

        if (! is_array($items) || $items === []) {
            $this->error('JSON vazio ou inválido.');

            return null;
        }

        $courseIdByName = Course::pluck('id', 'name');
        $withoutCourse = collect($items)->filter(fn ($item) => ! $courseIdByName->has($item['course'] ?? ''));
        if ($withoutCourse->isNotEmpty()) {
            $this->error("{$withoutCourse->count()} defesa(s) sem curso reconhecido (campo course). Gere o JSON de novo com a raspagem atual.");

            return null;
        }

        return collect($items)
            ->map(fn (array $item) => [...$item, 'course_id' => $courseIdByName->get($item['course'])])
            ->all();
    }

    private function printSummary(array $result): void
    {
        foreach ($result['protected_kept'] as $name) {
            $this->warn("{$name} | discente protegido: cadastro mantido, defesa registrada.");
        }
        $this->info("{$result['recorded']} defesa(s) registrada(s).");

        $rows = Defense::selectRaw('YEAR(defended_at) AS year, type, COUNT(*) AS total')
            ->whereIn('type', [Defense::TYPE_MESTRADO, Defense::TYPE_DOUTORADO])
            ->whereDate('defended_at', '!=', User::ESTIMATED_DEFENSE_DATE)
            ->groupBy('year', 'type')
            ->get()
            ->groupBy('year')
            ->sortKeys()
            ->map(fn ($byType, $year) => [
                $year,
                (int) ($byType->firstWhere('type', Defense::TYPE_MESTRADO)?->total ?? 0),
                (int) ($byType->firstWhere('type', Defense::TYPE_DOUTORADO)?->total ?? 0),
            ]);

        $this->table(['Ano', 'Mestrado', 'Doutorado'], $rows->values()->all());
    }
}
