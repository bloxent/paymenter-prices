<?php

namespace Paymenter\Extensions\Others\BloxentPrices\Admin\Pages;

use Filament\Pages\Page;
use Livewire\Attributes\Url;
use Paymenter\Extensions\Others\BloxentPrices\Fees;

/** What each way of paying really leaves over. */
class Costs extends Page
{
    protected string $view = 'bxprices::costs';

    protected static string|\BackedEnum|null $navigationIcon = 'ri-scales-3-line';

    protected static string|\UnitEnum|null $navigationGroup = 'Prices';

    protected static ?string $title = 'What is left';

    protected static ?string $slug = 'bloxent-prices-costs';

    protected static ?int $navigationSort = 3;

    #[Url]
    public int $days = 90;

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->hasPermission('admin.bxprices.view');
    }

    protected function getViewData(): array
    {
        $this->days = in_array($this->days, [30, 90, 365], true) ? $this->days : 90;

        return ['rows' => collect(Fees::report($this->days))->groupBy('currency')];
    }
}
