<?php

namespace Paymenter\Extensions\Others\BloxentPrices\Admin\Pages;

use App\Models\Category;
use App\Models\Currency;
use App\Models\Plan;
use App\Models\Product;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Collection;
use Livewire\Attributes\Locked;
use Paymenter\Extensions\Others\BloxentPrices\Many;
use Paymenter\Extensions\Others\BloxentPrices\Models\Change;

class ManyPrices extends Page
{
    protected string $view = 'bxprices::many';

    protected static string|\BackedEnum|null $navigationIcon = 'ri-price-tag-3-line';

    protected static string|\UnitEnum|null $navigationGroup = 'Prices';

    protected static ?string $title = 'Many prices at once';

    protected static ?string $slug = 'bloxent-prices-many';

    protected static ?int $navigationSort = 2;

    public array $rule = ['how' => 'percent', 'by' => '', 'end' => '', 'what' => 'price', 'categories' => [], 'products' => [], 'word' => '', 'every' => '', 'currency' => '', 'for' => ['new'], 'options' => false];

    public string $name = '';

    public string $find = '';

    /** The list as it was looked at. Without it nothing is written. */
    #[Locked]
    public ?array $seen = null;

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->hasPermission('admin.bxprices.view');
    }

    private function may(): bool
    {
        return (bool) auth()->user()?->hasPermission('admin.bxprices.update');
    }

    public function updatedRule(): void
    {
        $this->seen = null;
    }

    /** Only known words get to the database. */
    private function clean(): array
    {
        $this->validate([
            'rule.how' => 'required|in:percent,plus,to', 'rule.by' => 'required|numeric|between:-99999,99999', 'rule.end' => 'nullable|in:99,95,90,49,00', 'rule.what' => 'required|in:price,setup,both',
            'rule.categories' => 'array|max:200', 'rule.categories.*' => 'integer', 'rule.products' => 'array|max:500', 'rule.products.*' => 'integer', 'rule.word' => 'nullable|string|max:60',
            'rule.every' => ['nullable', 'regex:/^(once|(day|week|month|year)-\d{1,3})$/'], 'rule.currency' => 'nullable|string|size:3', 'rule.for' => 'required|array|min:1', 'rule.for.*' => 'in:new,running', 'rule.options' => 'boolean', 'name' => 'nullable|string|max:120',
        ], [], ['rule.by' => 'number', 'rule.for' => 'prices']);
        if ($this->rule['how'] === 'percent' && (float) $this->rule['by'] <= -100) {
            $this->addError('rule.by', 'With this nothing would be left of a price.');
        } elseif ($this->rule['how'] === 'to' && (float) $this->rule['by'] <= 0) {
            $this->addError('rule.by', 'A price has to be above zero.');
        }

        return $this->rule;
    }

    public function look(): void
    {
        $rule = $this->clean();
        if ($this->getErrorBag()->isNotEmpty()) {
            return;
        }
        $rows = Many::look($rule);
        if ($rows->count() > Many::MOST) {
            $this->addError('rule.by', 'These are more than '.number_format(Many::MOST).' prices. Take fewer at a time.');

            return;
        }
        $this->seen = $rows->mapWithKeys(fn (array $one): array => [$one['kind'].$one['of'] => Many::sign($one)])->all();
    }

    public function write(): void
    {
        if (! $this->may()) {
            return;
        }
        if (! $this->seen) {
            Notification::make()->title('Look at the list first')->body('Something above is another one now. Press “Show me first” again.')->warning()->send();

            return;
        }
        $rule = $this->clean();
        if ($this->getErrorBag()->isNotEmpty()) {
            return;
        }
        $change = Many::write($this->name !== '' ? $this->name : $this->words($rule), $rule, $this->seen, auth()->user());
        $left = count($this->seen) - $change->count;
        $this->seen = null;
        $this->name = '';
        Notification::make()->title($change->count === 1 ? 'One price changed' : number_format($change->count).' prices changed')->body($left ? "$left were changed by somebody else a moment ago and stay as they are." : 'You can take it back below.')->success()->send();
    }

    public function undo(int $id): void
    {
        if (! $this->may() || ! ($change = Change::find($id))) {
            return;
        }
        $kept = Many::undo($change);
        Notification::make()->title('The old prices are back')->body($kept ? "$kept were changed by hand since then and stay as they are." : null)->success()->send();
    }

    private function words(array $rule): string
    {
        $by = (float) $rule['by'];
        $say = rtrim(rtrim(number_format(abs($by), 2, '.', ''), '0'), '.');

        return match ($rule['how']) {
            'percent' => ($by < 0 ? '−' : '+').$say.' %', 'plus' => ($by < 0 ? '−' : '+').$say.' '.($rule['currency'] ?: ''), default => 'To '.$say
        }.($rule['word'] ? " for “{$rule['word']}”" : '');
    }

    /** The first hundred that fit, and always those that are chosen. */
    private function products(): Collection
    {
        $chosen = array_map('intval', array_filter($this->rule['products'] ?? [], 'is_numeric'));
        $like = '%'.addcslashes(mb_substr($this->find, 0, 60), '%_\\').'%';

        return Product::whereIn('id', $chosen)->pluck('name', 'id')->union(Product::when($this->find !== '', fn ($q) => $q->where('name', 'like', $like))->orderBy('name')->limit(100)->pluck('name', 'id'));
    }

    protected function getViewData(): array
    {
        $rows = $this->seen === null ? null : Many::look($this->rule)->filter(fn (array $one): bool => isset($this->seen[$one['kind'].$one['of']]));

        return [
            'rows' => $rows, 'sums' => $rows?->groupBy('currency')->map(fn (Collection $some): array => ['many' => $some->count(), 'up' => $some->where('kind', 'service')->sum(fn (array $one): float => $one['new'] - $one['old'])]),
            'categories' => Category::orderBy('name')->pluck('name', 'id'), 'all' => Product::count(), 'products' => $this->products(), 'currencies' => Currency::pluck('code'),
            'times' => Plan::where('type', 'recurring')->distinct()->get(['billing_unit', 'billing_period'])->sortBy(fn (Plan $one): int => $one->billing_duration)->mapWithKeys(fn (Plan $one): array => ["$one->billing_unit-$one->billing_period" => $one->billing_period == 1 ? "Every $one->billing_unit" : "Every $one->billing_period {$one->billing_unit}s"]),
            'past' => Change::with('user')->latest('id')->limit(20)->get(), 'may' => $this->may(),
        ];
    }
}
