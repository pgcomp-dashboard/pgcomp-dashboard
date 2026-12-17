<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AwardGrantingType;
use App\Models\AwardGrantor;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** CRUD, pela coordenação, das listas de nomes usadas nos prêmios (formas de concessão e concedentes). */
abstract class AwardOptionController extends Controller
{
    /** @return class-string<AwardGrantingType|AwardGrantor> */
    abstract protected function model(): string;

    public function index()
    {
        return response()->json([
            'data' => $this->model()::listed()->withCount('awards')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request)
    {
        return response()->json(['data' => $this->model()::create($this->validated($request))], 201);
    }

    public function update(Request $request, int $id)
    {
        $option = $this->model()::findOrFail($id);
        $option->update($this->validated($request, $id));

        return response()->json(['data' => $option]);
    }

    public function destroy(int $id)
    {
        $option = $this->model()::findOrFail($id);
        if ($option->awards()->exists()) {
            return response()->json([
                'message' => "Não é possível excluir “{$option->name}”, porque há prêmios que usam esse item.",
            ], 409);
        }

        $option->delete();

        return response()->noContent();
    }

    private function validated(Request $request, ?int $ignoreId = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:255', Rule::unique($this->model(), 'name')->ignore($ignoreId)],
        ]);
    }
}
