<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * @property int $id
 * @property string $ruc
 * @property string $business_name
 * @property bool $is_active
 */
class Supplier extends Model
{
    protected $table = 'suppliers';

    /** @var list<string> */
    protected $guarded = ['*'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    /**
     * Productos que suministra (con el código del proveedor, el último costo y si es el preferido).
     *
     * @return BelongsToMany<Product, $this>
     */
    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'product_suppliers', 'supplier_id', 'product_id')
            ->withPivot(['supplier_sku', 'last_cost', 'is_preferred']);
    }
}
