<?php

namespace Paymenter\Extensions\Others\BloxentPrices;

use App\Models\Category;
use App\Models\ConfigOption;
use App\Models\Price;
use App\Models\Product;
use App\Models\Service;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Paymenter\Extensions\Others\BloxentPrices\Models\Change;

/** Many prices at once: first a list of what would change, then one press, and one press to take it back. */
class Many
{
    public const int MOST = 5000;

    public const array ENDS = ['' => 'To the cent', '99' => 'To .99', '95' => 'To .95', '90' => 'To .90', '49' => 'To .49 or .99', '00' => 'To whole numbers'];

    /** The nearest price that ends as wished. Never below zero, and a price that was above zero never becomes nothing. */
    public static function end(float $price, string $end): float
    {
        $cents = (int) round($price * 100);
        if ($cents <= 0) {
            return 0.0;
        }
        $to = match ($end) {
            '99', '95', '90' => self::near($cents, (int) $end, 100),
            '49' => self::near($cents, 49, 50),
            '00' => max(100, (int) round($cents / 100) * 100),
            default => $cents,
        };

        return max(1, $to) / 100;
    }

    private static function near(int $cents, int $rest, int $step): int
    {
        $below = intdiv($cents - $rest, $step) * $step + $rest;
        $below = $below > $cents ? $below - $step : $below;

        return $below < $rest || $below + $step - $cents <= $cents - $below ? ($below < $rest ? $rest : $below + $step) : $below;
    }

    private static function to(float $old, array $rule): float
    {
        $by = (float) ($rule['by'] ?? 0);
        $new = match ($rule['how'] ?? 'percent') {
            'percent' => $old * (1 + $by / 100),
            'plus' => $old + $by,
            default => $by,
        };

        return self::end(max(0, $new), (string) ($rule['end'] ?? ''));
    }

    /** Every price the rule meets, with what it would become. Prices of zero stay: they are meant. */
    public static function look(array $rule): Collection
    {
        $rows = collect();
        $what = $rule['what'] ?? 'price';
        if (in_array('new', $rule['for'] ?? ['new'], true)) {
            $kinds = [Product::class, ...(($rule['options'] ?? false) ? [ConfigOption::class] : [])];
            Price::query()->whereHas('plan', fn ($plan) => $plan->where('type', '!=', 'free')->whereIn('priceable_type', [...$kinds, ...array_map(fn ($one) => (new $one)->getMorphClass(), $kinds)])
                ->when($rule['every'] ?? null, fn ($q, $every) => $every === 'once' ? $q->where('type', 'one-time') : $q->where('type', 'recurring')->where('billing_unit', explode('-', $every)[0])->where('billing_period', (int) explode('-', $every)[1])))
                ->when($rule['currency'] ?? null, fn ($q, $currency) => $q->where('currency_code', $currency))->with('plan.priceable')->orderBy('id')->limit(self::MOST + 1)->get()
                ->each(function (Price $one) use ($rows, $rule, $what): void {
                    $thing = $one->plan->priceable;
                    if (! $thing || ($thing instanceof Product && ! self::meets($thing, $rule))) {
                        return;
                    }
                    $old = (float) $one->price;
                    $setup = (float) $one->setup_fee;
                    $new = $what !== 'setup' && $old > 0 ? self::to($old, $rule) : $old;
                    $then = $what !== 'price' && $setup > 0 ? self::to($setup, $rule) : $setup;
                    if (abs($new - $old) >= 0.005 || abs($then - $setup) >= 0.005) {
                        $rows->push(['kind' => 'price', 'of' => $one->id, 'label' => mb_substr($thing->name.', '.($one->plan->name ?: $one->plan->billing_period.' '.$one->plan->billing_unit), 0, 255), 'currency' => $one->currency_code, 'old' => $old, 'new' => $new, 'old_setup' => $setup, 'new_setup' => $then]);
                    }
                });
        }
        if ($what !== 'setup' && in_array('running', $rule['for'] ?? [], true)) {
            Service::query()->whereIn('status', ['active', 'suspended'])->where('price', '>', 0)->whereHas('plan', fn ($plan) => $plan->where('type', 'recurring')
                ->when($rule['every'] ?? null, fn ($q, $every) => $every === 'once' ? $q->whereRaw('1 = 0') : $q->where('billing_unit', explode('-', $every)[0])->where('billing_period', (int) explode('-', $every)[1])))
                ->when($rule['currency'] ?? null, fn ($q, $currency) => $q->where('currency_code', $currency))->with('product', 'user')->orderBy('id')->limit(self::MOST + 1)->get()
                ->each(function (Service $one) use ($rows, $rule): void {
                    if (! $one->product || ! self::meets($one->product, $rule)) {
                        return;
                    }
                    $new = self::to($old = (float) $one->price, $rule);
                    if (abs($new - $old) >= 0.005) {
                        $rows->push(['kind' => 'service', 'of' => $one->id, 'label' => mb_substr("#$one->id {$one->product->name}, ".($one->user?->name ?? '?'), 0, 255), 'currency' => $one->currency_code, 'old' => $old, 'new' => $new, 'old_setup' => null, 'new_setup' => null]);
                    }
                });
        }

        return $rows;
    }

    private static function meets(Product $product, array $rule): bool
    {
        if (($rule['products'] ?? []) && ! in_array($product->id, array_map('intval', $rule['products']), true)) {
            return false;
        }
        if (($rule['categories'] ?? []) && ! in_array((int) $product->category_id, self::below(array_map('intval', $rule['categories'])), true)) {
            return false;
        }

        return ! ($rule['word'] ?? '') || mb_stripos($product->name, $rule['word']) !== false;
    }

    /** A category and everything in it. */
    private static function below(array $ids): array
    {
        static $of = [];

        return $of[implode(',', $ids)] ??= (function () use ($ids): array {
            $all = Category::pluck('parent_id', 'id');
            do {
                $many = count($ids);
                $ids = array_values(array_unique([...$ids, ...$all->filter(fn ($up): bool => in_array((int) $up, $ids, true))->keys()->all()]));
            } while (count($ids) > $many);

            return $ids;
        })();
    }

    /** Writes it. $seen is the list somebody looked at: a price that is another one by now stays as it is. */
    public static function write(string $name, array $rule, array $seen, ?User $by): Change
    {
        return DB::transaction(function () use ($name, $rule, $seen, $by): Change {
            $rows = self::look($rule)->filter(fn (array $one): bool => ($seen[$one['kind'].$one['of']] ?? null) === self::sign($one))->values();
            $change = Change::create(['name' => $name, 'rule' => $rule, 'count' => $rows->count(), 'user_id' => $by?->id]);
            foreach ($rows as $one) {
                self::set($one, 'new');
            }
            foreach ($rows->chunk(500) as $some) {
                DB::table('ext_bloxent_prices_rows')->insert($some->map(fn (array $one): array => ['change_id' => $change->id] + $one)->values()->all());
            }

            return $change;
        });
    }

    public static function sign(array $one): string
    {
        return number_format($one['old'], 2, '.', '').'>'.number_format($one['new'], 2, '.', '').'|'.number_format((float) $one['old_setup'], 2, '.', '').'>'.number_format((float) $one['new_setup'], 2, '.', '');
    }

    /** Takes it back. What somebody changed by hand in the meantime stays, and is counted. */
    public static function undo(Change $change): int
    {
        return DB::transaction(function () use ($change): int {
            $change = Change::whereKey($change->id)->lockForUpdate()->first();
            if (! $change || $change->undone_at) {
                return 0;
            }
            $kept = 0;
            DB::table('ext_bloxent_prices_rows')->where('change_id', $change->id)->orderBy('id')->each(function (object $row) use (&$kept): void {
                self::set((array) $row, 'old') || $kept++;
            });
            $change->update(['undone_at' => now(), 'kept' => $kept]);

            return $kept;
        });
    }

    private static function set(array $one, string $to): bool
    {
        $from = $to === 'new' ? 'old' : 'new';
        $thing = $one['kind'] === 'price' ? Price::whereKey($one['of'])->lockForUpdate()->first() : Service::whereKey($one['of'])->lockForUpdate()->first();
        if (! $thing || abs((float) $thing->price - (float) $one[$from]) >= 0.005 || ($one['kind'] === 'price' && abs((float) $thing->setup_fee - (float) $one[$from.'_setup']) >= 0.005)) {
            return false;
        }
        $thing->update($one['kind'] === 'price' ? ['price' => $one[$to], 'setup_fee' => $one[$to.'_setup']] : ['price' => $one[$to]]);

        return true;
    }
}
