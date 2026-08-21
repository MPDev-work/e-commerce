<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function summary()
    {
        return response()->json([
            'total_sales' => Order::where('status', '!=', 'cancelled')->sum('total'),
            'total_orders' => Order::count(),
            'orders_pending' => Order::where('status', 'pending')->count(),
            'total_products' => Product::count(),
            'low_stock_products' => Product::where('stock', '<=', 5)->count(),
            'total_customers' => User::where('role', 'customer')->count(),
            'sales_today' => Order::whereDate('created_at', today())
                ->where('status', '!=', 'cancelled')
                ->sum('total'),
            'orders_this_week' => Order::whereBetween('created_at', [
                now()->startOfWeek(),
                now()->endOfWeek(),
            ])->count(),
        ]);
    }
    public function salesTrend(Request $request)
    {
        $range = $request->get('range', '14d'); // 7d, 14d, 30d, 12m

        if ($range === '12m') {
            $data = collect(range(11, 0))->map(function ($monthsAgo) {
                $date = now()->subMonths($monthsAgo);

                return [
                    'label' => $date->format('M Y'),
                    'sales' => Order::whereYear('created_at', $date->year)
                        ->whereMonth('created_at', $date->month)
                        ->where('status', '!=', 'cancelled')
                        ->sum('total'),
                    'orders' => Order::whereYear('created_at', $date->year)
                        ->whereMonth('created_at', $date->month)
                        ->count(),
                ];
            });

            return response()->json($data);
        }

        $days = match ($range) {
            '7d' => 6,
            '30d' => 29,
            default => 13, // 14d
        };

        $data = collect(range($days, 0))->map(function ($daysAgo) {
            $date = now()->subDays($daysAgo)->toDateString();

            return [
                'label' => \Carbon\Carbon::parse($date)->format('M j'),
                'sales' => Order::whereDate('created_at', $date)
                    ->where('status', '!=', 'cancelled')
                    ->sum('total'),
                'orders' => Order::whereDate('created_at', $date)->count(),
            ];
        });

        return response()->json($data);
    }
}