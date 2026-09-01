<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\Payment;
use App\Services\OrderCancellationService;
use App\Services\TelegramService;
use Illuminate\Http\Request;
use KHQR\BakongKHQR;
use KHQR\Helpers\KHQRData;
use KHQR\Models\IndividualInfo;

class PaymentController extends Controller
{
    public function generate(Request $request, Order $order)
    {
        if ($order->user_id !== $request->user()->id) {
            abort(403);
        }

        $token = config('services.bakong.token');
        $accountId = config('services.bakong.account_id');

        if (!$token || !$accountId) {
            return response()->json([
                'message' => 'Bakong payment configuration is missing'
            ], 503);
        }

        $amount = round((float) $order->total, 2);

        if ($amount <= 0) {
            return response()->json([
                'message' => 'Invalid order amount'
            ], 422);
        }

        $existing = $order->payments()
            ->where('status', 'pending')
            ->where('expires_at', '>', now())
            ->latest()
            ->first();

        if ($existing) {
            return response()->json([
                'payment_id' => $existing->id,
                'qr_string' => $existing->qr_string,
                'md5' => $existing->md5,
                'expires_at' => $existing->expires_at,
            ]);
        }

        $expirationTimestamp = (string) (
            now()->addMinutes(10)->valueOf()
        );

        $individualInfo = new IndividualInfo(
            bakongAccountID: $accountId,
            merchantName: config('services.bakong.merchant_name', 'My Store'),
            merchantCity: config('services.bakong.merchant_city', 'Phnom Penh'),
            currency: KHQRData::CURRENCY_USD,
            amount: $amount,
            expirationTimestamp: $expirationTimestamp,
        );

        $result = BakongKHQR::generateIndividual($individualInfo);

        if (
            !isset($result->status['code']) ||
            $result->status['code'] !== 0 ||
            empty($result->data['qr']) ||
            empty($result->data['md5'])
        ) {
            return response()->json([
                'message' => 'Failed to generate KHQR code',
                'bakong_response' => $result,
            ], 500);
        }

        $payment = Payment::create([
            'order_id' => $order->id,
            'method' => 'khqr',
            'amount' => $amount,
            'currency' => 'USD',
            'md5' => $result->data['md5'],
            'qr_string' => $result->data['qr'],
            'status' => 'pending',
            'expires_at' => now()->addMinutes(10),
        ]);

        return response()->json([
            'payment_id' => $payment->id,
            'qr_string' => $payment->qr_string,
            'md5' => $payment->md5,
            'expires_at' => $payment->expires_at,
        ], 201);
    }

    public function checkStatus(
        Payment $payment,
        TelegramService $telegram,
        OrderCancellationService $orderCancellation
    )
    {
        if ($payment->order->user_id !== request()->user()->id) {
            abort(403);
        }

        if ($payment->status === 'paid') {
            return response()->json(['status' => 'paid']);
        }

        if ($payment->expires_at?->isPast()) {
            if ($payment->status !== 'expired') {
                $payment->update(['status' => 'expired']);
            }

            $this->restoreOrderIfNoActivePayment($payment, $orderCancellation);

            return response()->json(['status' => 'expired']);
        }

        if ($payment->status !== 'pending') {
            return response()->json(['status' => $payment->status]);
        }
        $bakongKhqr = new BakongKHQR(config('services.bakong.token'));
        $result = $bakongKhqr->checkTransactionByMD5($payment->md5);

        if (($result['responseCode'] ?? null) === 0) {
            $payment->update([
                'status' => 'paid',
                'paid_at' => now(),
            ]);

            $payment->order->update(['status' => 'paid']);

            $telegram->send(
                "✅ <b>Payment Received (KHQR)</b>\n" .
                    "Order #{$payment->order_id}\n" .
                    "Amount: \${$payment->amount}"
            );
        }

        return response()->json(['status' => $payment->fresh()->status]);
    }

    public function cancel(
        Request $request,
        Payment $payment,
        OrderCancellationService $orderCancellation
    )
    {
        if ($payment->order->user_id !== $request->user()->id) {
            abort(403);
        }

        if ($payment->status === 'paid') {
            return response()->json([
                'message' => 'A paid payment cannot be cancelled.',
            ], 422);
        }

        if ($payment->status === 'pending') {
            $payment->update(['status' => 'cancelled']);
        }

        $this->restoreOrderIfNoActivePayment($payment, $orderCancellation);

        return response()->json(['status' => $payment->fresh()->status]);
    }

    private function restoreOrderIfNoActivePayment(
        Payment $payment,
        OrderCancellationService $orderCancellation
    ): void {
        $hasActivePayment = $payment->order->payments()
            ->where('status', 'pending')
            ->where('expires_at', '>', now())
            ->exists();

        if (! $hasActivePayment) {
            $orderCancellation->cancelPendingOrder($payment->order);
        }
    }
}
