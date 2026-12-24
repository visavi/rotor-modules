<?php

declare(strict_types=1);

namespace Modules\Payment\Http\Controllers;

use App\Http\Controllers\Controller;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Payment\Models\Order;
use Modules\Payment\Services\OrderService;
use Modules\Payment\Services\PaymentService;
use Modules\Payment\Services\YooKassaService;

class PaymentController extends Controller
{
    /**
     * Конструктор
     */
    public function __construct(
        private readonly YooKassaService $yooKassaService,
        private readonly PaymentService $paymentService,
        private readonly OrderService $orderService,
    ) {
        //
    }

    /**
     * Webhook
     */
    public function webhook(Request $request): Response
    {
        $paymentId = $request->input('object.id');

        if (! is_string($paymentId) || strlen($paymentId) > 36 || ! $request->has('event')) {
            Log::warning('YooKassa webhook: Invalid webhook data');

            return response()->noContent(400);
        }

        $order = $this->orderService->findByPayment($paymentId);
        if (! $order) {
            Log::warning('YooKassa webhook: Order not found', ['payment_id' => $paymentId]);

            return response()->noContent(200);
        }

        try {
            $payment = $this->yooKassaService->getPaymentInfo($order->payment_id);
            $status = $payment['status'] ?? null;

            if ($status === YooKassaService::SUCCEEDED) {
                // Блокировка строки: ЮКасса шлёт уведомление повторно, и два одновременных
                // запроса иначе оба увидят неоплаченный заказ и выполнят его дважды
                DB::transaction(function () use ($order, $status) {
                    $order = Order::query()->lockForUpdate()->findOrFail($order->id);

                    if ($order->status === YooKassaService::SUCCEEDED) {
                        return;
                    }

                    $this->paymentService->fulfill($order);

                    $order->update(['status' => $status]);
                });
            }

            if ($status === YooKassaService::CANCELED) {
                $order->update(['status' => $status]);
            }
        } catch (Exception $e) {
            Log::error($e->getMessage());

            return response()->noContent(400);
        }

        return response()->noContent(200);
    }
}
