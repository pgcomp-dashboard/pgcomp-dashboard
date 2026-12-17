<?php

namespace App\Http\Requests\Admin\Award;

use App\Enums\AwardRecipientType;
use App\Enums\AwardScope;
use App\Models\Award;
use App\Services\AwardDuplicateChecker;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Cadastro e edição de prêmio (portal e coordenação).
 *
 * Premiado vinculado: winners.*.user_id (docente ou discente). Não vinculado: só nome e tipo.
 */
class AwardRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'title' => [Rule::requiredIf(fn () => ! $this->isAdmin()), 'nullable', 'string', 'max:255'],
            'granting_type_id' => ['nullable', 'integer', 'exists:award_granting_types,id'],
            'grantor_id' => ['nullable', 'integer', 'exists:award_grantors,id'],
            'winners' => ['required', 'array', 'min:1', 'max:20'],
            'winners.*.user_id' => [
                'nullable',
                'integer',
                Rule::exists('users', 'id')->whereIn('type', ['professor', 'student']),
            ],
            'winners.*.name' => ['required', 'string', 'min:2', 'max:255'],
            'winners.*.recipient_type' => ['required', Rule::enum(AwardRecipientType::class)],
            'year' => ['required', 'integer', 'min:1900', 'max:' . date('Y')],
            'scope' => ['required', Rule::enum(AwardScope::class)],
            'award_category_id' => ['required', 'integer', 'exists:award_categories,id'],
            'description' => ['required', 'string', 'min:10', 'max:5000'],
            'url' => ['nullable', 'url', 'max:2048'],
            'attachment' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png,gif,webp', 'max:10240'],
            'remove_attachment' => ['nullable', 'boolean'],
            'confirm_similar' => ['nullable', 'boolean'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $winners = $this->input('winners', []);
            $identities = array_map(fn (array $w) => AwardDuplicateChecker::identity(
                isset($w['user_id']) ? (int) $w['user_id'] : null,
                (string) $w['recipient_type'],
                (string) $w['name'],
            ), $winners);

            if (count($identities) !== count(array_unique($identities))) {
                $validator->errors()->add('winners', 'A mesma pessoa aparece mais de uma vez entre os premiados.');

                return;
            }

            if ($this->isAdmin()) {
                return;
            }

            $userId = $this->user()->id;
            $includesSelf = collect($winners)->contains(fn (array $w) => (int) ($w['user_id'] ?? 0) === $userId);
            $award = $this->route('award');

            if (! $award instanceof Award) {
                if (! $includesSelf) {
                    $validator->errors()->add('winners', 'Você precisa estar entre os premiados do prêmio que cadastra.');
                }

                return;
            }

            if (! $includesSelf && $award->hasLinkedWinner($this->user())) {
                $validator->errors()->add(
                    'winners',
                    'Você não pode se retirar da lista de premiados pela edição. Use "Sair do prêmio".',
                );
            }
        }];
    }

    private function isAdmin(): bool
    {
        return (bool) $this->user()?->is_admin;
    }
}
