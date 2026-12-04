<?php

namespace App\Http\Controllers\User;

use App\Domain\DefenseRequests\CommitteeMember;
use App\Domain\DefenseRequests\ExternalMembers;
use App\Http\Controllers\Controller;
use App\Models\DefenseRequest;
use App\Support\Orcid;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** "Pronto" no wizard de banca: guarda a pessoa digitada à mão, mesmo que a solicitação não seja enviada. */
class ExternalMemberController extends Controller
{
    public function store(Request $request, ExternalMembers $externalMembers)
    {
        $response = Gate::inspect('create', DefenseRequest::class);
        if ($response->denied()) {
            return response()->json(['errors' => [['description' => $response->message()]]], 403);
        }

        $values = $request->validate(
            CommitteeMember::personRules(required: true) + ['external_member_id' => ['nullable', 'integer']],
            [],
            ['name' => 'nome', 'affiliation' => 'afiliação', 'lattes' => 'Lattes', 'email' => 'e-mail', 'orcid' => 'ORCID'],
        );
        if (empty($values['lattes']) && ! Orcid::normalize($values['orcid'] ?? null)) {
            throw ValidationException::withMessages(['lattes' => CommitteeMember::MISSING_PROFILE]);
        }
        $result = $externalMembers->save($request->user(), $values);

        return response()->json([
            'data' => ['outcome' => $result['outcome'], 'external_member_id' => $result['member']?->id],
        ], $result['outcome'] === ExternalMembers::CREATED ? 201 : 200);
    }
}
