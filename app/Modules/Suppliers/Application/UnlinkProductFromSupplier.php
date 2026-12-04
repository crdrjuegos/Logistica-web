<?php

declare(strict_types=1);

namespace App\Modules\Suppliers\Application;

use App\Modules\Audit\Domain\AuditEntry;
use App\Modules\Audit\Domain\AuditTrail;
use App\Modules\Suppliers\Domain\SupplierException;
use App\Modules\Suppliers\Domain\SupplierRepository;
use App\Shared\Domain\Transaction;

/** Quita el vínculo entre un producto y un proveedor (HU-043). El historial de compras no se toca. */
final class UnlinkProductFromSupplier
{
    public function __construct(
        private readonly SupplierRepository $suppliers,
        private readonly Transaction $transaction,
        private readonly AuditTrail $audit,
    ) {}

    public function __invoke(int $productId, int $supplierId, ?int $actorId = null): void
    {
        $this->transaction->run(function () use ($productId, $supplierId, $actorId): void {
            $this->suppliers->lock($supplierId) ?? throw SupplierException::notFound($supplierId);

            if (! $this->suppliers->unlinkProduct($productId, $supplierId)) {
                throw SupplierException::invalid('Ese producto no está vinculado a este proveedor.');
            }

            $this->audit->record(new AuditEntry('supplier.product_unlinked', 'supplier', $supplierId, $actorId, null, [
                'product_id' => $productId,
            ]));
        });
    }
}
