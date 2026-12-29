<?php

declare(strict_types=1);

namespace Modules\Reaction\Http\Controllers\Admin;

use App\Http\Controllers\Admin\AdminController;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Modules\Reaction\Http\Requests\ReactionRequest;
use Modules\Reaction\Http\Requests\ReactionsRequest;
use Modules\Reaction\Models\Reaction;

class ReactionPanelController extends AdminController
{
    /**
     * Набор реакций
     */
    public function index(): View
    {
        $reactions = Reaction::query()->orderBy('sort')->orderBy('id')->get();

        return view('reaction::admin/index', compact('reactions'));
    }

    /**
     * Добавляет реакцию в конец набора
     */
    public function store(ReactionRequest $request): RedirectResponse
    {
        Reaction::query()->create([
            ...$request->validated(),
            'sort' => (int) Reaction::query()->max('sort') + 1,
        ]);

        return redirect()->route('reaction.admin.index')
            ->with('success', __('reaction::reaction.added'));
    }

    /**
     * Сохраняет весь набор
     */
    public function update(ReactionsRequest $request): RedirectResponse
    {
        $items = $request->validated('items');
        $order = array_flip(array_map(intval(...), explode(',', $request->validated('order'))));

        DB::transaction(static function () use ($items, $order): void {
            foreach (Reaction::query()->findMany(array_keys($items)) as $reaction) {
                // Не попавшие в порядок — в конец
                $reaction->update([...$items[$reaction->id], 'sort' => ($order[$reaction->id] ?? count($order)) + 1]);
            }
        });

        // Кеш мог прочитать старый набор до фиксации транзакции
        clearCache('reactions');

        return redirect()->route('reaction.admin.index')
            ->with('success', __('reaction::reaction.saved'));
    }

    /**
     * Удаляет реакцию
     */
    public function delete(int $id): JsonResponse
    {
        Reaction::query()->findOrFail($id)->delete();
        clearCache('reactions');

        return response()->json(['success' => true, 'message' => __('reaction::reaction.deleted')]);
    }
}
