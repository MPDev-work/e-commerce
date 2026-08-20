<?php

namespace App\Http\Controllers;

use App\Models\Product;
use Illuminate\Http\Request;

class CartController extends Controller
{
    // Get the logged-in user's cart with items + product details
    public function index(Request $request)
    {
        $cart = $request->user()->cart()->with('items.product')->first();

        if (!$cart) {
            $cart = $request->user()->cart()->create();
        }

        return response()->json($cart->load('items.product'));
    }

    // Add a product to the cart (or increase quantity if already in cart)
    public function store(Request $request)
    {
        $validated = $request->validate([
            'product_id' => 'required|exists:products,id',
            'quantity' => 'required|integer|min:1',
        ]);

        $product = Product::findOrFail($validated['product_id']);

        if ($product->stock < $validated['quantity']) {
            return response()->json(['message' => 'Not enough stock available'], 422);
        }

        $cart = $request->user()->cart()->firstOrCreate([]);

        $item = $cart->items()->where('product_id', $product->id)->first();

        if ($item) {
            $item->update(['quantity' => $item->quantity + $validated['quantity']]);
        } else {
            $item = $cart->items()->create($validated);
        }

        return response()->json($cart->load('items.product'), 201);
    }

    // Update quantity of a specific cart item
    public function update(Request $request, $itemId)
    {
        $validated = $request->validate([
            'quantity' => 'required|integer|min:1',
        ]);

        $cart = $request->user()->cart;
        $item = $cart->items()->findOrFail($itemId);

        if ($item->product->stock < $validated['quantity']) {
            return response()->json(['message' => 'Not enough stock available'], 422);
        }

        $item->update($validated);

        return response()->json($cart->load('items.product'));
    }

    // Remove one item from the cart
    public function destroy(Request $request, $itemId)
    {
        $cart = $request->user()->cart;
        $cart->items()->findOrFail($itemId)->delete();

        return response()->json($cart->load('items.product'));
    }

    // Clear the entire cart (useful after checkout)
    public function clear(Request $request)
    {
        $cart = $request->user()->cart;
        $cart?->items()->delete();

        return response()->json(['message' => 'Cart cleared']);
    }
}
