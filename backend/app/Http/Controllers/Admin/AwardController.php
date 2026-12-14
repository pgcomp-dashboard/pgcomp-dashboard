<?php

namespace App\Http\Controllers\Admin;

use App\Enums\AwardStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Award\AwardRequest;
use App\Http\Resources\AwardCandidateResource;
use App\Http\Resources\AwardResource;
use App\Models\Award;
use App\Models\User;
use App\Services\AwardReviewService;
use App\Services\AwardService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Gestão de todos os prêmios pela coordenação. O cadastro é feito pelos
 * próprios usuários em User\AwardController.
 */
class AwardController extends Controller
{
    public function __construct(private AwardService $service, private AwardReviewService $review)
    {
    }

    /** Todos os prêmios, com estado e origem; ?status=to_review|confirmed filtra pelo estado (CA-71). */
    public function index(Request $request)
    {
        $status = $request->validate(['status' => ['nullable', Rule::enum(AwardStatus::class)]])['status'] ?? null;

        $awards = Award::with('category', 'user', 'winners')
            ->when($status, fn ($q) => $q->where('status', $status))
            ->orderByDesc('year')
            ->orderByDesc('id')
            ->get();

        return AwardResource::collection($awards);
    }

    public function show(Award $award)
    {
        return new AwardResource($award->load('category', 'user', 'winners'));
    }

    /**
     * Atualiza via POST porque o PHP não lê multipart em PUT.
     */
    public function update(AwardRequest $request, Award $award)
    {
        $updated = $this->service->update(
            $award,
            $request->safe()->except(['attachment', 'remove_attachment']),
            $request->file('attachment'),
            $request->boolean('remove_attachment'),
            $request->boolean('confirm_similar'),
        );

        return new AwardResource($updated);
    }

    public function destroy(Award $award)
    {
        $this->service->delete($award);

        return response()->noContent();
    }

    /** Descarta um prêmio a revisar de qualquer pessoa (CA-79, CA-81). */
    public function discard(Award $award)
    {
        $this->review->discard($award);

        return response()->noContent();
    }

    /**
     * "É este prêmio?" pela coordenação (CA-83). Com ?user_id, os candidatos daquele premiado
     * vinculado; sem ele, os de todos os premiados vinculados do prêmio a revisar.
     */
    public function candidates(Request $request, Award $award)
    {
        $people = $request->filled('user_id')
            ? [$this->linkedWinnerOf($award, $request->validate(['user_id' => ['integer']])['user_id'])]
            : $award->winners()->whereNotNull('user_id')->with('user')->get()->pluck('user')->filter();

        return AwardCandidateResource::collection($this->review->candidatesFor($award, $people));
    }

    /** "É este" em nome de um premiado vinculado do prêmio a revisar (user_id obrigatório) (CA-84 a CA-87). */
    public function includeInCandidate(Request $request, Award $award, Award $candidate)
    {
        $userId = $request->validate(['user_id' => ['required', 'integer']])['user_id'];

        return new AwardResource($this->review->include($award, $candidate, $this->linkedWinnerOf($award, $userId)));
    }

    public function attachment(Award $award)
    {
        return $this->service->download($award);
    }

    private function linkedWinnerOf(Award $award, int $userId): User
    {
        $user = User::find($userId);
        if (! $user || ! $award->hasLinkedWinner($user)) {
            throw ValidationException::withMessages(['user_id' => 'A pessoa não é premiada vinculada neste prêmio.']);
        }

        return $user;
    }
}
