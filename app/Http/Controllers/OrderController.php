<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\OrderItem;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class DashboardController extends Controller
{
    public function summary()
    {
        $now = Carbon::now();

        $saleStatuses = [
            'paid',
            'shipped',
            'completed',
        ];

        /*
        |--------------------------------------------------------------------------
        | Sales
        |--------------------------------------------------------------------------
        */

        $totalSales = Order::whereIn('status', $saleStatuses)
            ->sum('total');

        /*
        |--------------------------------------------------------------------------
        | Orders
        |--------------------------------------------------------------------------
        */

        $totalOrders = Order::count();

        /*
        |--------------------------------------------------------------------------
        | Customers
        |--------------------------------------------------------------------------
        */

        $totalCustomers = DB::table('users')
            ->where('role', 'customer')
            ->count();

        /*
        |--------------------------------------------------------------------------
        | Products
        |--------------------------------------------------------------------------
        */

        $totalProducts = DB::table('products')->count();

        /*
        |--------------------------------------------------------------------------
        | Order Status Counts
        |--------------------------------------------------------------------------
        */

        $ordersCompleted = Order::where('status', 'completed')->count();

        $ordersPending = Order::where('status', 'pending')->count();

        $ordersCancelled = Order::where('status', 'cancelled')->count();

        /*
        |--------------------------------------------------------------------------
        | Recent Orders
        |--------------------------------------------------------------------------
        | Uses created_at timestamp.
        | Newest orders appear first.
        */

        $recentOrders = Order::with([
            'user',
            'items.product',
        ])
            ->latest('created_at')
            ->limit(5)
            ->get()
            ->map(function ($order) {
                $firstItem = $order->items->first();

                return [
                    'id' => $order->id,

                    'customer_name' => $order->user?->name ?? 'Customer',

                    'product_name' => $firstItem?->product_name
                        ?? $firstItem?->product?->name
                        ?? 'Multiple Products',

                    'items_count' => $order->items->sum('quantity'),

                    'created_at' => $order->created_at,

                    'payment_method' => $order->payments->first()?->method
                        ?? $order->payment_method
                        ?? null,

                    'total' => $order->total,

                    'status' => $order->status,
                ];
            });

        /*
        |--------------------------------------------------------------------------
        | Top Selling Products
        |--------------------------------------------------------------------------
        | Based on real order_items.
        |
        | Only paid, shipped and completed orders count as sales.
        |
        | Current period = last 30 days.
        */

        $periodStart = $now->copy()->subDays(30);

        $topProducts = OrderItem::query()
            ->with([
                'product.images',
            ])
            ->whereHas('order', function ($query) use ($saleStatuses, $periodStart) {
                $query
                    ->whereIn('status', $saleStatuses)
                    ->where('created_at', '>=', $periodStart);
            })
            ->select(
                'product_id',
                DB::raw('SUM(quantity) as total_sold'),
                DB::raw('SUM(quantity * price) as total_revenue')
            )
            ->groupBy('product_id')
            ->orderByDesc('total_sold')
            ->limit(5)
            ->get()
            ->map(function ($item) {
                $product = $item->product;

                return [
                    'id' => $product?->id ?? $item->product_id,

                    'name' => $product?->name
                        ?? 'Product',

                    'image' => $product?->images?->first()?->url
                        ?? $product?->images?->first()?->image_url
                        ?? null,

                    'sales' => (int) $item->total_sold,

                    'quantity_sold' => (int) $item->total_sold,

                    'revenue' => (float) $item->total_revenue,
                ];
            })
            ->values();

        /*
        |--------------------------------------------------------------------------
        | Growth
        |--------------------------------------------------------------------------
        */

        $currentPeriodStart = $now->copy()->subDays(30);
        $previousPeriodStart = $now->copy()->subDays(60);

        $currentSales = Order::whereIn('status', $saleStatuses)
            ->whereBetween('created_at', [
                $currentPeriodStart,
                $now,
            ])
            ->sum('total');

        $previousSales = Order::whereIn('status', $saleStatuses)
            ->whereBetween('created_at', [
                $previousPeriodStart,
                $currentPeriodStart,
            ])
            ->sum('total');

        $salesGrowth = $this->calculateGrowth(
            $currentSales,
            $previousSales
        );

        $currentOrders = Order::whereBetween('created_at', [
            $currentPeriodStart,
            $now,
        ])->count();

        $previousOrders = Order::whereBetween('created_at', [
            $previousPeriodStart,
            $currentPeriodStart,
        ])->count();

        $ordersGrowth = $this->calculateGrowth(
            $currentOrders,
            $previousOrders
        );

        $currentCustomers = DB::table('users')
            ->where('role', 'customer')
            ->whereBetween('created_at', [
                $currentPeriodStart,
                $now,
            ])
            ->count();

        $previousCustomers = DB::table('users')
            ->where('role', 'customer')
            ->whereBetween('created_at', [
                $previousPeriodStart,
                $currentPeriodStart,
            ])
            ->count();

        $customersGrowth = $this->calculateGrowth(
            $currentCustomers,
            $previousCustomers
        );

        /*
        |--------------------------------------------------------------------------
        | Response
        |--------------------------------------------------------------------------
        */

        return response()->json([
            'total_sales' => (float) $totalSales,
            'sales_growth' => $salesGrowth,

            'total_orders' => $totalOrders,
            'orders_growth' => $ordersGrowth,

            'total_customers' => $totalCustomers,
            'customers_growth' => $customersGrowth,

            'total_products' => $totalProducts,
            'products_growth' => 0,

            'orders_completed' => $ordersCompleted,
            'orders_pending' => $ordersPending,
            'orders_cancelled' => $ordersCancelled,

            'recent_orders' => $recentOrders,

            'top_products' => $topProducts,
        ]);
    }

    private function calculateGrowth($current, $previous)
    {
        if ($previous == 0) {
            return $current > 0 ? 100 : 0;
        }

        return round(
            (($current - $previous) / $previous) * 100,
            1
        );
    }

    public function salesTrend(Request $request)
    {
        $range = $request->get('range', '7d');

        $days = match ($range) {
            '7d' => 7,
            '30d' => 30,
            '90d' => 90,
            '1y' => 365,
            default => 7,
        };

        $startDate = Carbon::now()->subDays($days - 1)->startOfDay();

        $saleStatuses = [
            'paid',
            'shipped',
            'completed',
        ];

        $sales = Order::query()
            ->whereIn('status', $saleStatuses)
            ->where('created_at', '>=', $startDate)
            ->select(
                DB::raw('DATE(created_at) as date'),
                DB::raw('SUM(total) as total')
            )
            ->groupBy('date')
            ->orderBy('date')
            ->get();

        $result = [];

        for ($i = 0; $i < $days; $i++) {
            $date = $startDate->copy()->addDays($i);

            $found = $sales->firstWhere(
                'date',
                $date->format('Y-m-d')
            );

            $result[] = [
                'date' => $date->format('Y-m-d'),
                'sales' => $found ? (float) $found->total : 0,
            ];
        }

        return response()->json($result);
    }
}
