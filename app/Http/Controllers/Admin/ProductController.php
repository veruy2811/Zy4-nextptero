<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminAuditLog;
use App\Models\Product;
use App\Models\PterodactylEgg;
use App\Models\PterodactylNode;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ProductController extends Controller
{
    public function index(): View
    {
        return view('admin.products.index', [
            'products' => Product::withTrashed()->orderByDesc('updated_at')->paginate(20),
        ]);
    }

    public function create(): View
    {
        return view('admin.products.form', ['product' => new Product(), 'nodes' => PterodactylNode::query()->where('is_available', true)->where('maintenance_mode', false)->orderBy('name')->get(), 'eggs' => PterodactylEgg::query()->where('is_available', true)->orderBy('nest_name')->orderBy('name')->get()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $product = Product::create($this->validatedData($request));
        AdminAuditLog::record('product.created', $product, $this->auditSnapshot($product));

        return redirect()->route('admin.products.edit', $product)->with('status', 'Produk berhasil dibuat.');
    }

    public function edit(Product $product): View
    {
        return view('admin.products.form', ['product' => $product, 'nodes' => PterodactylNode::query()->where('is_available', true)->where('maintenance_mode', false)->orderBy('name')->get(), 'eggs' => PterodactylEgg::query()->where('is_available', true)->orderBy('nest_name')->orderBy('name')->get()]);
    }

    public function update(Request $request, Product $product): RedirectResponse
    {
        $before = $this->auditSnapshot($product);
        $product->update($this->validatedData($request, $product));
        AdminAuditLog::record('product.updated', $product, [
            'before' => $before,
            'after' => $this->auditSnapshot($product),
        ]);

        return redirect()->route('admin.products.edit', $product)->with('status', 'Perubahan produk disimpan.');
    }

    public function destroy(Product $product): RedirectResponse
    {
        $snapshot = $this->auditSnapshot($product);
        $product->delete();
        AdminAuditLog::record('product.archived', $product, $snapshot);

        return redirect()->route('admin.products.index')->with('status', 'Produk diarsipkan.');
    }

    private function auditSnapshot(Product $product): array
    {
        return $product->only(['id', 'name', 'slug', 'price', 'billing_period', 'is_active']);
    }

    private function validatedData(Request $request, ?Product $product = null): array
    {
        $slug = filled($request->input('slug'))
            ? Str::slug((string) $request->input('slug'))
            : Str::slug((string) $request->input('name'));

        if ($slug === '') {
            throw ValidationException::withMessages(['slug' => 'Slug tidak boleh kosong.']);
        }

        $request->merge(['slug' => $slug]);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'slug' => ['required', 'string', 'max:140', Rule::unique('products', 'slug')->ignore($product?->id)],
            'description' => ['nullable', 'string', 'max:5000'],
            'price' => ['required', 'integer', 'min:1'],
            'billing_period' => ['required', Rule::in(['hourly', 'daily', 'weekly', 'monthly', 'yearly', 'lifetime'])],
            'ram_mb' => ['required', 'integer', 'min:0', 'max:1048576'],
            'disk_mb' => ['required', 'integer', 'min:0', 'max:1048576'],
            'cpu_percent' => ['required', 'integer', 'min:0', 'max:100000'],
            'io_weight' => ['required', 'integer', 'min:10', 'max:1000'],
            'backup_limit' => ['required', 'integer', 'min:0', 'max:10000'],
            'database_limit' => ['required', 'integer', 'min:0', 'max:10000'],
            'allocation_limit' => ['required', 'integer', 'min:1', 'max:10000'],
            'egg_uuid' => ['nullable', 'string', 'max:191', Rule::exists('pterodactyl_eggs', 'uuid')->where('is_available', true)],
            'docker_image' => ['nullable', 'string', 'max:255'],
            'startup' => ['nullable', 'string', 'max:10000'],
            'environment_json' => ['nullable', 'string', 'max:20000'],
            'feature_flags_json' => ['nullable', 'string', 'max:20000'],
            'allowed_node_ids' => ['nullable', 'array'],
            'allowed_node_ids.*' => ['integer', 'distinct', 'exists:pterodactyl_nodes,pterodactyl_id'],
            'stock' => ['nullable', 'integer', 'min:0'],
            'is_active' => ['nullable', 'boolean'],
            'sort_order' => ['required', 'integer', 'min:0', 'max:100000'],
        ]);

        $environment = $this->decodeJson($data['environment_json'] ?? '', 'environment_json');
        $features = $this->decodeJson($data['feature_flags_json'] ?? '', 'feature_flags_json');

        return [
            ...Arr::except($data, ['environment_json', 'feature_flags_json', 'is_active']),
            'environment' => $environment,
            'feature_flags' => $features,
            'allowed_node_ids' => array_values(array_map('intval', $data['allowed_node_ids'] ?? [])),
            'is_active' => $request->boolean('is_active'),
        ];
    }

    private function decodeJson(string $value, string $field): ?array
    {
        if (trim($value) === '') {
            return null;
        }

        $decoded = json_decode($value, true);
        if (! is_array($decoded) || json_last_error() !== JSON_ERROR_NONE) {
            throw ValidationException::withMessages([$field => 'Isi dengan JSON object atau array yang valid.']);
        }

        return $decoded;
    }
}
