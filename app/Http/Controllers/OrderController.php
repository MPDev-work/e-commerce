<?php

namespace App\Http\Controllers;

use App\Models\Order;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Services\OrderCancellationService;
use App\Services\TelegramService;

class OrderController extends Controller
{
    public function index(Request $request)
    {
        return response()->json(
            $request->user()->orders()->with('items.product', 'address', 'payments')->latest()->get()
        );
    }
    public function show(Request $request, Order $order)
    {
        if ($order->user_id !== $request->user()->id) {
            abort(403, 'Forbidden');
        }

        return response()->json($order->load('items.product', 'address', 'payments'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'address_id' => 'required|exists:addresses,id',
        ]);

        $user = $request->user();
        $address = $user->addresses()->findOrFail($validated['address_id']);
        $cart = $user->cart()->with('items.product')->first();

        if (!$cart || $cart->items->isEmpty()) {
            return response()->json(['message' => 'Your cart is empty'], 422);
        }

        foreach ($cart->items as $item) {
            if ($item->product->stock < $item->quantity) {
                return response()->json([
                    'message' => "Not enough stock for {$item->product->name}",
                ], 422);
            }
        }

        $order = DB::transaction(function () use ($cart, $user, $address) {
            $total = $cart->items->sum(fn($item) => $item->product->price * $item->quantity);

            $order = $user->orders()->create([
                'address_id' => $address->id,
                'status' => 'pending',
                'total' => $total,
            ]);

            foreach ($cart->items as $item) {
                $order->items()->create([
                    'product_id' => $item->product_id,
                    'product_name' => $item->product->name,
                    'quantity' => $item->quantity,
                    'price' => $item->product->price,
                ]);

                $item->product->decrement('stock', $item->quantity);
            }

            $cart->items()->delete();

            return $order;
        });

        return response()->json($order->load('items.product', 'address'), 201);
    }

    public function adminIndex(Request $request)
    {
        $query = Order::with('user', 'items.product', 'address')->latest();

        if ($request->has('status')) {
            $query->where('status', $request->status);
        }

        return response()->json($query->paginate(20));
    }
    public function updateStatus(
        Request $request,
        Order $order,
        TelegramService $telegram,
        OrderCancellationService $orderCancellation
    )
    {
        $validated = $request->validate([
            'status' => 'required|in:pending,paid,shipped,completed,cancelled',
        ]);

        $wasAlreadyPaid = $order->status === 'paid';

        if ($validated['status'] === 'cancelled' && $order->status === 'pending') {
            if ($orderCancellation->cancelPendingOrder($order)) {
                return response()->json(['deleted' => true]);
            }
        } else {
            $order->update($validated);
        }

        if ($validated['status'] === 'paid' && !$wasAlreadyPaid) {
            $telegram->send(
                "✅ <b>Payment Confirmed — Order #{$order->id}</b>\n" .
                    "Customer: {$order->user->name}\n" .
                    "Total: \${$order->total}\n" .
                    "Status updated to: Paid"
            );
        }

        return response()->json($order);
    }
}
