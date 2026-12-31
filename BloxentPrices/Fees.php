<?php

namespace Paymenter\Extensions\Others\BloxentPrices;

use App\Enums\InvoiceTransactionStatus;
use App\Models\Gateway;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Paymenter\Extensions\Others\BloxentPrices\Models\Fee;

/** What a way of paying adds to a bill, or takes off. There is never more than one such line on a bill. */
class Fees
{
    /** The European Economic Area: there a charge on the usual cards and transfers of private people is forbidden (PSD2, article 62). */
    private const array SPARED = ['AT', 'BE', 'BG', 'HR', 'CY', 'CZ', 'DK', 'EE', 'FI', 'FR', 'DE', 'GR', 'HU', 'IE', 'IS', 'IT', 'LV', 'LI', 'LT', 'LU', 'MT', 'NL', 'NO', 'PL', 'PT', 'RO', 'SK', 'SI', 'ES', 'SE', 'GB'];

    private const string LINES = 'ext_bloxent_prices_lines';

    public static function of(?int $gateway, string $currency): ?Fee
    {
        return Fee::where('is_on', true)->where('gateway_id', $gateway)->whereIn('currency', [$currency])->first() ?? Fee::where('is_on', true)->where('gateway_id', $gateway)->whereNull('currency')->first();
    }

    /** Somebody whose country we do not know could live there, so they are spared too. */
    public static function spared(?User $user): bool
    {
        $said = $user?->properties()->where('key', 'country')->value('value');
        if (! $said) {
            return true;
        }
        $code = array_search($said, config('app.countries', []), true) ?: $said;

        return in_array(strtoupper((string) $code), self::SPARED, true);
    }

    /** What $fee makes of $base, in cents so that nothing is lost by rounding. */
    public static function count(?Fee $fee, float $base, ?User $user): float
    {
        if (! $fee || $base <= 0 || (! $fee->off && $fee->spare && self::spared($user))) {
            return 0.0;
        }
        $cents = (int) round($base * $fee->percent) + (int) round($fee->fixed * 100);
        if ($fee->least !== null) {
            $cents = max($cents, (int) round($fee->least * 100));
        }
        if ($fee->most !== null) {
            $cents = min($cents, (int) round($fee->most * 100));
        }

        // A bill never falls to nothing by it: ways of paying refuse a payment of zero.
        return $fee->off ? -min($cents, max(0, (int) round($base * 100) - 1)) / 100 : max(0, $cents) / 100;
    }

    /** The bill without our line. */
    public static function base(Invoice $invoice): float
    {
        return round((float) $invoice->remaining - (float) (self::line($invoice)?->amount ?? 0), 2);
    }

    public static function line(Invoice $invoice): ?object
    {
        return DB::table(self::LINES)->where('invoice_id', $invoice->id)->first();
    }

    /** Money is on its way or has come: from then on the bill stays as it is. */
    private static function closed(Invoice $invoice): bool
    {
        return $invoice->status !== Invoice::STATUS_PENDING || $invoice->transactions()->where('is_credit_transaction', false)->whereIn('status', [InvoiceTransactionStatus::Succeeded, InvoiceTransactionStatus::Processing])->exists();
    }

    /**
     * Writes the line for this way of paying, changes it or takes it away. True if the sum of the bill is another one now.
     *
     * @param  bool  $sure  the payment is there already, only its bill is not finished
     */
    public static function put(Invoice $invoice, ?int $gateway): bool
    {
        return DB::transaction(function () use ($invoice, $gateway): bool {
            $now = Invoice::whereKey($invoice->id)->lockForUpdate()->first();
            if (! $now || self::closed($now)) {
                return false;
            }
            $line = self::line($now);
            $amount = self::count(self::of($gateway, $now->currency_code), self::base($now), $now->user);
            if (abs($amount - (float) ($line?->amount ?? 0)) < 0.005 && (! $line || $line->gateway_id === $gateway)) {
                return false;
            }
            if ($line) {
                InvoiceItem::whereKey($line->item_id)->where('invoice_id', $now->id)->first()?->delete();
                DB::table(self::LINES)->where('id', $line->id)->delete();
            }
            if (abs($amount) >= 0.005) {
                $name = Gateway::whereKey($gateway)->value('name') ?? __('bxprices::t.credit');
                $item = $now->items()->create(['price' => $amount, 'quantity' => 1, 'description' => __($amount > 0 ? 'bxprices::t.fee' : 'bxprices::t.off', ['name' => $name])]);
                DB::table(self::LINES)->insert(['invoice_id' => $now->id, 'item_id' => $item->id, 'gateway_id' => $gateway, 'amount' => $amount, 'created_at' => now(), 'updated_at' => now()]);
            }
            $invoice->unsetRelation('items');
            $invoice->unsetRelation('transactions');

            return true;
        });
    }

    /**
     * Somebody opened one way of paying, chose another one, and then paid with the first. The money that came decides: if it is right for that way, the bill
     * is written for it, and nobody is left with a few cents open.
     */
    public static function came(int $invoice, ?int $gateway, float $amount): void
    {
        $now = Invoice::whereKey($invoice)->lockForUpdate()->first();
        if (! $now || self::closed($now) || ($line = self::line($now))?->gateway_id === $gateway && $line) {
            return;
        }
        $base = self::base($now);
        $with = round($base + self::count(self::of($gateway, $now->currency_code), $base, $now->user), 2);
        if (abs($with - $amount) < 0.005) {
            self::put($now, $gateway);
        } elseif ($line && abs($base - $amount) < 0.005) {
            InvoiceItem::whereKey($line->item_id)->where('invoice_id', $now->id)->first()?->delete();
            DB::table(self::LINES)->where('id', $line->id)->delete();
        }
    }

    /** What stands behind the name of a way of paying, while somebody chooses. */
    public static function word(?Gateway $gateway, Invoice $invoice): string
    {
        $amount = self::count(self::of($gateway?->id, $invoice->currency_code), self::base($invoice), $invoice->user);

        return abs($amount) < 0.005 ? '' : ' ('.($amount > 0 ? '+' : '−').' '.(new \App\Classes\Price(['price' => abs($amount), 'currency' => $invoice->currency]))->formatted->price.')';
    }

    /** What each way of paying took and kept in these days, by currency. */
    public static function report(int $days): array
    {
        $rows = DB::table('invoice_transactions as t')->join('invoices as i', 'i.id', '=', 't.invoice_id')->join('extensions as g', 'g.id', '=', 't.gateway_id')
            ->where('t.status', InvoiceTransactionStatus::Succeeded->value)->where('t.is_credit_transaction', false)->where('t.created_at', '>=', now()->subDays($days))
            ->groupBy('g.id', 'g.name', 'i.currency_code')->orderBy('g.name')
            ->get(['g.id', 'g.name', 'i.currency_code as currency', DB::raw('count(*) as many'), DB::raw('sum(t.amount) as taken'), DB::raw('sum(coalesce(t.fee, 0)) as kept'), DB::raw('sum(case when t.fee is null then 0 else t.amount end) as known')]);
        $ours = DB::table(self::LINES.' as l')->join('invoices as i', 'i.id', '=', 'l.invoice_id')->where('i.status', Invoice::STATUS_PAID)->where('l.updated_at', '>=', now()->subDays($days))
            ->groupBy('l.gateway_id', 'i.currency_code')->get(['l.gateway_id', 'i.currency_code as currency', DB::raw('sum(l.amount) as sum')]);

        return $rows->map(fn ($one): array => [
            'name' => $one->name, 'currency' => $one->currency, 'many' => (int) $one->many, 'taken' => (float) $one->taken, 'kept' => (float) $one->kept,
            // Not every way of paying tells what it keeps. Then we say so and guess nothing.
            'percent' => (float) $one->known > 0 ? round($one->kept / $one->known * 100, 2) : null,
            'ours' => (float) ($ours->first(fn ($line): bool => (int) $line->gateway_id === (int) $one->id && $line->currency === $one->currency)?->sum ?? 0),
        ])->all();
    }
}
