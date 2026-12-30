<?php

namespace App\Http\Requests\DefenseRequests;

use App\Domain\DefenseRequests\DefenseRequestConflict;
use App\Domain\DefenseRequests\DefenseRequestForms;
use App\Domain\DefenseRequests\DefenseRequestRules;
use App\Enums\UserType;
use App\Models\DefenseRequest;
use App\Models\User;
use App\Policies\DefenseRequestPolicy;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Abertura (POST) e alteração ou envio (PUT) de uma solicitação de banca. `intent` escolhe
 * a ação; o PUT traz a `version` aberta por quem edita (409 se mudou).
 *
 * Quem pode: DefenseRequestPolicy.
 */
class StoreDefenseRequest extends FormRequest
{
    public const DRAFT = 'draft';

    public const SEND = 'send';

    public const SAVE = 'save';

    private const ABILITY = [self::DRAFT => 'saveDraft', self::SEND => 'send', self::SAVE => 'saveChanges'];

    private ?string $denied = null;

    public function authorize(): bool
    {
        // Regras de papel e de estado ficam na DefenseRequestPolicy.
        $gate = Gate::forUser($this->user());
        if ($reviewing = $this->reviewing()) {
            $response = $gate->inspect('update', $reviewing);
            if ($response->allowed()) {
                // Antes do estado: quem perdeu a corrida recebe 409 (e mantém o que digitou), não 403.
                DefenseRequestConflict::assertVersion($reviewing, is_numeric($this->input('version')) ? (int) $this->input('version') : null);
                $response = $gate->inspect(self::ABILITY[$this->intent()], $reviewing);
            }
        } else {
            $response = $gate->inspect('create', DefenseRequest::class);
        }
        $this->denied = $response->denied() ? $response->message() : null;

        return $response->allowed();
    }

    protected function failedAuthorization()
    {
        if (! $this->denied) {
            throw new AuthorizationException;
        }

        throw new HttpResponseException(response()->json(['errors' => [['description' => $this->denied]]], 403));
    }

    public function rules(): array
    {
        $type = (string) $this->input('type');
        // As confirmações são do orientador; o discente envia sem elas.
        $withConfirmations = ! $this->isStudent();
        // O docente que abre precisa dizer o discente; na revisão ele já está na solicitação.
        $studentRule = $this->isStudent() || $this->reviewing() ? 'nullable' : 'required';
        $fields = $this->intent() === self::DRAFT ? DefenseRequestForms::draftRules($type) : DefenseRequestForms::rules($type, $withConfirmations);

        return array_merge(
            [
                'type' => ['required', 'string', Rule::in(DefenseRequestForms::types())],
                // Rascunho pode não ter resposta nenhuma ainda.
                'data' => [$this->intent() === self::DRAFT ? 'present' : 'required', 'array'],
                'intent' => ['sometimes', Rule::in($this->reviewing() ? array_keys(self::ABILITY) : [self::DRAFT, self::SEND])],
                'version' => [$this->reviewing() ? 'required' : 'nullable', 'integer'],
                'student_user_id' => [$studentRule, 'integer', Rule::exists('users', 'id')->where('type', UserType::STUDENT->value)],
            ],
            // Os campos de "data" dependem do tipo escolhido.
            DefenseRequestForms::get($type) ? $fields : [],
        );
    }

    public function attributes(): array
    {
        return DefenseRequestForms::attributes((string) $this->input('type')) + ['student_user_id' => 'discente'];
    }

    public function messages(): array
    {
        // Página aberta antes desta versão do sistema.
        return ['version.required' => 'Esta página está desatualizada. Recarregue antes de salvar.'];
    }

    /** Regras que cruzam o formulário com o cadastro (só rodam se o básico passou). */
    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                // Uma vaga vazia já falha no required. Mostre também quantos indicados faltam.
                if ($this->intent() !== self::DRAFT && $validator->errors()->hasAny(['data.member_*', 'data.substitute_*'])) {
                    $members = DefenseRequestRules::members($this->input('type'), (array) $this->input('data'));
                    if ($message = DefenseRequestRules::nomineeError($members->count())) {
                        $validator->errors()->add('data.committee', $message);
                    }
                }

                return;
            }
            if (! ($student = $this->student())) {
                return;
            }

            // Resposta rápida; o DefenseRequestWorkflow confere de novo dentro do lock.
            $type = (string) $this->input('type');
            $data = (array) $this->input('data', []);
            $reviewing = $this->reviewing();
            $errors = match (true) {
                $this->intent() === self::DRAFT => $reviewing ? DefenseRequestRules::level($student, $type) : DefenseRequestRules::forDraft($this->user(), $student, $type),
                $reviewing !== null => DefenseRequestRules::forReview($student, $type, $data),
                default => DefenseRequestRules::forOpen($this->user(), $student, $type, $data),
            };
            foreach ($errors as [$attribute, $message]) {
                $validator->errors()->add($attribute, $message);
            }
            // A duplicata é conferida só no workflow, dentro da transação com lock.
        }];
    }

    // ---- contexto ---------------------------------------------------------------

    public function intent(): string
    {
        $intent = $this->input('intent', self::SEND);

        // Valor desconhecido: a regra acima recusa; até lá, vale o mais restrito.
        return is_string($intent) && isset(self::ABILITY[$intent]) ? $intent : self::SEND;
    }

    /** Age como o discente da defesa (e não como orientador ou coordenação). */
    public function isStudent(): bool
    {
        $reviewing = $this->reviewing();

        return $reviewing
            ? DefenseRequestPolicy::role($this->user(), $reviewing) === DefenseRequestPolicy::STUDENT
            : $this->user()->type === UserType::STUDENT && (! $this->user()->is_admin || in_array($this->input('student_user_id'), [null, $this->user()->id], false));
    }

    public function reviewing(): ?DefenseRequest
    {
        $route = $this->route('defense_request');

        return $route instanceof DefenseRequest ? $route : null;
    }

    /** Discente da solicitação: quem está logado, o escolhido pelo docente ou o da revisão. */
    public function student(): ?User
    {
        if (! $this->reviewing() && $this->isStudent()) {
            return $this->user();
        }

        $id = $this->reviewing() ? $this->reviewing()->student_user_id : $this->input('student_user_id');

        return $id ? User::find($id) : null;
    }
}
