<?php

declare(strict_types=1);

use App\Filament\Resources\Suppliers\Pages\EditSupplier;
use App\Filament\Resources\Suppliers\RelationManagers\ProductsRelationManager;
use App\Models\Product;
use App\Models\Supplier;
use App\Modules\Iam\Domain\RoleName;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Support\Fixtures;
use Tests\Support\PanelUsers;

beforeEach(function () {
    PanelUsers::seedRoles();
    Filament::setCurrentPanel(Filament::getPanel('admin'));
});

// HU-043 Vincular productos con proveedores y marcar uno preferido

function supplierProductsManager(int $supplierId)
{
    return Livewire::test(ProductsRelationManager::class, [
        'ownerRecord' => Supplier::query()->findOrFail($supplierId),
        'pageClass' => EditSupplier::class,
    ]);
}

function supplierProductsNewSupplier(string $ruc, string $name, bool $active = true): int
{
    return (int) DB::table('suppliers')->insertGetId(['ruc' => $ruc, 'business_name' => $name, 'is_active' => $active]);
}

function supplierProductsLinks(int $productId): array
{
    return DB::table('product_suppliers')->where('product_id', $productId)->orderBy('supplier_id')->get()
        ->map(static fn ($l): array => [(int) $l->supplier_id, (bool) $l->is_preferred])->all();
}

it('HU-043 el comprador vincula un producto desde la pantalla del proveedor, con su código, costo y preferencia', function () {
    $this->actingAs(PanelUsers::withRole(RoleName::Compras));
    $supplier = supplierProductsNewSupplier('20611519886', 'Importadora Lima SAC');
    $product = Fixtures::product();

    supplierProductsManager($supplier)->assertOk()
        ->callTableAction('linkProduct', data: ['product_id' => $product, 'supplier_sku' => 'PROV-77', 'last_cost' => '2.5', 'preferred' => true])
        ->assertNotified('Vínculo guardado');

    $link = DB::table('product_suppliers')->where('product_id', $product)->where('supplier_id', $supplier)->first();
    expect([$link->supplier_sku, (string) $link->last_cost, (bool) $link->is_preferred])->toBe(['PROV-77', '2.5000', true]);
    expect(DB::table('audit_logs')->where('action', 'supplier.product_linked')->count())->toBe(1);
    supplierProductsManager($supplier)->assertCanSeeTableRecords([Product::query()->findOrFail($product)]);
});

it('HU-043 al marcar a otro proveedor como preferido, el anterior sigue vinculado pero deja de serlo', function () {
    $this->actingAs(PanelUsers::withRole(RoleName::Compras));
    $a = supplierProductsNewSupplier('20611519886', 'Proveedor A');
    $b = supplierProductsNewSupplier('20100070970', 'Proveedor B');
    $product = Fixtures::product();

    supplierProductsManager($a)->callTableAction('linkProduct', data: ['product_id' => $product, 'preferred' => true]);
    supplierProductsManager($b)->callTableAction('linkProduct', data: ['product_id' => $product, 'preferred' => false]);
    expect(supplierProductsLinks($product))->toBe([[$a, true], [$b, false]]);

    supplierProductsManager($b)->callTableAction('makePreferred', $product)->assertNotified('Vínculo guardado');
    expect(supplierProductsLinks($product))->toBe([[$a, false], [$b, true]]);

    supplierProductsManager($b)->callTableAction('removePreferred', $product);
    expect(supplierProductsLinks($product))->toBe([[$a, false], [$b, false]]);
});

it('HU-043 editar el vínculo cambia código y costo, y desvincular lo quita con auditoría sin tocar al otro proveedor', function () {
    $this->actingAs(PanelUsers::withRole(RoleName::Compras));
    $a = supplierProductsNewSupplier('20611519886', 'Proveedor A');
    $b = supplierProductsNewSupplier('20100070970', 'Proveedor B');
    $product = Fixtures::product();
    supplierProductsManager($a)->callTableAction('linkProduct', data: ['product_id' => $product]);
    supplierProductsManager($b)->callTableAction('linkProduct', data: ['product_id' => $product]);

    supplierProductsManager($a)->callTableAction('editLink', $product, data: ['supplier_sku' => 'NUEVO-1', 'last_cost' => '3.2', 'preferred' => false]);
    $link = DB::table('product_suppliers')->where('product_id', $product)->where('supplier_id', $a)->first();
    expect([$link->supplier_sku, (string) $link->last_cost])->toBe(['NUEVO-1', '3.2000']);

    supplierProductsManager($a)->callTableAction('unlink', $product)->assertNotified('Producto desvinculado');
    expect(supplierProductsLinks($product))->toBe([[$b, false]]);
    expect(DB::table('audit_logs')->where('action', 'supplier.product_unlinked')->count())->toBe(1);
});

it('HU-043 un proveedor desactivado rechaza el vínculo sin crear nada y el rol lectura no ve las acciones', function () {
    $inactive = supplierProductsNewSupplier('20611519886', 'Proveedor inactivo', false);
    $active = supplierProductsNewSupplier('20100070970', 'Proveedor activo');
    $product = Fixtures::product();

    $this->actingAs(PanelUsers::withRole(RoleName::Compras));
    supplierProductsManager($inactive)->callTableAction('linkProduct', data: ['product_id' => $product])->assertNotified('No se pudo completar');
    expect(supplierProductsLinks($product))->toBe([]);

    supplierProductsManager($active)->callTableAction('linkProduct', data: ['product_id' => $product]);
    $this->actingAs(PanelUsers::withRole(RoleName::Lectura));
    supplierProductsManager($active)->assertTableActionHidden('linkProduct')->assertTableActionHidden('unlink', $product);
});
