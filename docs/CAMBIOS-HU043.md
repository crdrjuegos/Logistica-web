# Cambios: HU-043 (productos de cada proveedor y proveedor preferido)

Descomprimir en la raíz del proyecto. **Reemplaza 5 archivos** (abajo); el resto son archivos nuevos.

## Qué hace
En Compras > Proveedores > Editar proveedor aparece la sección **«Productos que suministra»**:
- **Vincular producto:** busca por SKU, nombre o código de barras; guarda el código del producto en el proveedor, el último costo y si es el proveedor preferido.
- **Marcar / quitar preferido:** un producto tiene un solo proveedor preferido; al marcar otro, el anterior queda vinculado pero deja de ser el preferido.
- **Editar vínculo** (código y costo) y **Desvincular** (con confirmación; el historial de compras no se toca).
- Todo pasa por los casos de uso existentes (`LinkProductToSupplier`) y por uno nuevo (`UnlinkProductFromSupplier`), con auditoría (`supplier.product_linked` y `supplier.product_unlinked`). Un proveedor desactivado rechaza el vínculo.
- Las acciones solo se ven con el permiso `suppliers.manage`; los demás roles ven la lista.

## Archivos reemplazados (guarde copia si los modificó)
- `app/Models/Supplier.php` (agrega la relación `products()`)
- `app/Modules/Suppliers/Domain/SupplierRepository.php` (agrega `unlinkProduct`)
- `app/Modules/Suppliers/Infrastructure/DatabaseSupplierRepository.php` (implementa `unlinkProduct`)
- `app/Filament/Resources/Suppliers/SupplierResource.php` (registra la sección)
- `tests/Support/Suppliers/InMemorySupplierRepository.php` (el doble de pruebas implementa `unlinkProduct`)

## Archivos nuevos
- `app/Modules/Suppliers/Application/UnlinkProductFromSupplier.php`
- `app/Filament/Resources/Suppliers/RelationManagers/ProductsRelationManager.php`
- `tests/Feature/Panel/SupplierProductsPageTest.php` (4 pruebas)

## Verificar (CMD)
```
docker compose run --rm -T tools vendor/bin/pest --colors=never > w1-suite.txt 2>&1 < nul
docker compose run --rm -T tools vendor/bin/pint --test --no-ansi > w2-pint.txt 2>&1 < nul
docker compose run --rm -T tools vendor/bin/phpstan analyse --memory-limit=1G --no-ansi > w3-phpstan.txt 2>&1 < nul
docker compose run --rm -T tools vendor/bin/deptrac analyse --no-ansi > w4-deptrac.txt 2>&1 < nul
```
Después: `docker compose build app` y `docker compose up -d` para ver la pantalla en el panel.
