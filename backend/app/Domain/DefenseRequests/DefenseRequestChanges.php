<?php

namespace App\Domain\DefenseRequests;

use App\Models\DefenseRequest;

/** O que mudou numa solicitação já enviada: só os rótulos dos campos, nunca os valores. */
class DefenseRequestChanges
{
    /** @return list<string> */
    public static function between(DefenseRequest $request, string $type, array $data): array
    {
        $labels = array_column(DefenseRequestForms::get($type)['fields'], 'label', 'key');
        $changed = $type === $request->type ? [] : ['Tipo de banca'];
        foreach ($labels as $key => $label) {
            if (in_array($key, ['student_name', 'advisor'], true)) {
                continue; // vêm do cadastro
            }
            if (self::comparable($request->data[$key] ?? null) !== self::comparable($data[$key] ?? null)) {
                $changed[] = str_starts_with($key, 'confirm_') ? 'Confirmações do orientador' : $label;
            }
        }

        return array_values(array_unique($changed));
    }

    /** Documento decifrado (a cifra muda a cada gravação) e vazios equivalentes. */
    private static function comparable(mixed $value): mixed
    {
        $value = CommitteeMember::toShow($value, withDocument: true);
        if (is_array($value)) {
            $value = array_filter(array_diff_key($value, ['external_member_id' => 1]));
            ksort($value);
        }

        return $value ?: null;
    }
}
