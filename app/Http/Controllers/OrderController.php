<?php

namespace App\Http\Controllers;

use App\Models\Order;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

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
    public function store(Request $request)
    {
        $validated = $request->validate([
            'address_id' => 'required|exists:addresses,id',
        ]);

        $user = $request->user();

        // Confirm the address belongs to this user
        $address = $user->addresses()->findOrFail($validated['address_id']);

        $cart = $user->cart()->with('items.product')->first();

        if (!$cart || $cart->items->isEmpty()) {
            return response()->json(['message' => 'Your cart is empty'], 422);
        }

        // Re-check stock for every item before committing anything
        foreach ($cart->items as $item) {
            if ($item->product->stock < $item->quantity) {
                return response()->json([
                    'message' => "Not enough stock for {$item->product->name}",
                ], 422);
            }
        }

        // Wrap in a transaction — either everything succeeds, or nothing does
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

                // Decrement stock
                $item->product->decrement('stock', $item->quantity);
            }

            // Clear the cart now that it's been converted
            $cart->items()->delete();

            return $order;
        });

        return response()->json($order->load('items.product', 'address'), 201);
    }
}
