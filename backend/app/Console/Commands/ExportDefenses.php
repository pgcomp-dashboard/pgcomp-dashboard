<?php

namespace App\Console\Commands;

use App\Enums\UserType;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Foto, em JSON na saída padrão, de tudo o que defenses:import-sigaa pode alterar: a tabela
 * defenses, os campos de defesa dos discentes e os vínculos de orientação. Só lê.
 * Serve de ponto de restauração onde não há acesso ao dump do banco (dokku sem permissão de mysql).
 */
class ExportDefenses extends Command
{
    protected $signature = 'defenses:export';

    protected $description = 'Imprime em JSON as defesas, os campos de defesa dos discentes e os vínculos de orientação';

    public function handle(): int
    {
        $students = DB::table('users')
            ->where('type', UserType::STUDENT->value)
            ->orderBy('id')
            ->get(['id', 'name', 'registration', 'defended_at', 'course_id', 'area_id', 'is_protected']);

        $snapshot = [
            'exported_at' => now()->toIso8601String(),
            'max_user_id' => DB::table('users')->max('id'),
            'defenses' => DB::table('defenses')->orderBy('id')->get(),
            'students' => $students,
            'student_links' => DB::table('user_user')
                ->whereIn('student_user_id', $students->pluck('id'))
                ->orderBy('student_user_id')
                ->get(),
        ];

        $this->output->write(json_encode($snapshot, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));

        return self::SUCCESS;
    }
}
