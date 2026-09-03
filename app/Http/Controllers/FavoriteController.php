<?php

namespace App\Http\Controllers;

use App\Models\Favorite;
use Illuminate\Http\Request;

class FavoriteController extends Controller
{

    public function index(Request $request)
    {
        return response()->json(
            $request->user()->favorites()->with('product')->latest()->get()
        );
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'product_id' => 'required|exists:products,id',
        ]);
        $request->user()->favorites()->firstOrCreate([
            'product_id' => $validated['product_id'],
        ]);

        return response()->json(
            $request->user()->favorites()->with('product')->latest()->get(),
            201
        );
    }

    public function destroy(Request $request, $productId)
    {
        $request->user()->favorites()
            ->where('product_id', $productId)
            ->firstOrFail()
            ->delete();

        return response()->json(
            $request->user()->favorites()->with('product')->latest()->get()
        );
    }
}