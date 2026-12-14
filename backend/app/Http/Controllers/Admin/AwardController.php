<?php

namespace App\Http\Controllers\Admin;

use App\Enums\AwardStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Award\AwardRequest;
use App\Http\Resources\AwardResource;
use App\Models\Award;
use App\Services\AwardService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Gestão de todos os prêmios pela coordenação. O cadastro é feito pelos
 * próprios usuários em User\AwardController.
 */
class AwardController extends Controller
{
    public function __construct(private AwardService $service)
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

    public function attachment(Award $award)
    {
        return $this->service->download($award);
    }
}
