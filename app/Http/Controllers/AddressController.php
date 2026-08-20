<?php

namespace App\Http\Controllers;

use App\Models\Address;
use Illuminate\Http\Request;

class AddressController extends Controller
{
    public function index(Request $request)
    {
        return response()->json($request->user()->addresses);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'type' => 'nullable|in:home,work,other',
            'full_name' => 'required|string|max:255',
            'phone' => 'required|string|max:30',
            'street_address' => 'required|string|max:255',
            'complex_unit' => 'nullable|string|max:255',
            'suburb' => 'nullable|string|max:100',
            'city' => 'required|string|max:100',
            'province_state' => 'required|string|max:100',
            'postal_code' => 'required|string|max:20',
            'country' => 'nullable|string|max:100',
            'delivery_instructions' => 'nullable|string',
            'is_default' => 'boolean',
        ]);
        if (!empty($validated['is_default'])) {
            $request->user()->addresses()->update(['is_default' => false]);
        }

        $address = $request->user()->addresses()->create($validated);

        return response()->json($address, 201);
    }

    public function show(Request $request, Address $address)
    {
        $this->authorizeOwnership($request, $address);

        return response()->json($address);
    }

    public function update(Request $request, Address $address)
    {
        $this->authorizeOwnership($request, $address);

        $validated = $request->validate([
            'type' => 'nullable|in:home,work,other',
            'full_name' => 'required|string|max:255',
            'phone' => 'required|string|max:30',
            'street_address' => 'required|string|max:255',
            'complex_unit' => 'nullable|string|max:255',
            'suburb' => 'nullable|string|max:100',
            'city' => 'required|string|max:100',
            'province_state' => 'required|string|max:100',
            'postal_code' => 'required|string|max:20',
            'country' => 'nullable|string|max:100',
            'delivery_instructions' => 'nullable|string',
            'is_default' => 'boolean',
        ]);

        if (!empty($validated['is_default'])) {
            $request->user()->addresses()
                ->where('id', '!=', $address->id)
                ->update(['is_default' => false]);
        }

        $address->update($validated);

        return response()->json($address);
    }

    public function destroy(Request $request, Address $address)
    {
        $this->authorizeOwnership($request, $address);

        $address->delete();

        return response()->json(['message' => 'Address deleted']);
    }

    private function authorizeOwnership(Request $request, Address $address)
    {
        if ($address->user_id !== $request->user()->id) {
            abort(403, 'Forbidden');
        }
    }
}