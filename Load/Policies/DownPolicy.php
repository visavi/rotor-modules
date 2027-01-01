<?php

declare(strict_types=1);

namespace Modules\Load\Policies;

use App\Models\User;
use Illuminate\Auth\Access\Response;
use Modules\Load\Models\Down;

/**
 * Права на загрузки на сайте и в API: администрация правит чужое в админке
 */
class DownPolicy
{
    /**
     * Непроверенная загрузка — со страницей и файлами — открыта только автору и администрации
     */
    public function view(?User $user, Down $down): Response
    {
        return $down->active || $user?->isAdmin(User::ADMIN) || ($user && $down->user_id === $user->id)
            ? Response::allow()
            : Response::deny(__('load::loads.down_not_verified'));
    }

    /**
     * Файлы платной загрузки — после покупки, 18+ — после подтверждения возраста,
     * автору и администрации сразу
     */
    public function download(?User $user, Down $down): Response
    {
        $view = $this->view($user, $down);

        return match (true) {
            $view->denied()        => $view,
            $down->isAdultHidden() => Response::deny(__('main.adult_hidden')),
            $down->isLocked($user) => Response::deny(__('load::loads.purchase_required')),
            default                => Response::allow(),
        };
    }

    /**
     * Цену автор меняет и у проверенной загрузки, пока платные загрузки включены
     */
    public function price(User $user, Down $down): Response
    {
        return match (true) {
            $down->user_id !== $user->id => Response::deny(__('ajax.record_not_author')),
            ! setting('down_paid')       => Response::deny(__('load::loads.paid_disabled')),
            default                      => Response::allow(),
        };
    }

    /**
     * Приём загрузок может быть закрыт настройкой — кроме администрации
     */
    public function create(User $user): Response
    {
        return $user->isAdmin() || setting('downupload')
            ? Response::allow()
            : Response::deny(__('load::loads.down_closed'));
    }

    /**
     * Автор правит свою загрузку, пока её не проверил модератор, а без модерации — всегда
     */
    public function update(User $user, Down $down): Response
    {
        return match (true) {
            $down->user_id !== $user->id                => Response::deny(__('ajax.record_not_author')),
            $down->active && setting('down_moderation') => Response::deny(__('load::loads.down_verified')),
            default                                     => Response::allow(),
        };
    }
}
