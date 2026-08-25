<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Order;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class PayWayController extends Controller
{
    /**
     * Create ABA PayWay payment and return QR data to React.
     */
    public function createPayment(Request $request)
    {
        $validated = $request->validate([
            'order_id' => ['required', 'integer', 'exists:orders,id'],
        ]);

        $order = Order::findOrFail($validated['order_id']);

        /*
        |--------------------------------------------------------------------------
        | Security: Make sure the order belongs to the logged-in user.
        |--------------------------------------------------------------------------
        |
        | Uncomment/change this depending on your Order model.
        |
        */

        /*
        if (
            $request->user() &&
            $order->user_id !== $request->user()->id
        ) {
            return response()->json([
                'message' => 'You are not allowed to pay for this order.',
            ], 403);
        }
        */

        /*
        |--------------------------------------------------------------------------
        | Prevent paying the same order twice
        |--------------------------------------------------------------------------
        */

        if ($order->payment_status === 'paid') {
            return response()->json([
                'message' => 'This order has already been paid.',
                'order_id' => $order->id,
            ], 422);
        }

        /*
        |--------------------------------------------------------------------------
        | Validate ABA configuration
        |--------------------------------------------------------------------------
        */

        $merchantId = config('payway.merchant_id');
        $apiKey = config('payway.api_key');

        if (empty($merchantId) || empty($apiKey)) {
            Log::error('ABA PayWay configuration is missing.');

            return response()->json([
                'message' => 'Payment gateway is not configured correctly.',
            ], 500);
        }

        /*
        |--------------------------------------------------------------------------
        | Generate unique ABA transaction ID
        |--------------------------------------------------------------------------
        */

        // ABA accepts transaction IDs no longer than 25 characters.
        // Base-36 keeps the timestamp short while the random suffix protects
        // against two payment attempts in the same second.
        $tranId = 'PW-' .
            $order->id .
            '-' .
            base_convert((string) now()->timestamp, 10, 36) .
            '-' .
            Str::upper(Str::random(3));

        /*
        |--------------------------------------------------------------------------
        | Amount
        |--------------------------------------------------------------------------
        |
        | Always use amount from database.
        | Never trust the amount sent from React.
        |
        */

        $amount = number_format(
            (float) $order->total,
            2,
            '.',
            ''
        );

        if ((float) $amount < 0.01) {
            return response()->json([
                'message' => 'The order total must be at least USD 0.01 for ABA PayWay.',
            ], 422);
        }

        /*
        |--------------------------------------------------------------------------
        | Customer information
        |--------------------------------------------------------------------------
        */

        $user = $request->user();

        $fullName = $user?->name ?? 'Customer';

        $nameParts = preg_split(
            '/\s+/',
            trim($fullName),
            2
        );

        $firstname = $nameParts[0] ?? 'Customer';
        $lastname = $nameParts[1] ?? '';

        /*
        |--------------------------------------------------------------------------
        | URLs
        |--------------------------------------------------------------------------
        */

        $frontendUrl = rtrim(
            config('app.frontend_url', env('FRONTEND_URL', 'http://localhost:5173')),
            '/'
        );

        /*
        |--------------------------------------------------------------------------
        | PayWay request data
        |--------------------------------------------------------------------------
        */

        $data = [
            'req_time' => now('UTC')->format('YmdHis'),
            'merchant_id' => $merchantId,
            'tran_id' => $tranId,

            'firstname' => $firstname,
            'lastname' => $lastname,
            'email' => $user?->email ?? '',
            'phone' => '',

            'type' => 'purchase',
            'payment_option' => 'abapay',

            'items' => json_encode([
                [
                    'name' => "Order #{$order->id}",
                    'quantity' => 1,
                    'price' => $amount,
                ],
            ], JSON_UNESCAPED_UNICODE),

            'shipping' => '0',

            'amount' => $amount,
            'currency' => 'USD',

            /*
            |--------------------------------------------------------------------------
            | ABA callback/webhook URL
            |--------------------------------------------------------------------------
            |
            | This must be publicly accessible by ABA.
            |
            */

            'return_url' => route('payway.callback'),

            'cancel_url' => $frontendUrl .
                '/payment/cancel?order_id=' .
                $order->id,

            'skip_success_page' => '1',

            'continue_success_url' => $frontendUrl .
                '/payment/success?order_id=' .
                $order->id,

            'return_params' => json_encode([
                'order_id' => $order->id,
            ]),
        ];

        /*
        |--------------------------------------------------------------------------
        | Remove empty optional values
        |--------------------------------------------------------------------------
        |
        | Important:
        | The hash must be generated from exactly the same fields and
        | values sent to ABA.
        |
        */

        $data = array_filter(
            $data,
            fn($value) =>
            $value !== null &&
                $value !== ''
        );

        /*
        |--------------------------------------------------------------------------
        | Generate ABA PayWay hash
        |--------------------------------------------------------------------------
        |
        | ABA signs a fixed field sequence, not the PHP request-array order.
        | Missing optional fields contribute an empty string.
        |
        */

        $hashFields = [
            'req_time', 'merchant_id', 'tran_id', 'amount', 'items',
            'shipping', 'firstname', 'lastname', 'email', 'phone', 'type',
            'payment_option', 'return_url', 'cancel_url',
            'continue_success_url', 'return_deeplink', 'currency',
            'custom_fields', 'return_params', 'payout', 'lifetime',
            'additional_params', 'google_pay_token', 'skip_success_page',
        ];

        $beforeHash = implode('', array_map(
            fn (string $field) => (string) ($data[$field] ?? ''),
            $hashFields
        ));

        $data['hash'] = base64_encode(
            hash_hmac(
                'sha512',
                $beforeHash,
                $apiKey,
                true
            )
        );

        /*
        |--------------------------------------------------------------------------
        | Get ABA API URL
        |--------------------------------------------------------------------------
        */

        $paymentUrl =
            config('payway.environment') === 'production'
            ? config('payway.production_url')
            : config('payway.sandbox_url');

        try {
            /*
            |--------------------------------------------------------------------------
            | Send request from Laravel to ABA
            |--------------------------------------------------------------------------
            */

            $abaResponse = Http::asForm()
                ->timeout(30)
                ->post(
                    $paymentUrl,
                    $data
                );

            $responseData = $abaResponse->json();

            /*
            |--------------------------------------------------------------------------
            | Log response for debugging
            |--------------------------------------------------------------------------
            */

            Log::info(
                'ABA PayWay create payment response',
                [
                    'order_id' => $order->id,
                    'tran_id' => $tranId,
                    'http_status' => $abaResponse->status(),
                    'aba_status' => $responseData['status'] ?? null,
                ]
            );

            /*
            |--------------------------------------------------------------------------
            | Handle HTTP/API errors
            |--------------------------------------------------------------------------
            */

            if (!$abaResponse->successful()) {
                Log::error(
                    'ABA PayWay HTTP error',
                    [
                        'order_id' => $order->id,
                        'tran_id' => $tranId,
                        'response' => $responseData,
                    ]
                );

                return response()->json([
                    'message' =>
                    $responseData['status']['message']
                        ?? 'ABA payment gateway returned an error.',

                    'status' =>
                    $responseData['status']
                        ?? null,
                ], 422);
            }

            /*
            |--------------------------------------------------------------------------
            | Check ABA response code
            |--------------------------------------------------------------------------
            |
            | Successful response:
            | status.code = "00"
            |
            */

            $abaCode =
                (string) ($responseData['status']['code'] ?? '');

            if ($abaCode !== '00') {
                return response()->json([
                    'message' =>
                    $responseData['status']['message']
                        ?? 'Failed to create ABA payment.',

                    'status' =>
                    $responseData['status']
                        ?? null,
                ], 422);
            }

            /*
            |--------------------------------------------------------------------------
            | Save transaction to order
            |--------------------------------------------------------------------------
            */

            $order->update([
                'transaction_id' => $tranId,
                'payment_status' => 'pending',
            ]);

            /*
            |--------------------------------------------------------------------------
            | Return QR response to React
            |--------------------------------------------------------------------------
            */

            return response()->json([
                'message' => 'ABA payment created successfully.',
                'data' => [
                    'order_id' => $order->id,
                    'tran_id' =>
                    $responseData['status']['tran_id']
                        ?? $tranId,

                    'qrString' =>
                    $responseData['qrString']
                        ?? null,

                    'qrImage' =>
                    $responseData['qrImage']
                        ?? null,

                    'abapay_deeplink' =>
                    $responseData['abapay_deeplink']
                        ?? null,

                    'app_store' =>
                    $responseData['app_store']
                        ?? null,

                    'play_store' =>
                    $responseData['play_store']
                        ?? null,

                    'description' =>
                    $responseData['description']
                        ?? null,

                    'status' =>
                    $responseData['status']
                        ?? null,
                ],
            ], 200);
        } catch (\Throwable $e) {
            Log::error(
                'ABA PayWay create payment exception',
                [
                    'order_id' => $order->id,
                    'tran_id' => $tranId,
                    'message' => $e->getMessage(),
                ]
            );

            return response()->json([
                'message' =>
                'Unable to connect to ABA payment gateway.',
            ], 500);
        }
    }

    /**
     * Check payment status.
     *
     * React calls this endpoint every 5 seconds.
     */
    public function checkPayment(Request $request)
    {
        $validated = $request->validate([
            'tran_id' => [
                'required',
                'string',
            ],
        ]);

        $order = Order::where(
            'transaction_id',
            $validated['tran_id']
        )->first();

        if (!$order) {
            return response()->json([
                'message' => 'Order not found.',
            ], 404);
        }

        /*
        |--------------------------------------------------------------------------
        | Optional security check
        |--------------------------------------------------------------------------
        */

        /*
        if (
            $request->user() &&
            $order->user_id !== $request->user()->id
        ) {
            return response()->json([
                'message' => 'Unauthorized.',
            ], 403);
        }
        */

        return response()->json([
            'paid' =>
            $order->payment_status === 'paid',

            'payment_status' =>
            $order->payment_status,

            'order_id' =>
            $order->id,

            'transaction_id' =>
            $order->transaction_id,
        ]);
    }

    /**
     * ABA PayWay callback/webhook.
     *
     * ABA sends payment result to this URL.
     */
    public function callback(Request $request)
    {
        /*
        |--------------------------------------------------------------------------
        | Get request data
        |--------------------------------------------------------------------------
        */

        $payload = $request->all();

        /*
        |--------------------------------------------------------------------------
        | Some providers may send JSON.
        |--------------------------------------------------------------------------
        */

        if (empty($payload)) {
            $payload = $request->json()->all();
        }

        Log::info(
            'ABA PayWay callback received',
            [
                'payload' => $payload,
            ]
        );

        /*
        |--------------------------------------------------------------------------
        | Get ABA signature
        |--------------------------------------------------------------------------
        */

        $receivedSignature =
            $request->header(
                'X-PAYWAY-HMAC-SHA512'
            );

        if (empty($receivedSignature)) {
            Log::warning(
                'ABA callback missing signature',
                [
                    'payload' => $payload,
                ]
            );

            return response()->json([
                'message' => 'Missing signature.',
            ], 401);
        }

        /*
        |--------------------------------------------------------------------------
        | Verify callback signature
        |--------------------------------------------------------------------------
        |
        | Exclude signature/hash fields from the payload before creating
        | the expected signature.
        |
        */

        $hashData = $payload;

        unset(
            $hashData['hash'],
            $hashData['signature']
        );

        /*
        |--------------------------------------------------------------------------
        | Sort fields for callback verification
        |--------------------------------------------------------------------------
        */

        ksort($hashData);

        $beforeHash = '';

        foreach ($hashData as $value) {
            if (is_array($value)) {
                $value = json_encode(
                    $value,
                    JSON_UNESCAPED_UNICODE
                );
            }

            $beforeHash .= (string) $value;
        }

        $expectedSignature = base64_encode(
            hash_hmac(
                'sha512',
                $beforeHash,
                config('payway.api_key'),
                true
            )
        );

        /*
        |--------------------------------------------------------------------------
        | Verify signature
        |--------------------------------------------------------------------------
        */

        if (
            !hash_equals(
                $expectedSignature,
                $receivedSignature
            )
        ) {
            Log::warning(
                'Invalid ABA PayWay callback signature',
                [
                    'tran_id' =>
                    $payload['tran_id']
                        ?? null,
                ]
            );

            return response()->json([
                'message' => 'Invalid signature.',
            ], 401);
        }

        /*
        |--------------------------------------------------------------------------
        | Find order
        |--------------------------------------------------------------------------
        */

        $tranId =
            $payload['tran_id'] ?? null;

        if (!$tranId) {
            return response()->json([
                'message' =>
                'Transaction ID is missing.',
            ], 422);
        }

        $order = Order::where(
            'transaction_id',
            $tranId
        )->first();

        if (!$order) {
            Log::warning(
                'ABA callback order not found',
                [
                    'tran_id' => $tranId,
                ]
            );

            return response()->json([
                'message' => 'Order not found.',
            ], 404);
        }

        /*
        |--------------------------------------------------------------------------
        | Prevent changing an already-paid order
        |--------------------------------------------------------------------------
        */

        if ($order->payment_status === 'paid') {
            return response()->json([
                'message' => 'Payment already processed.',
            ]);
        }

        /*
        |--------------------------------------------------------------------------
        | Determine payment result
        |--------------------------------------------------------------------------
        |
        | Keep this mapping aligned with the ABA callback payload you
        | receive in your logs.
        |
        */

        $paymentStatus =
            (string) (
                $payload['status']
                ?? $payload['status_code']
                ?? ''
            );

        /*
        |--------------------------------------------------------------------------
        | Success
        |--------------------------------------------------------------------------
        */

        if (
            in_array(
                $paymentStatus,
                ['0', '00'],
                true
            )
        ) {
            $order->update([
                'payment_status' => 'paid',

                'payment_reference' =>
                $payload['apv']
                    ?? $payload['approval_code']
                    ?? $payload['reference_no']
                    ?? null,
            ]);

            Log::info(
                'ABA payment completed',
                [
                    'order_id' => $order->id,
                    'tran_id' => $tranId,
                ]
            );

            return response()->json([
                'message' =>
                'Payment processed successfully.',
            ]);
        }

        /*
        |--------------------------------------------------------------------------
        | Failed
        |--------------------------------------------------------------------------
        */

        $order->update([
            'payment_status' => 'failed',
        ]);

        Log::warning(
            'ABA payment failed',
            [
                'order_id' => $order->id,
                'tran_id' => $tranId,
                'status' => $paymentStatus,
            ]
        );

        return response()->json([
            'message' =>
            'Payment failed.',
        ]);
    }
}
