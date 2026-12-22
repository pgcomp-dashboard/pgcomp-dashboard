<?php

namespace App\Services;

use App\Domain\Lattes\Exceptions\UnreadableLattesFile;
use App\Domain\Lattes\LattesUploadErrors;
use App\Models\User;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Envio do currículo pela página de produções, pelo dono ou pela coordenação.
 *
 * Produções, projetos e o currículo guardado mudam juntos ou não mudam. Prêmios e ações de
 * internacionalização vêm depois, cada um à parte: as duas importações só acrescentam, não
 * duplicam no reenvio e abrem a própria transação. A de prêmios roda dentro de uma trava, e
 * aninhada viraria um savepoint, soltando a trava antes do commit (ver LattesAwardImporter).
 */
class LattesCurriculumUpload
{
    public function __construct(
        private ProductionService $productions,
        private LattesAwardImporter $awards,
        private LattesInternationalizationImporter $internationalization,
    ) {
    }

    /**
     * @return array{
     *     data: array,
     *     awards_summary: array|null,
     *     internationalization_summary: array|null,
     *     internationalization_review_summary: array|null,
     *     awards_error?: string,
     *     internationalization_error?: string,
     * }
     * @throws UnreadableLattesFile
     */
    public function handle(User $user, string $storagePath): array
    {
        try {
            $data = DB::transaction(function () use ($user, $storagePath) {
                $data = $this->productions->importFromLattes($user, $storagePath);
                $user->update([
                    'lattes_xml_path' => $storagePath,
                    'lattes_xml_uploaded_at' => now(),
                ]);

                return $data;
            });
        } catch (Throwable $e) {
            Storage::delete($storagePath);
            throw $e;
        }

        $response = ['data' => $data];

        $awards = $this->attempt(fn () => $this->awards->importFromFile($user, $storagePath));
        $response['awards_summary'] = $awards;
        if ($awards === null) {
            $response['awards_error'] = LattesUploadErrors::AWARDS_FAILED;
        }

        $internationalization = $this->attempt(fn () => $this->internationalization->importFromFile($user, $storagePath));
        $response['internationalization_summary'] = $internationalization['talks'] ?? null;
        $response['internationalization_review_summary'] = $internationalization['reviews'] ?? null;
        if ($internationalization === null) {
            $response['internationalization_error'] = LattesUploadErrors::INTERNATIONALIZATION_FAILED;
        }

        return $response;
    }

    /** Etapa que não desfaz o envio: a falha vai para o log e quem enviou recebe um aviso. */
    private function attempt(Closure $import): ?array
    {
        try {
            return $import();
        } catch (Throwable $e) {
            report($e);

            return null;
        }
    }
}
