<?php

namespace App\Http\Controllers;

use App\Models\Order;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Services\TelegramService;

class OrderController extends Controller
{
    // List the logged-in user's own orders
    public function index(Request $request)
    {
        return response()->json(
            $request->user()->orders()->with('items.product', 'address')->latest()->get()
        );
    }

    // View one order (must belong to the logged-in user)
    public function show(Request $request, Order $order)
    {
        if ($order->user_id !== $request->user()->id) {
            abort(403, 'Forbidden');
        }

        return response()->json($order->load('items.product', 'address'));
    }

    // Checkout: convert cart into an order
    public function store(Request $request, TelegramService $telegram)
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

        $result = DB::transaction(function () use ($cart, $user, $address) {
            $total = $cart->items->sum(fn($item) => $item->product->price * $item->quantity);

            $order = $user->orders()->create([
                'address_id' => $address->id,
                'status' => 'pending',
                'total' => $total,
            ]);

            $lowStockProducts = [];

            foreach ($cart->items as $item) {
                $order->items()->create([
                    'product_id' => $item->product_id,
                    'product_name' => $item->product->name,
                    'quantity' => $item->quantity,
                    'price' => $item->product->price,
                ]);

                $item->product->decrement('stock', $item->quantity);

                if ($item->product->fresh()->stock <= 5) {
                    $lowStockProducts[] = $item->product->fresh();
                }
            }

            $cart->items()->delete();

            return ['order' => $order, 'low_stock' => $lowStockProducts];
        });

        $order = $result['order'];
        $lowStockProducts = $result['low_stock'];

        $telegram->send(
            "🛒 <b>New Order #{$order->id}</b>\n" .
                "Customer: {$user->name}\n" .
                "Email: {$user->email}\n" .
                "Phone: {$address->phone}\n" .
                "Address: {$address->street_address}, {$address->city}\n" .
                "Total: \${$order->total}\n" .
                "Items: {$order->items()->count()}\n" .
                "Status: {$order->status}"
        );

        foreach ($lowStockProducts as $product) {
            $telegram->send(
                "⚠️ <b>Low Stock Alert</b>\n" .
                    "Product: {$product->name}\n" .
                    "Remaining stock: {$product->stock}"
            );
        }

        return response()->json($order->load('items.product', 'address'), 201);
    }

    // Admin — view ALL orders
    public function adminIndex(Request $request)
    {
        $query = Order::with('user', 'items.product', 'address')->latest();

        if ($request->has('status')) {
            $query->where('status', $request->status);
        }

        return response()->json($query->paginate(20));
    }

    // Admin — update order status
    public function updateStatus(Request $request, Order $order, TelegramService $telegram)
    {
        $validated = $request->validate([
            'status' => 'required|in:pending,paid,shipped,completed,cancelled',
        ]);

        $wasAlreadyPaid = $order->status === 'paid';

        $order->update($validated);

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
