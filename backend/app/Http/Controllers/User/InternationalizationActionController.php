<?php

namespace App\Http\Controllers\User;

use App\Enums\UserType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Internationalization\ActionRequest;
use App\Http\Resources\InternationalizationActionResource;
use App\Models\InternationalizationAction;
use App\Models\InternationalizationCategory;
use App\Models\User;
use App\Services\InternationalizationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Cadastro e edição de ações de internacionalização no portal.
 */
class InternationalizationActionController extends Controller
{
    public function __construct(private InternationalizationService $service) {}

    public function categories()
    {
        return response()->json([
            'data' => InternationalizationCategory::orderBy('id')->get(['id', 'name']),
        ]);
    }

    public function index(Request $request)
    {
        $user = $request->user();
        $actions = InternationalizationAction::with('category', 'files')
            ->when(! $this->canEditAnyAction($user), fn ($query) => $query->ofUser($user->id))
            ->orderByDesc('start_date')
            ->orderByDesc('id')
            ->get();

        return InternationalizationActionResource::collection($actions);
    }

    public function store(ActionRequest $request)
    {
        $action = $this->service->create(
            $request->safe()->except(['files', 'remove_files']),
            $request->user()->id,
            $request->file('files', []),
        );

        return (new InternationalizationActionResource($action))->response()->setStatusCode(201);
    }

    /** Atualiza via POST porque o PHP não lê multipart em PUT. */
    public function update(ActionRequest $request, InternationalizationAction $internationalizationAction)
    {
        $user = $request->user();
        if (! $this->canEditAnyAction($user) && $internationalizationAction->user_id !== $user->id) {
            return $this->ownershipDenied();
        }

        $updated = $this->service->update(
            $internationalizationAction,
            $request->safe()->except(['files', 'remove_files']),
            $request->file('files', []),
            $request->input('remove_files', []),
        );

        return new InternationalizationActionResource($updated);
    }

    public function destroy(Request $request, InternationalizationAction $internationalizationAction)
    {
        if ($internationalizationAction->user_id !== $request->user()->id) {
            return $this->ownershipDenied();
        }

        $this->service->delete($internationalizationAction);

        return response()->json(['message' => 'Ação excluída com sucesso']);
    }

    public function file(Request $request, InternationalizationAction $internationalizationAction, string $slot)
    {
        if ($internationalizationAction->user_id !== $request->user()->id) {
            return $this->ownershipDenied();
        }

        return $this->service->download($internationalizationAction, $slot);
    }

    private function canEditAnyAction(User $user): bool
    {
        return $user->is_admin || ($user->type === UserType::PROFESSOR && $user->is_approved);
    }

    private function ownershipDenied(): JsonResponse
    {
        return response()->json([
            'errors' => [['description' => 'Esta ação pertence a outro usuário.']],
        ], 403);
    }
}
