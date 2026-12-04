<?php

declare(strict_types=1);

namespace App\Filament\Resources\Suppliers\RelationManagers;

use App\Filament\Resources\Suppliers\SupplierResource;
use App\Filament\Support\SearchOptions;
use App\Models\Product;
use App\Models\Supplier;
use App\Modules\Iam\Domain\Permissions;
use App\Modules\Suppliers\Application\LinkProductToSupplier;
use App\Modules\Suppliers\Application\UnlinkProductFromSupplier;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/** Productos que suministra el proveedor y cuál es el preferido de cada producto (HU-043). */
class ProductsRelationManager extends RelationManager
{
    protected static string $relationship = 'products';

    protected static ?string $title = 'Productos que suministra';

    protected static ?string $recordTitleAttribute = 'name';

    /** Dato del vínculo (código del proveedor, último costo, preferido) que viene en la tabla intermedia. */
    private static function pivotValue(Product $record, string $column): mixed
    {
        $pivot = $record->getRelation('pivot');

        return $pivot instanceof Model ? $pivot->getAttribute($column) : null;
    }

    private static function canManage(): bool
    {
        return auth()->user()?->can(Permissions::SUPPLIERS_MANAGE) ?? false;
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('sku')->label('SKU')->searchable(),
                TextColumn::make('name')->label('Producto')->searchable()->wrap(),
                TextColumn::make('pivot.supplier_sku')->label('Código del proveedor')->placeholder('—'),
                TextColumn::make('pivot.last_cost')->label('Último costo')->alignEnd()->placeholder('—')
                    ->formatStateUsing(static fn ($state): ?string => $state === null ? null : 'S/ '.number_format((float) $state, 2)),
                IconColumn::make('pivot.is_preferred')->label('Preferido')->boolean(),
            ])
            ->headerActions([
                Action::make('linkProduct')->label('Vincular producto')->icon('heroicon-o-plus')
                    ->visible(static fn (): bool => self::canManage())
                    ->authorize(static fn (): bool => self::canManage())
                    ->schema([
                        Select::make('product_id')->label('Producto')->required()->searchable()
                            ->getSearchResultsUsing(static fn (string $search): array => SearchOptions::products($search))
                            ->getOptionLabelUsing(static fn ($value): ?string => SearchOptions::productLabel($value)),
                        TextInput::make('supplier_sku')->label('Código del producto en el proveedor')->maxLength(40),
                        TextInput::make('last_cost')->label('Último costo (S/)')->numeric()->minValue(0),
                        Toggle::make('preferred')->label('Es el proveedor preferido de este producto')
                            ->helperText('Un producto tiene un solo proveedor preferido: al marcar este, el anterior deja de serlo.'),
                    ])
                    ->action(fn (array $data) => $this->link((int) $data['product_id'], $data)),
            ])
            ->recordActions([
                Action::make('makePreferred')->label('Marcar como preferido')->icon('heroicon-o-star')->color('warning')
                    ->visible(static fn (Product $record): bool => self::canManage() && ! (bool) self::pivotValue($record, 'is_preferred'))
                    ->authorize(static fn (): bool => self::canManage())
                    ->action(fn (Product $record) => $this->link((int) $record->id, [
                        'supplier_sku' => self::pivotValue($record, 'supplier_sku'), 'preferred' => true,
                    ])),
                Action::make('removePreferred')->label('Quitar preferido')->icon('heroicon-o-star')->color('gray')
                    ->visible(static fn (Product $record): bool => self::canManage() && (bool) self::pivotValue($record, 'is_preferred'))
                    ->authorize(static fn (): bool => self::canManage())
                    ->action(fn (Product $record) => $this->link((int) $record->id, [
                        'supplier_sku' => self::pivotValue($record, 'supplier_sku'), 'preferred' => false,
                    ])),
                Action::make('editLink')->label('Editar vínculo')->icon('heroicon-o-pencil-square')
                    ->visible(static fn (): bool => self::canManage())
                    ->authorize(static fn (): bool => self::canManage())
                    ->fillForm(static fn (Product $record): array => [
                        'supplier_sku' => self::pivotValue($record, 'supplier_sku'),
                        'last_cost' => self::pivotValue($record, 'last_cost'),
                        'preferred' => (bool) self::pivotValue($record, 'is_preferred'),
                    ])
                    ->schema([
                        TextInput::make('supplier_sku')->label('Código del producto en el proveedor')->maxLength(40),
                        TextInput::make('last_cost')->label('Último costo (S/)')->numeric()->minValue(0),
                        Toggle::make('preferred')->label('Es el proveedor preferido de este producto'),
                    ])
                    ->action(fn (Product $record, array $data) => $this->link((int) $record->id, $data)),
                Action::make('unlink')->label('Desvincular')->icon('heroicon-o-link-slash')->color('danger')
                    ->requiresConfirmation()
                    ->modalDescription('El producto dejará de figurar como suministrado por este proveedor. El historial de compras se conserva.')
                    ->visible(static fn (): bool => self::canManage())
                    ->authorize(static fn (): bool => self::canManage())
                    ->action(fn (Product $record) => SupplierResource::run(
                        fn () => app(UnlinkProductFromSupplier::class)((int) $record->id, $this->supplierId(), (int) auth()->id()),
                        'Producto desvinculado',
                    )),
            ])
            ->emptyStateHeading('Este proveedor aún no tiene productos vinculados')
            ->emptyStateDescription('Use «Vincular producto» para indicar qué productos suministra y cuál es el preferido.');
    }

    private function supplierId(): int
    {
        /** @var Supplier $supplier */
        $supplier = $this->getOwnerRecord();

        return (int) $supplier->id;
    }

    /** @param array<string, mixed> $data */
    private function link(int $productId, array $data): void
    {
        $cost = $data['last_cost'] ?? null;

        SupplierResource::run(
            fn () => app(LinkProductToSupplier::class)(
                $productId,
                $this->supplierId(),
                isset($data['supplier_sku']) ? (string) $data['supplier_sku'] : null,
                $cost === null || $cost === '' ? null : (string) $cost,
                (bool) ($data['preferred'] ?? false),
                (int) auth()->id(),
            ),
            'Vínculo guardado',
        );
    }
}
