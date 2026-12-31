<?php

namespace Paymenter\Extensions\Others\BloxentPrices;

use App\Attributes\ExtensionMeta;
use App\Classes\Extension\Extension;
use App\Events\InvoiceTransaction\Creating;
use App\Helpers\ExtensionHelper;
use App\Livewire\Invoices\Show;
use App\Models\Credit;
use App\Models\Gateway;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Service;
use App\Enums\InvoiceTransactionStatus;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\View;
use Paymenter\Extensions\Others\BloxentPrices\Models\Change;
use Paymenter\Extensions\Others\BloxentPrices\Models\Fee;

use function Livewire\on;

#[ExtensionMeta(
    name: 'Prices',
    description: 'What each way of paying costs, passed on or given back, and many prices changed at once with one press to undo it.',
    version: '1.0.0',
    author: 'Bloxent by Zrzur',
    url: 'https://github.com/bloxent/paymenter-prices',
    icon: 'data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHZpZXdCb3g9IjAgMCAxMjggMTI4IiBmaWxsPSJub25lIj48cmVjdCB4PSIxMCIgeT0iOTIiIHdpZHRoPSI2MiIgaGVpZ2h0PSIyNCIgcng9IjEyIiBmaWxsPSIjNTc1MTk5Ii8+PHJlY3QgeD0iMTAiIHk9IjY2IiB3aWR0aD0iNjIiIGhlaWdodD0iMjQiIHJ4PSIxMiIgZmlsbD0iIzhFODdFMCIvPjxyZWN0IHg9IjEwIiB5PSI0MCIgd2lkdGg9IjYyIiBoZWlnaHQ9IjI0IiByeD0iMTIiIGZpbGw9IiM1NzUxOTkiLz48cmVjdCB4PSIxMCIgeT0iMTQiIHdpZHRoPSI2MiIgaGVpZ2h0PSIyNCIgcng9IjEyIiBmaWxsPSIjRjJBQjYyIi8+PHJlY3QgeD0iMjgiIHk9IjIyLjUiIHdpZHRoPSIyNiIgaGVpZ2h0PSI3IiByeD0iMy41IiBmaWxsPSIjRkZEOEFFIi8+PHBhdGggZD0iTTg4IDUyVjIwTTc2IDMxTDg4IDE4TDEwMCAzMSIgc3Ryb2tlPSIjRjJBQjYyIiBzdHJva2Utd2lkdGg9IjEwIiBzdHJva2UtbGluZWNhcD0icm91bmQiIHN0cm9rZS1saW5lam9pbj0icm91bmQiIGZpbGw9Im5vbmUiLz48cGF0aCBkPSJNMTA0IDc2VjEwOE05MiA5N0wxMDQgMTEwTDExNiA5NyIgc3Ryb2tlPSIjRUFFNkZDIiBzdHJva2Utd2lkdGg9IjEwIiBzdHJva2UtbGluZWNhcD0icm91bmQiIHN0cm9rZS1saW5lam9pbj0icm91bmQiIGZpbGw9Im5vbmUiLz48L3N2Zz4=',
)]
class BloxentPrices extends Extension
{
    private const string PATH = 'extensions/Others/BloxentPrices/database/migrations';

    /** The bill somebody is choosing a way to pay for, only while its page is made. */
    private ?Invoice $chooses = null;

    public function getConfig($values = []): array
    {
        return [];
    }

    public function boot(): void
    {
        View::addNamespace('bxprices', __DIR__.'/resources/views');
        Lang::addNamespace('bxprices', __DIR__.'/lang');
        foreach ([Fee::class, Change::class] as $one) {
            Gate::policy($one, PricesPolicy::class);
        }
        Event::listen('permissions', fn (): array => ['admin.bxprices.view' => 'View fees of the ways to pay and changes of prices', 'admin.bxprices.update' => 'Change fees, change many prices at once and take it back']);

        // The list of ways to pay says what each one adds. This works in every design, because only the name that is shown is longer.
        Event::listen('eloquent.retrieved: '.Gateway::class, function (Gateway $one): void {
            if ($this->chooses && ($word = Fees::word($one, $this->chooses)) !== '') {
                $one->name .= $word;
                $one->syncOriginalAttribute('name');
            }
        });
        on('render', function ($component): ?callable {
            if ($component instanceof Show && $component->invoice->status === Invoice::STATUS_PENDING) {
                $this->chooses = $component->invoice;

                return function (string $html, callable $replace) use ($component): void {
                    $this->chooses = null;
                    $name = e(__('invoices.account_credits'));
                    if (($word = Fees::word(null, $component->invoice)) !== '' && ($at = strpos($html, $name)) !== false) {
                        $replace(substr_replace($html, $name.e($word), $at, strlen($name)));
                    }
                };
            }

            return null;
        });

        // The sum of the bill changes in the moment somebody chooses, before anything is paid.
        on('update', fn ($component, $path): ?callable => $component instanceof Show && $path === 'selectedMethod' ? function () use ($component): void {
            $this->choose($component);
        } : null);
        on('call', function ($component, $method, $params, $context, $early): void {
            if ($component instanceof Show && $method === 'processPayment' && $component->invoice->status === Invoice::STATUS_PENDING && $this->choose($component)) {
                // Somebody would pay another sum than the one they read. They see the new one and press again.
                $component->notify(__('bxprices::t.look', ['sum' => $component->invoice->formattedRemaining->formatted->price]), 'info');
                $early(null);
            }
        });

        Event::listen(Creating::class, function (Creating $event): void {
            $one = $event->invoiceTransaction ?? $event->invoice ?? null;
            if ($one && ! $one->is_credit_transaction && in_array($one->status, [InvoiceTransactionStatus::Succeeded, InvoiceTransactionStatus::Processing], true)) {
                Fees::came((int) $one->invoice_id, $one->gateway_id ? (int) $one->gateway_id : null, (float) $one->amount);
            }
        });

        // Renewals that are taken from a saved card or account by themselves.
        Event::listen('eloquent.created: '.InvoiceItem::class, function (InvoiceItem $item): void {
            if ($item->reference_type !== Service::class || ! ($service = Service::find($item->reference_id)) || ! $service->billing_agreement_id || ! ($invoice = Invoice::find($item->invoice_id)) || Auth::check()) {
                return;
            }
            // Credit pays first. Where it is enough, no way of paying is used and nothing is added.
            $credit = (float) (Credit::where('user_id', $invoice->user_id)->where('currency_code', $invoice->currency_code)->value('amount') ?? 0);
            if ($credit < (float) $invoice->remaining && $gateway = $service->billingAgreement?->gateway_id) {
                Fees::put($invoice, (int) $gateway);
            }
        });
    }

    private function choose(Show $page): bool
    {
        $way = (string) $page->selectedMethod;
        // Asked for as the page itself asks: what is not offered to this person adds nothing.
        $gateway = match (true) {
            $way === '', $way === 'credit' => null,
            str_starts_with($way, 'gateway-') => (int) substr($way, 8),
            default => (int) Auth::user()?->billingAgreements()->where('ulid', $way)->value('gateway_id'),
        };
        if ($gateway !== null && ! Gateway::whereKey($gateway)->exists()) {
            return false;
        }

        return Fees::put($page->invoice, $gateway);
    }

    public function installed(): void
    {
        ExtensionHelper::runMigrations(self::PATH);
    }

    public function upgraded($old = null): void
    {
        ExtensionHelper::runMigrations(self::PATH);
    }

    public function uninstalled(): void
    {
        ExtensionHelper::rollbackMigrations(self::PATH);
    }
}
