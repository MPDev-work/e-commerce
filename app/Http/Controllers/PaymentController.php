<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\Payment;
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

        if (!config('services.bakong.token')) {
            return response()->json(['message' => 'Payment gateway not configured yet'], 503);
        }

        $individualInfo = new IndividualInfo(
            bakongAccountID: config('services.bakong.account_id'),
            merchantName: config('services.bakong.merchant_name'),
            merchantCity: config('services.bakong.merchant_city'),
            currency: KHQRData::CURRENCY_USD,
            amount: (float) $order->total,
            expirationTimestamp: strval(floor(microtime(true) * 1000) + (10 * 60 * 1000)), // expires in 10 minutes
        );

        // Note: generateIndividual is a STATIC method — no token needed to generate a QR
        $result = BakongKHQR::generateIndividual($individualInfo);

        if ($result->status['code'] !== 0) {
            return response()->json(['message' => 'Failed to generate QR code'], 500);
        }

        $payment = Payment::create([
            'order_id' => $order->id,
            'amount' => $order->total,
            'currency' => 'USD',
            'md5' => $result->data['md5'],
            'qr_string' => $result->data['qr'],
            'status' => 'pending',
        ]);

        return response()->json([
            'payment_id' => $payment->id,
            'qr_string' => $payment->qr_string,
            'md5' => $payment->md5,
        ], 201);
    }

    public function checkStatus(Payment $payment, TelegramService $telegram)
    {
        if ($payment->status === 'paid') {
            return response()->json(['status' => 'paid']);
        }

        // checkTransactionByMD5 requires a token — instantiate with it
        $bakongKhqr = new BakongKHQR(config('services.bakong.token'));
        $result = $bakongKhqr->checkTransactionByMD5($payment->md5);

        if ($result['responseCode'] === 0) {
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
}
