<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Alumni\AlumniDashboard;
use App\Domain\Alumni\AlumniSurveyForm;
use App\Http\Controllers\Controller;
use App\Http\Resources\AlumniResponseResource;
use App\Models\AlumniResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Respostas do formulário de egressos, para a coordenação. O envio é público e fica em
 * AlumniSurveyController.
 */
class AlumniResponseController extends Controller
{
    public function index()
    {
        return AlumniResponseResource::collection($this->all());
    }

    public function show(AlumniResponse $alumniResponse)
    {
        $alumniResponse->is_latest = ! AlumniResponse::where('ufba_email', $alumniResponse->ufba_email)
            ->where('id', '>', $alumniResponse->id)->exists();

        return new AlumniResponseResource($alumniResponse);
    }

    public function destroy(AlumniResponse $alumniResponse)
    {
        $alumniResponse->delete();

        return response()->json(['message' => 'Resposta excluída com sucesso']);
    }

    public function dashboard(Request $request)
    {
        $course = $request->validate(['course' => ['nullable', Rule::in(['Mestrado', 'Doutorado'])]])['course'] ?? null;

        $responses = AlumniResponse::latestPerAlumnus()->when($course, fn ($q) => $q->where('course', $course))->get();

        return response()->json(AlumniDashboard::summarize($responses));
    }

    /** Planilha com todas as respostas, uma coluna por pergunta (abre no Excel em pt-BR). */
    public function export()
    {
        $fields = AlumniSurveyForm::fields();
        $rows = $this->all();

        return response()->streamDownload(function () use ($fields, $rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Enviada em', 'Resposta mais recente', ...array_column($fields, 'label')], ';');
            foreach ($rows as $row) {
                fputcsv($out, [
                    $row->created_at?->timezone('America/Bahia')->format('d/m/Y H:i'),
                    $row->is_latest ? 'Sim' : 'Não',
                    ...array_map(fn ($field) => self::cell($row->data[$field['key']] ?? null), $fields),
                ], ';');
            }
            fclose($out);
        }, 'egressos-pgcomp-'.now('America/Bahia')->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Todas as respostas, da mais nova para a mais antiga, com `is_latest` marcado. */
    private function all()
    {
        $latest = AlumniResponse::latestPerAlumnus()->pluck('id')->flip();

        // Closure com corpo: `each` para no primeiro retorno false, e uma arrow function devolveria a atribuição.
        return AlumniResponse::orderByDesc('id')->get()->each(function (AlumniResponse $response) use ($latest) {
            $response->is_latest = $latest->has($response->id);
        });
    }

    /** O texto vem de um formulário aberto: um valor que começa com = + - @ viraria fórmula na planilha. */
    private static function cell(mixed $value): string
    {
        $text = is_array($value) ? implode(', ', $value) : (string) ($value ?? '');

        return preg_match('/^[=+\-@\t\r]/', $text) ? "'".$text : $text;
    }
}
