<?php

namespace App\Http\Controllers;

use App\Models\Product;
use Illuminate\Contracts\View\View;

class ProductController extends Controller
{
    public function index(): View
    {
        return view('products.index', [
            'products' => Product::available()->orderBy('sort_order')->orderBy('price')->paginate(12),
        ]);
    }

    public function show(Product $product): View
    {
        abort_unless($product->is_active && ($product->stock === null || $product->stock > 0), 404);

        return view('products.show', compact('product'));
    }
}
