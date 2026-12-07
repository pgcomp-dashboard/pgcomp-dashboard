<?php

namespace App\Http\Controllers;

use App\Domain\Alumni\AlumniPrefill;
use App\Domain\Alumni\AlumniSurveyForm;
use App\Models\AlumniResponse;
use Illuminate\Http\Request;

/**
 * Formulário de egressos, para quem está logado no portal.
 * Só grava. A leitura fica em Admin\AlumniResponseController.
 */
class AlumniSurveyController extends Controller
{
    private const THANKS = 'Resposta registrada. Obrigado por contribuir com o PGCOMP!';

    public function form()
    {
        return response()->json(AlumniSurveyForm::schema());
    }

    /** As respostas que o portal já tem, para a página trazer preenchidas. */
    public function prefill(Request $request)
    {
        return response()->json(['answers' => AlumniPrefill::for($request->user())]);
    }

    public function store(Request $request)
    {
        $data = is_array($request->input('data')) ? $request->input('data') : [];
        $request->validate(
            ['data' => ['required', 'array'], ...AlumniSurveyForm::rules($data)],
            AlumniSurveyForm::messages(),
            AlumniSurveyForm::attributes(),
        );

        $answers = AlumniSurveyForm::only($data);
        $answers['ufba_email'] = mb_strtolower($answers['ufba_email']);
        $answers['alternative_email'] = mb_strtolower($answers['alternative_email']);

        AlumniResponse::create([
            'user_id' => $request->user()->id,
            'full_name' => $answers['full_name'],
            'ufba_email' => $answers['ufba_email'],
            'course' => $answers['course'],
            'end_year' => $answers['end_year'],
            'data' => $answers,
            'schema_version' => AlumniSurveyForm::VERSION,
        ]);

        return response()->json(['message' => self::THANKS], 201);
    }
}
