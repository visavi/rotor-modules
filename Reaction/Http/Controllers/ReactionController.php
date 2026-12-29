<?php

declare(strict_types=1);

namespace Modules\Reaction\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Reaction\Services\ReactionService;

class ReactionController extends Controller
{
    /**
     * Ставит или снимает реакцию
     */
    public function react(Request $request, ReactionService $reactions, #[CurrentUser] User $user): JsonResponse
    {
        $result = $reactions->react(
            $user,
            $request->input('type'),
            $request->integer('id'),
            $request->integer('reaction'),
            $request->integer('price'),
            $request->boolean('remove'),
        );

        if (! $result['success']) {
            return response()->json(['success' => false, 'message' => $result['message']], $result['status']);
        }

        $response = [
            'success' => true,
            'html'    => $reactions->render($result['post']),
        ];

        if ($result['paid']) {
            $response['message'] = __('reaction::reaction.paid', ['money' => plural($result['paid'], setting('moneyname'))]);
        }

        return response()->json($response);
    }
}
