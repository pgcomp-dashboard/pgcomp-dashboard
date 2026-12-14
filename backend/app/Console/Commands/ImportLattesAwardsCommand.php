<?php

namespace App\Console\Commands;

use App\Enums\LattesAwardOutcome;
use App\Enums\UserType;
use App\Models\User;
use App\Services\LattesAwardImporter;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Carga inicial dos prêmios a partir dos XMLs do Lattes já guardados (RF-18, CA-89 a CA-92).
 *
 * Usa as mesmas regras do envio (RF-13), com o dono do currículo como cadastrante. É seguro
 * repetir: itens já registrados contam como "já existentes" e nada muda. Não depende da função
 * de envio de XML por discentes. Arquivo ausente ou inválido é listado com o motivo e não
 * interrompe os demais.
 */
class ImportLattesAwardsCommand extends Command
{
    protected $signature = 'awards:import-lattes';

    protected $description = 'Importa os prêmios dos XMLs do Lattes guardados de docentes e discentes (carga inicial, segura de repetir)';

    public function handle(LattesAwardImporter $importer): int
    {
        $columns = ['Usuário', 'Criados a revisar', 'Vinculados', 'Acrescentados', 'Já existentes', 'Ignorados', 'Situação'];
        $rows = [];
        $total = LattesAwardImporter::emptySummary();
        $failures = 0;

        User::query()
            ->whereIn('type', [UserType::PROFESSOR->value, UserType::STUDENT->value])
            ->whereNotNull('lattes_xml_path')
            ->orderBy('id')
            ->each(function (User $user) use ($importer, &$rows, &$total, &$failures) {
                $label = "{$user->name} (#{$user->id})";

                if (! Storage::exists($user->lattes_xml_path)) {
                    $failures++;
                    $rows[] = [$label, '-', '-', '-', '-', '-', 'Arquivo ausente'];

                    return;
                }

                try {
                    $summary = $importer->importFromFile($user, $user->lattes_xml_path);
                } catch (Throwable $e) {
                    $failures++;
                    $rows[] = [$label, '-', '-', '-', '-', '-', 'Arquivo inválido: ' . $e->getMessage()];

                    return;
                }

                foreach ($summary as $category => $count) {
                    $total[$category] += $count;
                }
                $rows[] = [$label, ...array_values($summary), 'Processado'];
            });

        if ($rows === []) {
            $this->info('Nenhum XML do Lattes guardado.');

            return self::SUCCESS;
        }

        $this->table($columns, $rows);

        $this->info(sprintf(
            'Total: %d criados a revisar, %d vinculados, %d acrescentados, %d já existentes, %d ignorados. '
                . '%d usuário(s) processado(s), %d com arquivo ausente ou inválido.',
            $total[LattesAwardOutcome::CREATED_TO_REVIEW->value],
            $total[LattesAwardOutcome::LINKED->value],
            $total[LattesAwardOutcome::ADDED->value],
            $total[LattesAwardOutcome::ALREADY_EXISTING->value],
            $total[LattesAwardOutcome::IGNORED->value],
            count($rows) - $failures,
            $failures,
        ));

        return self::SUCCESS;
    }
}
