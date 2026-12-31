<?php

namespace Paymenter\Extensions\Others\BloxentPrices\Admin\Resources;

use App\Models\Currency;
use App\Models\Gateway;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;
use Paymenter\Extensions\Others\BloxentPrices\Fees;
use Paymenter\Extensions\Others\BloxentPrices\Models\Fee;

class FeeResource extends Resource
{
    protected static ?string $model = Fee::class;

    protected static string|\BackedEnum|null $navigationIcon = 'ri-bank-card-line';

    protected static string|\UnitEnum|null $navigationGroup = 'Prices';

    protected static ?string $navigationLabel = 'Ways to pay';

    protected static ?string $modelLabel = 'fee or discount';

    protected static ?string $pluralModelLabel = 'Ways to pay';

    protected static ?string $slug = 'bloxent-prices-fees';

    protected static ?int $navigationSort = 1;

    public static function form(Schema $schema): Schema
    {
        $money = fn (string $name, string $label): TextInput => TextInput::make($name)->label($label)->numeric()->minValue(0)->maxValue(100000)->step(0.01)->disabled(fn (Get $get): bool => ! $get('currency'))->dehydrated();

        return $schema->columns(2)->components([
            Select::make('gateway_id')->label('Way to pay')->options(fn (): array => Gateway::orderBy('name')->pluck('name', 'id')->all())->placeholder('Credit in the account')->native(false),
            Select::make('currency')->label('Money')->options(fn (): array => Currency::pluck('name', 'code')->all())->placeholder('Every money')->native(false)->live()->helperText('A fixed sum needs one, because 1 is not the same everywhere.'),
            Select::make('off')->label('What it does')->options([0 => 'Adds to the bill', 1 => 'Takes off the bill'])->default(0)->required()->selectablePlaceholder(false)->native(false)->live(),
            TextInput::make('percent')->label('Percent')->numeric()->minValue(0)->maxValue(50)->step(0.001)->default(0)->required(),
            $money('fixed', 'And a fixed sum')->default(0),
            $money('least', 'At least'),
            $money('most', 'At most'),
            Toggle::make('spare')->label('Nothing for people in Europe')->default(true)->columnSpanFull()->visible(fn (Get $get): bool => ! $get('off'))
                ->helperText('In the EU, the EEA and the United Kingdom the law forbids to charge private people for the usual cards and transfers. People whose country is not known are spared too.'),
            Toggle::make('is_on')->label('On')->default(true)->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->paginated(false)->emptyStateHeading('Every way to pay costs the same')->emptyStateDescription('Add a fee or a discount for one of them.')
            ->columns([
                TextColumn::make('gateway.name')->label('Way to pay')->placeholder('Credit in the account'),
                TextColumn::make('sum')->label('What it does')->state(fn (Fee $record): string => ($record->off ? '− ' : '+ ').implode(' + ', array_filter([$record->percent ? rtrim(rtrim(number_format($record->percent, 3, '.', ''), '0'), '.').' %' : null, $record->fixed ? number_format($record->fixed, 2).' '.$record->currency : null]) ?: ['nothing']))
                    ->description(fn (Fee $record): string => 'On 10.00: '.number_format(abs(Fees::count((clone $record)->forceFill(['spare' => false]), 10, null)), 2)),
                TextColumn::make('currency')->label('Money')->placeholder('Every money'),
                TextColumn::make('spare')->label('Europe')->state(fn (Fee $record): string => $record->off ? 'Takes off' : ($record->spare ? 'Spared' : 'Pays too')),
                ToggleColumn::make('is_on')->label('On')->disabled(fn (): bool => ! auth()->user()->hasPermission('admin.bxprices.update')),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => FeeResource\Pages\ManageFees::route('/')];
    }
}
