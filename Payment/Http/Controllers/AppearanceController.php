<?php

declare(strict_types=1);

namespace Modules\Payment\Http\Controllers;

use App\Http\Controllers\Controller;
use Exception;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Log;
use Modules\Payment\Requests\AppearanceRequest;
use Modules\Payment\Services\OrderService;
use Modules\Payment\Services\PaymentService;

class AppearanceController extends Controller
{
    /**
     * Конструктор
     */
    public function __construct(
        private readonly PaymentService $paymentService,
        private readonly OrderService $orderService,
    ) {
        // Выключенная покупка отвечает 404 раньше валидации формы
        $this->middleware(function ($request, $next) {
            if ($this->paymentService->getAppearancePrice((string) $request->route('type')) <= 0) {
                abort(404);
            }

            return $next($request);
        });
    }

    /**
     * Оплата статуса или цвета ника
     */
    public function pay(AppearanceRequest $request): RedirectResponse
    {
        $type = $request->type();
        $validated = $request->validated();

        try {
            $order = $this->orderService->createOrder([
                'type'        => $type,
                'value'       => $validated[$type],
                'email'       => $request->email(),
                'description' => __('payment::payments.appearance.order_' . $type, ['value' => $validated[$type]]),
                'prices'      => [
                    'total' => $this->paymentService->getAppearancePrice($type),
                ],
            ]);

            return redirect()->away($this->paymentService->startPayment($order));
        } catch (Exception $e) {
            Log::error($e->getMessage());

            return redirect('settings#tab-appearance')
                ->withInput()
                ->withErrors($e->getMessage());
        }
    }
}
